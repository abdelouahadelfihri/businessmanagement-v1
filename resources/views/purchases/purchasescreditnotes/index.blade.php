@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">List of Supplier Credit Notes</h1>

        <div class="mb-3">
            @canroute('purchases.purchasescreditnotes.create')
            <a class="btn btn-primary rounded-pill shadow-sm d-inline-flex align-items-center gap-2"
                href="{{ route('purchases.purchasescreditnotes.create') }}">
                <i class="bi bi-plus-lg"></i> Add a New Credit Note
            </a>
            @endcanroute
        </div>

        @if(session('success'))
            <div class="alert alert-success">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger">{{ session('error') }}</div>
        @endif

        {{-- Ready-made lists --}}
        @include('partials.quick-queries', [
            'route' => 'purchases.purchasescreditnotes.index',
            'queries' => \App\Models\Purchases\PurchaseCreditNote::QUICK_QUERIES,
            'counts' => $quickCounts,
            'current' => $quick,
        ])

        {{-- Filter & search form --}}
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="{{ route('purchases.purchasescreditnotes.index') }}" class="row g-2 align-items-end">
                    @if($quick)
                        <input type="hidden" name="quick" value="{{ $quick }}">
                    @endif
                    <div class="col-md-4">
                        <label for="search" class="form-label mb-1">Search</label>
                        <input type="text" name="search" id="search" class="form-control"
                            placeholder="Credit note n°, return, invoice, supplier..." value="{{ request('search') }}">
                    </div>

                    <div class="col-md-4">
                        <label for="supplier_id" class="form-label mb-1">Supplier</label>
                        <select name="supplier_id" id="supplier_id" data-picker="supplier" class="form-select">
                            <option value="">All suppliers</option>
                            @foreach($suppliers as $supplier)
                                <option value="{{ $supplier->id }}" data-details="{{ json_encode($supplier->pickerDetails()) }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label for="unused" class="form-label mb-1">Credit</label>
                        <select name="unused" id="unused" class="form-select">
                            <option value="">All credit notes</option>
                            <option value="1" @selected(request('unused'))>With credit left to use</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="status" class="form-label mb-1">Status</label>
                        <select name="status" id="status" class="form-select">
                            <option value="">All statuses</option>
                            @foreach(\App\Models\Purchases\PurchaseCreditNote::STATUSES as $key => $label)
                                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label for="reason_type" class="form-label mb-1">Reason</label>
                        <select name="reason_type" id="reason_type" class="form-select">
                            <option value="">All reasons</option>
                            @foreach(\App\Models\Purchases\PurchaseCreditNote::REASONS as $key => $label)
                                <option value="{{ $key }}" @selected(request('reason_type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-2">
                        <label for="date_from" class="form-label mb-1">From</label>
                        <input type="date" name="date_from" id="date_from" class="form-control"
                            value="{{ request('date_from') }}">
                    </div>

                    <div class="col-md-2">
                        <label for="date_to" class="form-label mb-1">To</label>
                        <input type="date" name="date_to" id="date_to" class="form-control"
                            value="{{ request('date_to') }}">
                    </div>

                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary" title="Filter">
                            <i class="bi bi-funnel"></i>
                        </button>
                        <a href="{{ route('purchases.purchasescreditnotes.index') }}" class="btn btn-outline-secondary"
                            title="Reset filters">
                            <i class="bi bi-x-circle"></i>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        @if($creditNotes->isEmpty())
            <div class="alert alert-info">No credit notes found.</div>
        @else
            <div class="card shadow-sm">
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table id="creditNotesTable"
                            class="table table-striped table-hover table-bordered align-middle mb-0">
                            <thead class="table-dark">
                                <tr>
                                    <th>#</th>
                                    <th>Credit note n°</th>
                                    <th>Return / invoice</th>
                                    <th>Supplier</th>
                                    <th>Date</th>
                                    <th>Reason</th>
                                    <th class="text-end">Total</th>
                                    <th class="text-end">Credit left</th>
                                    <th>Status</th>
                                    <th class="text-center" style="width: 170px;">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($creditNotes as $note)
                                    <tr>
                                        <td>{{ $note->id }}</td>
                                        <td>{{ $note->credit_note_number }}</td>
                                        <td>{{ $note->purchaseReturn->return_number ?? ($note->invoice->invoice_number ?? '—') }}</td>
                                        <td>{{ $note->supplier->name ?? '—' }}</td>
                                        <td>{{ optional($note->date)->format('Y-m-d') }}</td>
                                        <td>{{ \App\Models\Purchases\PurchaseCreditNote::REASONS[$note->reason_type] ?? ($note->reason_type ?? '—') }}</td>
                                        <td class="text-end">{{ number_format($note->total, 2) }} {{ $note->currency }}</td>
                                        <td class="text-end">{{ $note->status === 'validated' ? number_format($note->remaining, 2) : '—' }}</td>
                                        <td>
                                            <span
                                                class="badge bg-{{ \App\Models\Purchases\PurchaseCreditNote::STATUS_COLORS[$note->status] ?? 'secondary' }}">
                                                {{ \App\Models\Purchases\PurchaseCreditNote::STATUSES[$note->status] ?? ucfirst($note->status) }}
                                            </span>
                                        </td>
                                        <td class="text-center">
                                            <div class="d-flex justify-content-center gap-1">
                                                @canroute('purchases.purchasescreditnotes.show')
                                                <a href="{{ route('purchases.purchasescreditnotes.show', $note) }}"
                                                    class="btn btn-sm btn-info" title="View">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                @endcanroute

                                                @if($note->isDraft())
                                                    @canroute('purchases.purchasescreditnotes.edit')
                                                    <a href="{{ route('purchases.purchasescreditnotes.edit', $note) }}"
                                                        class="btn btn-sm btn-warning" title="Edit">
                                                        <i class="bi bi-pencil-square"></i>
                                                    </a>
                                                    @endcanroute

                                                    @canroute('purchases.purchasescreditnotes.validate')
                                                    <form action="{{ route('purchases.purchasescreditnotes.validate', $note) }}"
                                                        method="POST"
                                                        onsubmit="return confirm('Validate this credit note?');">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success" title="Validate">
                                                            <i class="bi bi-check2-circle"></i>
                                                        </button>
                                                    </form>
                                                    @endcanroute

                                                    @canroute('purchases.purchasescreditnotes.destroy')
                                                    <form action="{{ route('purchases.purchasescreditnotes.destroy', $note) }}"
                                                        method="POST" onsubmit="return confirm('Delete this draft credit note?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-danger" title="Delete">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                    @endcanroute
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="card-footer d-flex justify-content-between align-items-center">
                    <small class="text-muted">
                        Showing {{ $creditNotes->firstItem() }} to {{ $creditNotes->lastItem() }}
                        of {{ $creditNotes->total() }} credit notes
                    </small>
                    {{ $creditNotes->links() }}
                </div>
            </div>
        @endif
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
@endpush

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script>
        $(document).ready(function () {
            $('#creditNotesTable').DataTable({
                paging: false,
                searching: false,
                info: false,
                ordering: true,
                columnDefs: [{ orderable: false, targets: -1 }]
            });
        });
    </script>
@endpush
