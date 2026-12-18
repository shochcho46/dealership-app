@extends('layouts.app')

@push('custome-css')
<style>
.vendor-search-wrapper { position: relative; }
.vendor-results {
    position: absolute;
    background: white;
    border: 1px solid #ddd;
    border-top: none;
    max-height: 280px;
    overflow-y: auto;
    width: 100%;
    z-index: 1000;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.vendor-item { padding: 8px 12px; border-bottom: 1px solid #eee; cursor: pointer; }
.vendor-item:hover { background-color: #f8f9fa; }
.vendor-item:last-child { border-bottom: none; }
.vendor-name { font-weight: bold; color: #333; }
.vendor-mobile { color: #666; font-size: 0.85em; }
</style>
@endpush

@section('content')
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Vendor Refund / Adjustment</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active">Vendor Refund</li>
                </ol>
            </div>
        </div>
    </div>
</div>

<div class="app-content">
    <div class="container-fluid">

        <!-- Summary Cards -->
        <div class="row mb-4">
            <div class="col-lg-6 col-md-6">
                <div class="card text-white bg-success">
                    <div class="card-body">
                        <div class="d-flex justify-content-between">
                            <div>
                                <h4>৳{{ number_format($filteredTotal, 2) }}</h4>
                                <p class="mb-0">Total Settled (Filtered)</p>
                            </div>
                            <div class="align-self-center">
                                <i class="mdi mdi-cash-refund" style="font-size:2rem;"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6 col-md-6">
                <a href="{{ route('vendor-refunds.refundable') }}" class="text-decoration-none">
                    <div class="card text-white {{ $pendingTotal > 0 ? 'bg-warning' : 'bg-secondary' }}">
                        <div class="card-body">
                            <div class="d-flex justify-content-between">
                                <div>
                                    <h4>৳{{ number_format($pendingTotal, 2) }}</h4>
                                    <p class="mb-0">Waiting to be settled (all vendors) →</p>
                                </div>
                                <div class="align-self-center">
                                    <i class="mdi mdi-clock-alert-outline" style="font-size:2rem;"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">Settlements</h5>
                    <div class="d-flex gap-2">
                        <a href="{{ route('vendor-refunds.refundable') }}" class="btn btn-outline-success">
                            <i class="mdi mdi-format-list-checks"></i> Refundable Invoices
                        </a>
                        <a href="{{ route('vendor-refunds.create') }}" class="btn btn-success">
                            <i class="mdi mdi-plus"></i> New Settlement
                        </a>
                    </div>
                </div>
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

                <!-- Filters -->
                <form method="GET" id="filterForm" class="mb-4">
                    <div class="row g-2">
                        <div class="col-md-3">
                            <div class="vendor-search-wrapper">
                                <input type="text" id="filter_vendor_search" class="form-control"
                                    placeholder="Search vendor by name / mobile..."
                                    value="{{ $selectedVendor ? $selectedVendor->shop_name : '' }}" autocomplete="off">
                                <input type="hidden" name="vendor_id" id="filter_vendor_id" value="{{ request('vendor_id') }}">
                                <div id="filter_vendor_results" class="vendor-results"></div>
                            </div>
                        </div>
                        <div class="col-md-2">
                            <select name="type_filter" class="form-select">
                                <option value="">All Types</option>
                                @foreach(\Modules\Product\Models\VendorRefund::TYPES as $key => $label)
                                    <option value="{{ $key }}" {{ request('type_filter') == $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_from" class="form-control" value="{{ request('date_from') }}">
                        </div>
                        <div class="col-md-2">
                            <input type="date" name="date_to" class="form-control" value="{{ request('date_to') }}">
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-primary w-100"><i class="mdi mdi-filter"></i></button>
                        </div>
                        <div class="col-md-1">
                            <a href="{{ route('vendor-refunds.index') }}" class="btn btn-outline-secondary w-100"><i class="mdi mdi-refresh"></i></a>
                        </div>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-bordered table-striped">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Date</th>
                                <th>Vendor</th>
                                <th>Returned Invoice</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Settled To</th>
                                <th>Handled By</th>
                                <th>Note</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($refunds as $refund)
                                <tr>
                                    <td>{{ $loop->iteration + ($refunds->currentPage() - 1) * $refunds->perPage() }}</td>
                                    <td>{{ $refund->refund_date?->format('d M Y') }}</td>
                                    <td>
                                        <strong>{{ $refund->vendor->shop_name ?? 'N/A' }}</strong><br>
                                        <small class="text-muted">{{ $refund->vendor->mobile ?? '' }}</small>
                                    </td>
                                    <td>{{ $refund->order->invoice_id ?? ('#' . $refund->order_id) }}</td>
                                    <td><span class="badge {{ $refund->type_badge_class }}">{{ $refund->type_text }}</span></td>
                                    <td><strong>৳{{ number_format($refund->amount, 2) }}</strong></td>
                                    <td>
                                        @if($refund->type === \Modules\Product\Models\VendorRefund::TYPE_CASH)
                                            {{ $refund->paymentMethod->account_name ?? ($refund->paymentMethod->name ?? '-') }}
                                        @elseif($refund->type === \Modules\Product\Models\VendorRefund::TYPE_INVOICE)
                                            @foreach($refund->vendorAccounts->where('type', 2)->whereNotNull('order_id') as $row)
                                                <small>{{ $row->order->invoice_id ?? ('#' . $row->order_id) }}: ৳{{ number_format($row->amount, 2) }}</small><br>
                                            @endforeach
                                        @else
                                            Old due
                                        @endif
                                    </td>
                                    <td>
                                        {{ $refund->depositeBy->name ?? '-' }}
                                        @if($refund->createdBy)
                                            <br><small class="text-muted">by {{ $refund->createdBy->name }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if($refund->note)
                                            <span title="{{ $refund->note }}">{{ Str::limit($refund->note, 30) }}</span>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-outline-danger delete-btn"
                                            data-bs-toggle="modal" data-bs-target="#deleteModal"
                                            data-url="{{ route('vendor-refunds.destroy', $refund) }}"
                                            title="Delete & reverse">
                                            <span class="mdi mdi-delete"></span>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="10" class="text-center text-muted py-4">No settlements found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($refunds->hasPages())
                    <div class="mt-3">{{ $refunds->links() }}</div>
                @endif
            </div>
        </div>

        @include('components.delete')
    </div>
</div>
@endsection

@push('custome-js')
<script>
$(document).ready(function () {
    let searchTimeout;
    const esc = s => $('<div>').text(s ?? '').html();

    $('#filter_vendor_search').on('input', function () {
        const q = $(this).val().trim();
        clearTimeout(searchTimeout);
        if (q.length < 2) {
            $('#filter_vendor_results').empty().hide();
            if (!q) { $('#filter_vendor_id').val(''); }
            return;
        }
        searchTimeout = setTimeout(function () {
            $.get("{{ route('vendor-refunds.vendors.search') }}", { q: q }, function (vendors) {
                let html = vendors.length ? '' : '<div class="vendor-item text-muted">No vendors found</div>';
                vendors.forEach(function (v) {
                    html += `<div class="vendor-item" data-id="${v.id}" data-name="${esc(v.shop_name)}">
                                <div class="vendor-name">${esc(v.shop_name)}</div>
                                <div class="vendor-mobile">Mobile: ${esc(v.mobile)}</div>
                             </div>`;
                });
                $('#filter_vendor_results').html(html).show();
            });
        }, 300);
    });

    $(document).on('click', '#filter_vendor_results .vendor-item[data-id]', function () {
        $('#filter_vendor_id').val($(this).data('id'));
        $('#filter_vendor_search').val($(this).data('name'));
        $('#filter_vendor_results').empty().hide();
        $('#filterForm').submit();
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('#filter_vendor_search, #filter_vendor_results').length) {
            $('#filter_vendor_results').hide();
        }
    });
});
</script>
@endpush
