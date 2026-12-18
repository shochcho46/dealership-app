@extends('layouts.app')

@push('custome-css')
<style>
.vendor-search-wrapper { position: relative; }
.vendor-results {
    position: absolute;
    background: white;
    border: 1px solid #ddd;
    border-top: none;
    max-height: 300px;
    overflow-y: auto;
    width: 100%;
    z-index: 1000;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}
.vendor-item { padding: 10px; border-bottom: 1px solid #eee; cursor: pointer; }
.vendor-item:hover { background-color: #f8f9fa; }
.vendor-item:last-child { border-bottom: none; }
.vendor-name { font-weight: bold; color: #333; }
.vendor-mobile { color: #666; font-size: 0.9em; }
.vendor-refundable { color: #198754; font-weight: bold; font-size: 0.9em; }
.source-row { cursor: pointer; }
.source-row.table-active td { font-weight: 600; }
</style>
@endpush

@section('content')
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">
            <div class="col-sm-6">
                <h3 class="mb-0">Settle Vendor Refund / Adjustment</h3>
            </div>
            <div class="col-sm-6">
                <ol class="breadcrumb float-sm-end">
                    <li class="breadcrumb-item"><a href="{{ route('admin.dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('vendor-refunds.index') }}">Vendor Refund</a></li>
                    <li class="breadcrumb-item active">Settle</li>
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
            <a href="{{ route('vendor-refunds.refundable') }}" class="btn btn-outline-success">
                <span class="mdi mdi-cash-refund"></span> Refundable Invoices
            </a>
        </div>

        <div class="card card-primary card-outline">
            <div class="card-header">
                <div class="card-title">Settlement Form</div>
            </div>
            <div class="card-body">
                @if(session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="alert alert-light border small">
                    When products are returned from an invoice that was already paid, the shop has paid more than the new invoice total.
                    Use this form to give that money back (<strong>Cash Refund</strong>), or use it on the same shop's
                    <strong>other unpaid invoices</strong> or <strong>old due</strong>.
                </div>

                <form action="{{ route('vendor-refunds.store') }}" method="POST" id="refundForm">
                    @csrf

                    <!-- Step 1: vendor -->
                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3 vendor-search-wrapper">
                                <label class="form-label">Vendor (Shop) <span class="text-danger">*</span></label>
                                <input type="text" id="vendor_search" class="form-control"
                                    placeholder="Search vendor by name or mobile..." autocomplete="off"
                                    value="{{ $order->vendor->shop_name ?? '' }}">
                                <input type="hidden" id="vendor_id" value="{{ old('vendor_id', $order->vendor_id ?? '') }}" name="vendor_id">
                                <div id="vendor_results" class="vendor-results"></div>
                            </div>
                        </div>
                    </div>

                    <!-- Step 2: refundable invoice -->
                    <div id="source_section" class="mb-3" style="display:none;">
                        <label class="form-label">Invoice with refundable amount <span class="text-danger">*</span></label>
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:40px;"></th>
                                        <th>Invoice</th>
                                        <th>Date</th>
                                        <th class="text-end">Invoice Total (after return)</th>
                                        <th class="text-end">Paid</th>
                                        <th class="text-end">Refundable</th>
                                    </tr>
                                </thead>
                                <tbody id="source_rows"></tbody>
                            </table>
                        </div>
                    </div>

                    <div id="settle_section" style="display:none;">
                        <!-- Step 3: type -->
                        <div class="mb-3">
                            <label class="form-label d-block">How to settle <span class="text-danger">*</span></label>
                            <div class="btn-group" role="group">
                                <input type="radio" class="btn-check" name="type" id="type_1" value="1" {{ old('type', '1') == '1' ? 'checked' : '' }}>
                                <label class="btn btn-outline-danger" for="type_1"><i class="mdi mdi-cash-refund"></i> Cash Refund</label>

                                <input type="radio" class="btn-check" name="type" id="type_2" value="2" {{ old('type') == '2' ? 'checked' : '' }}>
                                <label class="btn btn-outline-primary" for="type_2"><i class="mdi mdi-file-swap"></i> Adjust to Other Invoice</label>

                                <input type="radio" class="btn-check" name="type" id="type_3" value="3" {{ old('type') == '3' ? 'checked' : '' }}>
                                <label class="btn btn-outline-info" for="type_3"><i class="mdi mdi-history"></i> Adjust to Old Due</label>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Amount <span class="text-danger">*</span></label>
                                    <input type="number" name="amount" id="amount" class="form-control" step="0.01" min="0.01"
                                        value="{{ old('amount') }}" required>
                                    <small class="text-muted">Max: ৳<span id="max_amount">0.00</span></small>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Date <span class="text-danger">*</span></label>
                                    <input type="date" name="refund_date" class="form-control"
                                        value="{{ old('refund_date', date('Y-m-d')) }}" required>
                                </div>
                            </div>
                            <div class="col-md-3 type-panel type-1">
                                <div class="mb-3">
                                    <label class="form-label">Paid Out Via <span class="text-danger">*</span></label>
                                    <select name="payment_method_id" id="payment_method_id" class="form-select">
                                        <option value="">Select Payment Method</option>
                                        @foreach($paymentMethods as $method)
                                            <option value="{{ $method->id }}" {{ old('payment_method_id') == $method->id ? 'selected' : '' }}>
                                                {{ $method->name }} @if($method->account_name) — {{ $method->account_name }} @endif
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="mb-3">
                                    <label class="form-label">Handled By</label>
                                    <select name="deposite_by" class="form-select">
                                        @foreach($admins as $admin)
                                            <option value="{{ $admin->id }}" {{ old('deposite_by', $currentAdmin->id) == $admin->id ? 'selected' : '' }}>
                                                {{ $admin->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Adjust to invoice -->
                        <div class="type-panel type-2 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label mb-0">Unpaid invoices of this vendor</label>
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="auto_split">
                                    <i class="mdi mdi-auto-fix"></i> Fill oldest first
                                </button>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm mb-1">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Invoice</th>
                                            <th>Date</th>
                                            <th class="text-end">Total</th>
                                            <th class="text-end">Due</th>
                                            <th style="width:180px;">Adjust Amount</th>
                                        </tr>
                                    </thead>
                                    <tbody id="target_rows"></tbody>
                                    <tfoot>
                                        <tr>
                                            <th colspan="4" class="text-end">Total adjusted</th>
                                            <th>৳<span id="alloc_total">0.00</span></th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                            <small class="text-muted">The adjusted amounts must add up to the Amount above.</small>
                        </div>

                        <!-- Adjust to old due -->
                        <div class="type-panel type-3 mb-3">
                            <div class="alert alert-info mb-0">
                                Vendor's old due (not linked to any invoice): <strong>৳<span id="old_due">0.00</span></strong>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Note <span class="text-muted">(Optional)</span></label>
                            <textarea name="note" class="form-control" rows="2"
                                placeholder="e.g. Shop closed, products returned">{{ old('note') }}</textarea>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-success">
                                <i class="mdi mdi-check"></i> Save Settlement
                            </button>
                            <a href="{{ route('vendor-refunds.index') }}" class="btn btn-secondary">
                                <i class="mdi mdi-arrow-left"></i> Cancel
                            </a>
                        </div>
                    </div>

                    <div id="no_refundable" class="alert alert-warning" style="display:none;">
                        This vendor has no invoice with a refundable amount.
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('custome-js')
<script>
$(document).ready(function () {
    const ordersUrl = "{{ route('vendor-refunds.vendor.orders', ['vendor' => '__ID__']) }}";
    const preselectOrder = "{{ old('order_id', $order->id ?? '') }}";
    const oldAllocations = @json(old('allocations', []));
    let data = null;
    let searchTimeout;

    const money = v => (parseFloat(v) || 0).toFixed(2);
    const esc = s => $('<div>').text(s ?? '').html();

    // ---- Vendor search ----
    $('#vendor_search').on('input', function () {
        const q = $(this).val().trim();
        clearTimeout(searchTimeout);
        if (q.length < 2) { $('#vendor_results').empty().hide(); return; }

        searchTimeout = setTimeout(function () {
            $.get("{{ route('vendor-refunds.vendors.search') }}", { q: q }, function (vendors) {
                let html = '';
                if (!vendors.length) {
                    html = '<div class="vendor-item text-muted">No vendors found</div>';
                } else {
                    vendors.forEach(function (v) {
                        html += `<div class="vendor-item" data-id="${v.id}" data-name="${esc(v.shop_name)}">
                                    <div class="vendor-name">${esc(v.shop_name)}</div>
                                    <div class="vendor-mobile">Mobile: ${esc(v.mobile)}</div>
                                    <div class="vendor-refundable">Refundable: ৳${money(v.refundable)}</div>
                                 </div>`;
                    });
                }
                $('#vendor_results').html(html).show();
            });
        }, 300);
    });

    $(document).on('click', '#vendor_results .vendor-item[data-id]', function () {
        $('#vendor_search').val($(this).data('name'));
        $('#vendor_id').val($(this).data('id'));
        $('#vendor_results').empty().hide();
        loadVendor($(this).data('id'));
    });

    $(document).on('click', function (e) {
        if (!$(e.target).closest('#vendor_search, #vendor_results').length) {
            $('#vendor_results').hide();
        }
    });

    // ---- Load vendor invoices ----
    function loadVendor(vendorId, selectOrderId) {
        $('#source_section, #settle_section, #no_refundable').hide();
        $.get(ordersUrl.replace('__ID__', vendorId), function (res) {
            data = res;
            $('#vendor_search').val(res.vendor.shop_name);
            $('#old_due').text(money(res.old_due));

            if (!res.refundable.length) {
                $('#no_refundable').show();
                return;
            }

            let rows = '';
            res.refundable.forEach(function (o) {
                rows += `<tr class="source-row" data-id="${o.id}" data-surplus="${o.surplus}">
                            <td class="text-center"><input type="radio" name="order_id" value="${o.id}" class="form-check-input"></td>
                            <td>${esc(o.invoice_id)}</td>
                            <td>${esc(o.date)}</td>
                            <td class="text-end">৳${money(o.total_amount)}</td>
                            <td class="text-end">৳${money(o.paid_amount)}</td>
                            <td class="text-end text-success fw-bold">৳${money(o.surplus)}</td>
                         </tr>`;
            });
            $('#source_rows').html(rows);

            let targets = '';
            res.pending.forEach(function (o) {
                const val = oldAllocations[o.id] ?? '';
                targets += `<tr>
                                <td>${esc(o.invoice_id)}</td>
                                <td>${esc(o.date)}</td>
                                <td class="text-end">৳${money(o.total_amount)}</td>
                                <td class="text-end text-danger">৳${money(o.due)}</td>
                                <td><input type="number" step="0.01" min="0" max="${o.due}" data-due="${o.due}"
                                        name="allocations[${o.id}]" class="form-control form-control-sm alloc-input" value="${val}"></td>
                            </tr>`;
            });
            if (!res.pending.length) {
                targets = '<tr><td colspan="5" class="text-center text-muted">No unpaid invoices for this vendor.</td></tr>';
            }
            $('#target_rows').html(targets);
            updateAllocTotal();

            $('#source_section').show();
            const pick = selectOrderId && $(`.source-row[data-id="${selectOrderId}"]`).length
                ? selectOrderId
                : (res.refundable.length === 1 ? res.refundable[0].id : null);
            if (pick) { selectSource(pick, !!selectOrderId && "{{ old('amount') }}" !== ''); }
        });
    }

    function selectSource(orderId, keepAmount) {
        const row = $(`.source-row[data-id="${orderId}"]`);
        $('.source-row').removeClass('table-active');
        row.addClass('table-active').find('input[type=radio]').prop('checked', true);

        const surplus = parseFloat(row.data('surplus'));
        $('#max_amount').text(money(surplus));
        $('#amount').attr('max', surplus);
        if (!keepAmount) { $('#amount').val(money(surplus)); }
        $('#settle_section').show();
        toggleType();
    }

    $(document).on('click', '.source-row', function () {
        selectSource($(this).data('id'), false);
    });

    // ---- Settlement type ----
    function toggleType() {
        const type = $('input[name=type]:checked').val();
        $('.type-panel').hide();
        $('.type-' + type).show();
        $('#payment_method_id').prop('required', type === '1');
        $('.alloc-input').prop('disabled', type !== '2');
    }
    $('input[name=type]').on('change', toggleType);

    // ---- Allocations ----
    function updateAllocTotal() {
        let total = 0;
        $('.alloc-input').each(function () { total += parseFloat($(this).val()) || 0; });
        $('#alloc_total').text(total.toFixed(2));
        return Math.round(total * 100) / 100;
    }
    $(document).on('input', '.alloc-input', updateAllocTotal);

    $('#auto_split').on('click', function () {
        let left = parseFloat($('#amount').val()) || 0;
        $('.alloc-input').each(function () {
            const take = Math.min(parseFloat($(this).data('due')) || 0, left);
            $(this).val(take > 0 ? take.toFixed(2) : '');
            left = Math.round((left - Math.max(take, 0)) * 100) / 100;
        });
        updateAllocTotal();
    });

    // ---- Validation ----
    $('#refundForm').on('submit', function (e) {
        const type = $('input[name=type]:checked').val();
        const amount = Math.round((parseFloat($('#amount').val()) || 0) * 100) / 100;
        const max = parseFloat($('#amount').attr('max')) || 0;

        let error = null;
        if (!$('input[name=order_id]:checked').val()) error = 'Please select the returned invoice.';
        else if (amount <= 0 || amount > max) error = 'Amount must be between 0.01 and ' + money(max) + '.';
        else if (type === '1' && !$('#payment_method_id').val()) error = 'Please select how the money was paid out.';
        else if (type === '2' && updateAllocTotal() !== amount) error = 'Invoice amounts must add up to ৳' + money(amount) + '.';
        else if (type === '3' && amount > (parseFloat(data?.old_due) || 0)) error = 'Amount is more than the old due (৳' + money(data?.old_due) + ').';

        if (error) { e.preventDefault(); alert(error); return false; }
    });

    // ---- Preload (coming from a return, or after a validation error) ----
    if ($('#vendor_id').val()) {
        loadVendor($('#vendor_id').val(), preselectOrder);
    }
});
</script>
@endpush
