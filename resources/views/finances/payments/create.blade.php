@extends('layouts.app')

@section('title', 'Add a payment')

@section('content')
    @php
        $chosen = old('invoice', request('invoice'));
        $err = fn($field) => $errors->has($field) ? 'is-invalid' : '';
        $groups = ['sale' => 'Sales invoices (money received)', 'purchase' => 'Purchase invoices (money paid)'];
    @endphp

    <div class="container mt-4">
        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
            <h1 class="mb-0">Add a Payment</h1>
            @canroute('finances.payments.index')
            <a href="{{ route('finances.payments.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left"></i> Back</a>
            @endcanroute
        </div>

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        @if(collect($invoices)->every->isEmpty())
            <div class="alert alert-info">There is no unpaid invoice. Issue a sales invoice or validate a purchase invoice first.</div>
        @else
            <form method="POST" action="{{ route('finances.payments.store') }}">
                @csrf
                <div class="card shadow-sm mb-3">
                    <div class="card-body row g-3">
                        <div class="col-12">
                            <label for="invoice" class="form-label">Invoice *</label>
                            <select name="invoice" id="invoice" data-picker="invoice" class="form-select {{ $err('invoice') }}" required>
                                <option value="">Choose an unpaid invoice</option>
                                @foreach($groups as $kind => $label)
                                    @if($invoices[$kind]->isNotEmpty())
                                        <optgroup label="{{ $label }}">
                                            @foreach($invoices[$kind] as $invoice)
                                                @php $partner = $kind === 'sale' ? $invoice->customer : $invoice->supplier; @endphp
                                                <option value="{{ $kind }}:{{ $invoice->id }}" data-balance="{{ number_format((float) $invoice->balance_due, 2, '.', '') }}"
                                                    data-details="{{ json_encode([
                                                        'Date' => $invoice->date?->format('d/m/Y'),
                                                        'Due' => $invoice->due_date?->format('d/m/Y'),
                                                        'Balance due' => number_format((float) $invoice->balance_due, 2, '.', ' ') . ' ' . $invoice->currency,
                                                    ]) }}" @selected($chosen === $kind . ':' . $invoice->id)>{{ $invoice->invoice_number }} — {{ $partner->name ?? '?' }}</option>
                                            @endforeach
                                        </optgroup>
                                    @endif
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <label for="amount" class="form-label">Amount *</label>
                            <input type="number" step="0.01" min="0.01" name="amount" id="amount"
                                class="form-control {{ $err('amount') }}" value="{{ old('amount') }}" required>
                            <div class="form-text" id="balanceHelp"></div>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <label for="payment_date" class="form-label">Date *</label>
                            <input type="date" name="payment_date" id="payment_date" class="form-control {{ $err('payment_date') }}"
                                value="{{ old('payment_date', today()->format('Y-m-d')) }}" required>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <label for="payment_method" class="form-label">Method *</label>
                            <select name="payment_method" id="payment_method" class="form-select {{ $err('payment_method') }}" required>
                                @foreach(\App\Models\Finance\Payment::METHODS as $key => $label)
                                    <option value="{{ $key }}" @selected(old('payment_method') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6 col-lg-3">
                            <label for="reference" class="form-label">Reference</label>
                            <input type="text" name="reference" id="reference" maxlength="255" class="form-control {{ $err('reference') }}"
                                placeholder="Cheque n°, transfer n°..." value="{{ old('reference') }}">
                        </div>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save payment</button>
            </form>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            const invoice = document.getElementById('invoice');
            if (!invoice) return;
            const amount = document.getElementById('amount');
            const help = document.getElementById('balanceHelp');

            // Proposes the whole balance of the chosen invoice
            function showBalance(fill) {
                const balance = invoice.selectedOptions[0]?.dataset.balance;
                help.textContent = balance ? 'Balance due: ' + balance : '';
                amount.max = balance ?? '';
                if (fill) amount.value = balance ?? '';
            }
            invoice.addEventListener('change', () => showBalance(true));
            showBalance(!amount.value);
        })();
    </script>
@endpush
