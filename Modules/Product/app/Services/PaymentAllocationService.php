<?php

namespace Modules\Product\Services;

use Illuminate\Support\Collection;
use Modules\Product\Models\Order;
use Modules\Product\Models\Vendor;
use Modules\Product\Models\VendorAccount;

/**
 * Applies a payment to specific invoices: creates credit rows (vendor_accounts type 2)
 * and updates each order's paid_amount / payment_status / paid_at.
 *
 * Used by Payment Collection and by DSR Collection → "Map to invoices".
 * Must be called inside a DB transaction (orders are locked for update).
 */
class PaymentAllocationService
{
    /**
     * Unpaid / partially paid shipped or delivered invoices of a vendor, oldest first.
     */
    public function pendingOrdersQuery(int $vendorId)
    {
        return Order::where('vendor_id', $vendorId)
            ->whereIn('payment_status', [0, 1])
            ->whereIn('order_status_id', [4, 5])
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc');
    }

    /**
     * Suggested split of $amount over the vendor's pending invoices, oldest first.
     *
     * @return array<int, float> order_id => amount
     */
    public function autoSplit(int $vendorId, float $amount): array
    {
        $left = round($amount, 2);
        $split = [];

        foreach ($this->pendingOrdersQuery($vendorId)->get() as $order) {
            if ($left <= 0) {
                break;
            }

            $due = round((float) $order->total_amount - (float) ($order->paid_amount ?? 0), 2);
            if ($due <= 0) {
                continue;
            }

            $take = min($due, $left);
            $split[$order->id] = $take;
            $left = round($left - $take, 2);
        }

        return $split;
    }

    /**
     * @param  array<int|string, float|string>  $allocations  order_id => amount
     * @param  array  $meta  payment_method_id, collection_date, deposite_by, note, dsr_collection_id (optional)
     * @return Collection<VendorAccount>  created payment rows
     *
     * @throws \Exception when an invoice is invalid/fully paid or an amount exceeds its due
     */
    public function allocate(Vendor $vendor, array $allocations, array $meta): Collection
    {
        $allocations = collect($allocations)
            ->mapWithKeys(fn ($amount, $orderId) => [(int) $orderId => round((float) $amount, 2)])
            ->filter(fn ($amount) => $amount > 0);

        if ($allocations->isEmpty()) {
            throw new \Exception('Please enter an amount for at least one invoice.');
        }

        $orders = Order::where('vendor_id', $vendor->id)
            ->where('payment_status', '!=', 2)
            ->whereIn('id', $allocations->keys())
            ->orderBy('created_at', 'asc')
            ->lockForUpdate()
            ->get();

        if ($orders->count() !== $allocations->count()) {
            throw new \Exception('One or more selected invoices are invalid or already fully paid.');
        }

        $created = collect();

        foreach ($orders as $order) {
            $paymentForThisOrder = $allocations[$order->id];
            $orderTotalAmount = (float) $order->total_amount;
            $alreadyPaid = (float) ($order->paid_amount ?? 0);
            $orderRemainingAmount = round($orderTotalAmount - $alreadyPaid, 2);

            if ($paymentForThisOrder > $orderRemainingAmount) {
                throw new \Exception("Amount for invoice {$order->invoice_id} (৳" . number_format($paymentForThisOrder, 2) . ") exceeds its due (৳" . number_format($orderRemainingAmount, 2) . ").");
            }

            $created->push(VendorAccount::create([
                'vendor_id' => $vendor->id,
                'order_id' => $order->id,
                'dsr_collection_id' => $meta['dsr_collection_id'] ?? null,
                'payment_method_id' => $meta['payment_method_id'] ?? null,
                'amount' => $paymentForThisOrder,
                'type' => 2,
                'note' => $meta['note'] ?? null,
                'collection_date' => $meta['collection_date'] ?? null,
                'deposite_by' => $meta['deposite_by'] ?? null,
            ]));

            // Update order paid_amount and payment_status
            $newPaidAmount = round($alreadyPaid + $paymentForThisOrder, 2);
            $order->paid_amount = $newPaidAmount;

            if ($newPaidAmount >= $orderTotalAmount) {
                $order->payment_status = 2; // Fully Paid
                $order->paid_at = now();
            } else {
                $order->payment_status = 1; // Partially Paid
                $order->paid_at = null;
            }

            $order->save();
        }

        return $created;
    }
}
