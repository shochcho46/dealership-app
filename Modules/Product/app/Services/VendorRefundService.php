<?php

namespace Modules\Product\Services;

use Illuminate\Support\Facades\DB;
use Modules\Product\Models\Order;
use Modules\Product\Models\VendorAccount;
use Modules\Product\Models\VendorRefund;

/**
 * Settles the surplus on an invoice (paid_amount > total_amount, left by a return on a paid invoice).
 *
 * Every settlement:
 *  - lowers the source order's paid_amount by the amount, and
 *  - writes a debit row (type 1) on the source order, cancelling that much of its payment in the ledger.
 *
 * Then, by type:
 *  1 Cash refund   — nothing else; the money left the business, so the vendor's negative due returns toward 0.
 *  2 Invoice       — credit rows on the target invoices (via PaymentAllocationService), raising their paid_amount.
 *  3 Old due       — one credit row with no order, lowering the vendor's old due.
 *
 * All ledger rows carry vendor_refund_id so the settlement can be reversed exactly.
 */
class VendorRefundService
{
    public function __construct(private PaymentAllocationService $allocator)
    {
    }

    /**
     * @param  array  $data  type, amount, refund_date, payment_method_id, deposite_by, note,
     *                       allocations (order_id => amount, type 2 only)
     *
     * @throws \Exception when the amount is invalid for the chosen type
     */
    public function settle(int $sourceOrderId, array $data): VendorRefund
    {
        return DB::transaction(function () use ($sourceOrderId, $data) {
            $source = Order::with('vendor')->whereKey($sourceOrderId)->lockForUpdate()->firstOrFail();
            $vendor = $source->vendor;
            $type = (int) $data['type'];
            $amount = round((float) $data['amount'], 2);
            $surplus = $source->surplus;

            if ($amount <= 0) {
                throw new \Exception('Amount must be greater than 0.');
            }
            if ($amount > $surplus) {
                throw new \Exception("Amount (৳" . number_format($amount, 2) . ") is more than the refundable amount of invoice {$source->invoice_id} (৳" . number_format($surplus, 2) . ").");
            }

            $allocations = collect();
            if ($type === VendorRefund::TYPE_INVOICE) {
                $allocations = collect($data['allocations'] ?? [])
                    ->mapWithKeys(fn ($a, $orderId) => [(int) $orderId => round((float) $a, 2)])
                    ->filter(fn ($a) => $a > 0);

                if ($allocations->isEmpty()) {
                    throw new \Exception('Enter an amount for at least one invoice.');
                }
                if ($allocations->has($source->id)) {
                    throw new \Exception('The returned invoice cannot be adjusted to itself.');
                }
                if (round($allocations->sum(), 2) !== $amount) {
                    throw new \Exception('Invoice amounts (৳' . number_format($allocations->sum(), 2) . ') must add up to the settlement amount (৳' . number_format($amount, 2) . ').');
                }
            }

            if ($type === VendorRefund::TYPE_OLD_DUE) {
                $oldDue = round((float) $vendor->old_due, 2);
                if ($amount > $oldDue) {
                    throw new \Exception('Amount (৳' . number_format($amount, 2) . ') is more than the vendor\'s old due (৳' . number_format(max(0, $oldDue), 2) . ').');
                }
            }

            $refund = VendorRefund::create([
                'vendor_id' => $vendor->id,
                'order_id' => $source->id,
                'type' => $type,
                'payment_method_id' => $type === VendorRefund::TYPE_CASH ? ($data['payment_method_id'] ?? null) : null,
                'amount' => $amount,
                'refund_date' => $data['refund_date'],
                'target_order_ids' => $type === VendorRefund::TYPE_INVOICE ? $allocations->keys()->all() : null,
                'note' => $data['note'] ?? null,
                'deposite_by' => $data['deposite_by'] ?? null,
            ]);

            $label = match ($type) {
                VendorRefund::TYPE_CASH => "Refund for return – {$source->invoice_id}",
                VendorRefund::TYPE_INVOICE => "Return surplus of {$source->invoice_id} moved to other invoice(s)",
                VendorRefund::TYPE_OLD_DUE => "Return surplus of {$source->invoice_id} moved to old due",
            };
            $note = trim($label . ' ' . ($data['note'] ?? ''));

            // Debit on the source invoice: cancels this much of its payment in the ledger
            VendorAccount::create([
                'vendor_id' => $vendor->id,
                'order_id' => $source->id,
                'vendor_refund_id' => $refund->id,
                'payment_method_id' => $refund->payment_method_id,
                'amount' => $amount,
                'type' => 1,
                'note' => $note,
                'collection_date' => $data['refund_date'],
                'deposite_by' => $data['deposite_by'] ?? null,
            ]);

            $source->paid_amount = round((float) $source->paid_amount - $amount, 2);
            self::syncPaymentStatus($source);

            if ($type === VendorRefund::TYPE_INVOICE) {
                $created = $this->allocator->allocate($vendor, $allocations->all(), [
                    'payment_method_id' => null,
                    'collection_date' => $data['refund_date'],
                    'deposite_by' => $data['deposite_by'] ?? null,
                    'note' => "Adjusted from return of {$source->invoice_id}",
                ]);
                VendorAccount::whereIn('id', $created->pluck('id'))->update(['vendor_refund_id' => $refund->id]);
            }

            if ($type === VendorRefund::TYPE_OLD_DUE) {
                VendorAccount::create([
                    'vendor_id' => $vendor->id,
                    'order_id' => null,
                    'vendor_refund_id' => $refund->id,
                    'amount' => $amount,
                    'type' => 2,
                    'note' => "Old due adjusted from return of {$source->invoice_id}",
                    'collection_date' => $data['refund_date'],
                    'deposite_by' => $data['deposite_by'] ?? null,
                ]);
            }

            return $refund;
        });
    }

    /**
     * Undo a settlement: remove its ledger rows and restore every order's paid_amount.
     */
    public function reverse(VendorRefund $refund): void
    {
        DB::transaction(function () use ($refund) {
            $refund = VendorRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();

            $rows = VendorAccount::where('vendor_refund_id', $refund->id)->get();

            // Credits on target invoices (type 2 settlement): take the money off them again
            foreach ($rows->where('type', 2)->whereNotNull('order_id') as $row) {
                $target = Order::whereKey($row->order_id)->lockForUpdate()->first();
                if ($target) {
                    $target->paid_amount = max(0, round((float) $target->paid_amount - (float) $row->amount, 2));
                    self::syncPaymentStatus($target);
                }
            }

            VendorAccount::whereIn('id', $rows->pluck('id'))->delete();

            $source = Order::whereKey($refund->order_id)->lockForUpdate()->first();
            if ($source) {
                $source->paid_amount = round((float) $source->paid_amount + (float) $refund->amount, 2);
                self::syncPaymentStatus($source);
            }

            $refund->delete();
        });
    }

    /**
     * Same rule as DamageReturnLostController::syncPaymentStatus: covered total (incl. 0) = Paid.
     */
    public static function syncPaymentStatus(Order $order): void
    {
        $total = round((float) $order->total_amount, 2);
        $paid = round((float) ($order->paid_amount ?? 0), 2);

        if ($total <= $paid) {
            $order->payment_status = 2;
            $order->paid_at = $order->paid_at ?? now();
        } elseif ($paid > 0) {
            $order->payment_status = 1;
            $order->paid_at = null;
        } else {
            $order->payment_status = 0;
            $order->paid_at = null;
        }

        $order->save();
    }
}
