@extends('layouts.app')

@section('content')
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Refundable Invoices</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('vendor-refunds.index') }}">Vendor Refund</a></li>
                    <li class="breadcrumb-item active">Refundable</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="app-content">
    <div class="container-fluid">
        <div class="d-flex gap-2 mb-3">
            <a href="{{ route('vendor-refunds.index') }}" class="btn btn-outline-primary">
                <span class="mdi mdi-format-list-text"></span> All Settlements
            </a>
        </div>

        <div class="card card-primary card-outline">
            <div class="card-header">
                <div class="card-title">Invoices paid more than their total (after returns)</div>
            </div>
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

                @forelse($groups as $vendorOrders)
                    @php $vendor = $vendorOrders->first()->vendor; @endphp
                    <div class="mb-4">
                        <div class="d-flex justify-content-between align-items-center bg-light border rounded p-2 mb-2">
                            <div>
                                <strong>{{ $vendor->shop_name ?? 'N/A' }}</strong>
                                <small class="text-muted ms-2">{{ $vendor->mobile ?? '' }}</small>
                            </div>
                            <span class="badge bg-success fs-6">৳{{ number_format($vendorOrders->sum('surplus'), 2) }}</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm mb-0">
                                <thead>
                                    <tr>
                                        <th>Invoice</th>
                                        <th>Date</th>
                                        <th class="text-end">Returned Qty</th>
                                        <th class="text-end">Invoice Total</th>
                                        <th class="text-end">Paid</th>
                                        <th class="text-end">Refundable</th>
                                        <th style="width:120px;">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($vendorOrders as $order)
                                        <tr>
                                            <td>{{ $order->invoice_id }}</td>
                                            <td>{{ $order->created_at?->format('d M Y') }}</td>
                                            <td class="text-end">{{ (int) $order->total_return_quantity + (int) $order->total_damage_quantity + (int) $order->total_lost_quantity }}</td>
                                            <td class="text-end">৳{{ number_format($order->total_amount, 2) }}</td>
                                            <td class="text-end">৳{{ number_format($order->paid_amount, 2) }}</td>
                                            <td class="text-end text-success fw-bold">৳{{ number_format($order->surplus, 2) }}</td>
                                            <td>
                                                <a href="{{ route('vendor-refunds.create', ['order' => $order->id]) }}" class="btn btn-sm btn-success">
                                                    <i class="mdi mdi-cash-refund"></i> Settle
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <div class="text-center text-muted py-4">
                        <i class="mdi mdi-check-circle-outline" style="font-size:2rem;"></i>
                        <p class="mb-0">Nothing to settle. No invoice is paid more than its total.</p>
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
