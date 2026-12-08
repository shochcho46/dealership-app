@extends('layouts.app')

@push('custome-css')
<style>
.alloc-input.is-invalid { border-color: #dc3545; }
</style>
@endpush

@section('content')
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Map Collection to Invoices</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('dsr-collections.index') }}">Vendor Collection</a></li>
                    <li class="breadcrumb-item active">Map</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="app-content">
    <div class="container-fluid">
        <div class="card">
            <div class="card-body">
                @if(session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif
                @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        @foreach($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <!-- DSR summary -->
                <div class="row mb-3">
                    <div class="col-md-8">
                        <table class="table table-borderless table-sm mb-0">
                            <tr><th style="width:30%">Collection</th><td>DSR #{{ $dsrCollection->id }} · {{ $dsrCollection->collection_date?->format('d M Y') }}</td></tr>
                            <tr><th>Vendor</th><td><strong>{{ $dsrCollection->vendor->shop_name ?? 'N/A' }}</strong> {{ $dsrCollection->vendor->mobile ?? '' }}</td></tr>
                            <tr><th>Payment Method</th><td>{{ $dsrCollection->paymentMethod->account_name ?? ($dsrCollection->paymentMethod->name ?? 'N/A') }}</td></tr>
                            <tr><th>Deposited By</th><td>{{ $dsrCollection->depositeBy->name ?? '-' }}</td></tr>
                        </table>
                    </div>
                    <div class="col-md-4">
                        <table class="table table-sm table-bordered mb-0">
                            <tr><th>Collection amount</th><td class="text-end">৳{{ number_format($dsrCollection->amount, 2) }}</td></tr>
                            <tr><th>Already mapped</th><td class="text-end">৳{{ number_format($dsrCollection->mapped_amount, 2) }}</td></tr>
                            <tr><th>Left to map</th><td class="text-end"><strong>৳{{ number_format($unmapped, 2) }}</strong></td></tr>
                        </table>
                    </div>
                </div>

                @if($dsrCollection->payments->isNotEmpty())
                    <p class="mb-2"><strong>Already mapped:</strong>
                        @foreach($dsrCollection->payments as $payment)
                            <span class="badge bg-success">{{ $payment->order->invoice_id ?? ('#' . $payment->order_id) }} · ৳{{ number_format($payment->amount, 2) }}</span>
                        @endforeach
                    </p>
                @endif

                @if($orders->isEmpty())
                    <div class="alert alert-info">This vendor has no unpaid shipped/delivered invoices to map.</div>
                    <a href="{{ route('dsr-collections.index') }}" class="btn btn-outline-secondary">Back</a>
                @else
                    @php $totalDue = $orders->sum(fn ($o) => (float) $o->total_amount - (float) $o->paid_amount); @endphp
                    @if($totalDue < $unmapped)
                        <div class="alert alert-warning">
                            Unpaid invoices total only ৳{{ number_format($totalDue, 2) }}.
                            The remaining ৳{{ number_format($unmapped - $totalDue, 2) }} will stay unmapped on this collection.
                        </div>
                    @endif

                    <form method="POST" action="{{ route('dsr-collections.map.store', $dsrCollection) }}" id="mapForm">
                        @csrf
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped align-middle">
                                <thead>
                                    <tr>
                                        <th>Invoice</th>
                                        <th>Date</th>
                                        <th class="text-end">Total</th>
                                        <th class="text-end">Paid</th>
                                        <th class="text-end">Due</th>
                                        <th style="width:180px">Amount to apply</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($orders as $order)
                                        @php $due = round((float) $order->total_amount - (float) $order->paid_amount, 2); @endphp
                                        <tr>
                                            <td>{{ $order->invoice_id }}</td>
                                            <td>{{ $order->created_at?->format('d M Y') }}</td>
                                            <td class="text-end">৳{{ number_format($order->total_amount, 2) }}</td>
                                            <td class="text-end">৳{{ number_format($order->paid_amount, 2) }}</td>
                                            <td class="text-end">৳{{ number_format($due, 2) }}</td>
                                            <td>
                                                <input type="number" step="0.01" min="0" max="{{ $due }}"
                                                    class="form-control form-control-sm alloc-input"
                                                    name="allocations[{{ $order->id }}]"
                                                    data-due="{{ $due }}"
                                                    value="{{ old('allocations.' . $order->id, $suggested[$order->id] ?? '') }}">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <th colspan="5" class="text-end">Total to apply</th>
                                        <th>৳<span id="allocTotal">0.00</span></th>
                                    </tr>
                                    <tr>
                                        <th colspan="5" class="text-end">Will remain unmapped</th>
                                        <th>৳<span id="allocLeft">0.00</span></th>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>

                        <div id="allocError" class="alert alert-danger d-none"></div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary" id="mapSubmit">
                                <i class="mdi mdi-content-save"></i> Save to Payment Collection
                            </button>
                            <a href="{{ route('dsr-collections.index') }}" class="btn btn-outline-secondary">Cancel</a>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('custome-js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const unmapped = {{ (float) $unmapped }};
    const inputs = document.querySelectorAll('.alloc-input');
    const totalEl = document.getElementById('allocTotal');
    const leftEl = document.getElementById('allocLeft');
    const errorEl = document.getElementById('allocError');
    const submitBtn = document.getElementById('mapSubmit');
    const form = document.getElementById('mapForm');

    if (!form) return;

    function recalc() {
        let total = 0;
        let error = '';

        inputs.forEach(function (input) {
            const val = parseFloat(input.value) || 0;
            const due = parseFloat(input.dataset.due) || 0;
            const over = val < 0 || val > due + 0.0001;
            input.classList.toggle('is-invalid', over);
            if (over) error = 'An amount is more than that invoice\'s due.';
            total += val;
        });

        total = Math.round(total * 100) / 100;
        if (total > unmapped + 0.0001) {
            error = 'Total is more than the amount left to map (৳' + unmapped.toFixed(2) + ').';
        } else if (total <= 0) {
            error = 'Enter an amount for at least one invoice.';
        }

        totalEl.textContent = total.toFixed(2);
        leftEl.textContent = Math.max(0, unmapped - total).toFixed(2);
        errorEl.textContent = error;
        errorEl.classList.toggle('d-none', !error);
        submitBtn.disabled = !!error;
    }

    inputs.forEach(function (input) { input.addEventListener('input', recalc); });

    form.addEventListener('submit', function () {
        submitBtn.disabled = true; // prevent double submit
    });

    recalc();
});
</script>
@endpush
