<?php

namespace Modules\Product\Http\Controllers;

use App\Models\Admin;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Product\Models\Order;
use Modules\Product\Models\PaymentMethod;
use Modules\Product\Models\Vendor;
use Modules\Product\Models\VendorRefund;
use Modules\Product\Services\PaymentAllocationService;
use Modules\Product\Services\VendorRefundService;

/**
 * Vendor Refund / Adjustment: settle money a vendor overpaid after a return on a paid invoice.
 */
class VendorRefundController extends Controller
{
    public function index(Request $request)
    {
        $this->checkPermission();

        $filtered = VendorRefund::query()
            ->when($request->filled('vendor_id'), fn ($q) => $q->where('vendor_id', $request->vendor_id))
            ->when($request->filled('type_filter'), fn ($q) => $q->where('type', $request->type_filter))
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('refund_date', '>=', $request->date_from))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('refund_date', '<=', $request->date_to));

        $filteredTotal = (clone $filtered)->sum('amount');

        $refunds = $filtered->with(['vendor', 'order', 'paymentMethod', 'createdBy', 'depositeBy', 'vendorAccounts.order'])
            ->orderBy('id', 'desc')
            ->paginate($request->get('limit', 50))
            ->appends($request->query());

        $pendingTotal = (float) Order::refundable()
            ->selectRaw('SUM(COALESCE(paid_amount, 0) - total_amount) as surplus')
            ->value('surplus');

        $selectedVendor = $request->filled('vendor_id') ? Vendor::find($request->vendor_id) : null;

        return view('product::vendor_refund.index', compact('refunds', 'filteredTotal', 'pendingTotal', 'selectedVendor'));
    }

    /**
     * Invoices that still hold an unsettled surplus, grouped by vendor
     */
    public function refundable()
    {
        $this->checkPermission();

        $orders = Order::refundable()
            ->with('vendor')
            ->orderBy('vendor_id')
            ->orderBy('id')
            ->get();

        $groups = $orders->groupBy('vendor_id');

        return view('product::vendor_refund.refundable', compact('groups'));
    }

    public function create(Request $request)
    {
        $this->checkPermission();

        $order = $request->filled('order') ? Order::with('vendor')->find($request->order) : null;
        $paymentMethods = PaymentMethod::orderBy('id')->get();
        $admins = Admin::where('status', 1)->orderBy('name')->get();
        $currentAdmin = auth()->guard('admin')->user();

        return view('product::vendor_refund.create', compact('order', 'paymentMethods', 'admins', 'currentAdmin'));
    }

    public function store(Request $request, VendorRefundService $service)
    {
        $this->checkPermission();

        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'type' => 'required|in:1,2,3',
            'amount' => 'required|numeric|min:0.01',
            'refund_date' => 'required|date',
            'payment_method_id' => 'required_if:type,1|nullable|exists:payment_methods,id',
            'deposite_by' => 'nullable|exists:admins,id',
            'note' => 'nullable|string|max:1000',
            'allocations' => 'required_if:type,2|array',
            'allocations.*' => 'nullable|numeric|min:0',
        ], [
            'payment_method_id.required_if' => 'Select the payment method used for the cash refund.',
            'allocations.required_if' => 'Enter an amount for at least one invoice.',
        ]);

        try {
            $refund = $service->settle((int) $request->order_id, $request->only([
                'type', 'amount', 'refund_date', 'payment_method_id', 'deposite_by', 'note', 'allocations',
            ]));

            $refund->load(['vendor', 'order']);

            return redirect()->route('vendor-refunds.index')
                ->with('success', $refund->type_text . ' of ৳' . number_format($refund->amount, 2)
                    . ' recorded for ' . ($refund->vendor->shop_name ?? '') . ' (invoice ' . ($refund->order->invoice_id ?? '') . ').');
        } catch (\Exception $e) {
            return back()->withInput()->with('error', 'Settlement failed: ' . $e->getMessage());
        }
    }

    public function destroy(VendorRefund $vendorRefund, VendorRefundService $service)
    {
        $this->checkPermission();

        try {
            $service->reverse($vendorRefund);

            return redirect()->route('vendor-refunds.index')
                ->with('success', 'Settlement deleted and reversed.');
        } catch (\Exception $e) {
            return back()->with('error', 'Failed to delete settlement: ' . $e->getMessage());
        }
    }

    /**
     * AJAX: vendor search with refundable amount
     */
    public function searchVendors(Request $request)
    {
        $search = $request->get('q', '');

        $vendors = Vendor::where(function ($q) use ($search) {
            $q->where('shop_name', 'LIKE', "%{$search}%")
              ->orWhere('mobile', 'LIKE', "%{$search}%");
        })->limit(10)->get(['id', 'shop_name', 'mobile', 'full_address']);

        return response()->json($vendors->map(fn ($v) => [
            'id' => $v->id,
            'shop_name' => $v->shop_name,
            'mobile' => $v->mobile,
            'full_address' => $v->full_address,
            'refundable' => $v->refundableAmount(),
        ]));
    }

    /**
     * AJAX: a vendor's refundable invoices, pending invoices (adjustment targets) and old due
     */
    public function vendorOrders(Vendor $vendor, PaymentAllocationService $allocator)
    {
        $refundable = Order::refundable()
            ->where('vendor_id', $vendor->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'invoice_id' => $o->invoice_id,
                'date' => $o->created_at?->format('d M Y'),
                'total_amount' => round((float) $o->total_amount, 2),
                'paid_amount' => round((float) $o->paid_amount, 2),
                'surplus' => $o->surplus,
            ]);

        $pending = $allocator->pendingOrdersQuery($vendor->id)
            ->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'invoice_id' => $o->invoice_id,
                'date' => $o->created_at?->format('d M Y'),
                'total_amount' => round((float) $o->total_amount, 2),
                'due' => round((float) $o->total_amount - (float) ($o->paid_amount ?? 0), 2),
            ])
            ->filter(fn ($o) => $o['due'] > 0)
            ->values();

        return response()->json([
            'vendor' => ['id' => $vendor->id, 'shop_name' => $vendor->shop_name, 'mobile' => $vendor->mobile],
            'refundable' => $refundable,
            'pending' => $pending,
            'old_due' => max(0, round((float) $vendor->old_due, 2)),
        ]);
    }

    private function checkPermission(): void
    {
        abort_unless(auth()->guard('admin')->user()?->can('vendor_refund_list'), 403);
    }
}
