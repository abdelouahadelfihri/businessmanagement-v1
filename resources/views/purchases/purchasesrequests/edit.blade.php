@extends('layouts.app')

@section('content')
    <div class="container mt-4">

        <div class="d-flex justify-content-between align-items-center mb-3">
            <h1>Edit a Purchase Request</h1>
            @canroute('purchases.purchasesrequests.index')
            <a href="{{ route('purchases.purchasesrequests.index') }}" class="btn btn-secondary">
                Back
            </a>
            @endcanroute
        </div>

        <div class="card shadow-sm">
            <div class="card-body">
                {{-- 🔹 Display Purchase Request ID --}}
                <div class="alert alert-info">
                    <strong>PR ID:</strong> {{ $purchaseRequest->id }} <br>
                    <strong>PR Number:</strong> {{ $purchaseRequest->pr_number }}
                </div>

                @if($errors->any())
                    <div class="alert alert-danger">
                        <ul class="mb-0">
                            @foreach(array_unique($errors->all()) as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form action="{{ route('purchases.purchasesrequests.update', $purchaseRequest) }}" method="POST"
                    enctype="multipart/form-data" id="prForm">
                    @csrf
                    @method('PUT')

                    {{-- Supplier --}}
                    <div class="mb-3">
                        <label class="form-label">Supplier</label>
                        <div class="input-group">
                            <select name="supplier_id" id="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                                <option value="">Select a supplier</option>
                                @foreach($suppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected(old('supplier_id', $purchaseRequest->supplier_id) == $supplier->id)>{{ $supplier->name }} ({{ $supplier->code }})</option>
                                @endforeach
                            </select>
                            @include('partials.quick-add', ['route' => 'masterdata.suppliers.create', 'title' => 'New supplier'])
                        </div>
                        @error('supplier_id')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Requested By (read-only, informational) --}}
                    <div class="mb-3">
                        <label class="form-label">Requested By</label>
                        <input type="text" class="form-control" value="{{ optional($purchaseRequest->requestedBy)->name }}"
                            readonly>
                    </div>

                    {{-- Description --}}
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control"
                            rows="3">{{ old('description', $purchaseRequest->description) }}</textarea>
                    </div>

                    <div class="row">
                        {{-- Date --}}
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Date</label>
                            <input type="date" name="date" class="form-control"
                                value="{{ old('date', optional($purchaseRequest->date)->format('Y-m-d')) }}" required>
                        </div>

                        {{-- Expected Date --}}
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Expected Date</label>
                            <input type="date" name="expected_date" class="form-control"
                                value="{{ old('expected_date', optional($purchaseRequest->expected_date)->format('Y-m-d')) }}">
                        </div>
                    </div>

                    <div class="row">
                        {{-- Priority --}}
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Priority</label>
                            <select name="priority" class="form-control" required>
                                <option value="low" @selected(old('priority', $purchaseRequest->priority) == 'low')>Low
                                </option>
                                <option value="medium" @selected(old('priority', $purchaseRequest->priority) == 'medium')>
                                    Medium</option>
                                <option value="high" @selected(old('priority', $purchaseRequest->priority) == 'high')>High
                                </option>
                                <option value="urgent" @selected(old('priority', $purchaseRequest->priority) == 'urgent')>
                                    Urgent</option>
                            </select>
                        </div>

                        {{-- Status --}}
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-control" required>
                                <option value="draft" @selected(old('status', $purchaseRequest->status) == 'draft')>Draft
                                </option>
                                <option value="pending" @selected(old('status', $purchaseRequest->status) == 'pending')>
                                    Pending</option>
                                <option value="approved" @selected(old('status', $purchaseRequest->status) == 'approved')>
                                    Approved</option>
                                <option value="rejected" @selected(old('status', $purchaseRequest->status) == 'rejected')>
                                    Rejected</option>
                                <option value="ordered" @selected(old('status', $purchaseRequest->status) == 'ordered')>
                                    Ordered</option>
                                <option value="completed" @selected(old('status', $purchaseRequest->status) == 'completed')>
                                    Completed</option>
                            </select>
                        </div>
                    </div>

                    {{-- Currency (total_amount removed — now computed from lines) --}}
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Currency</label>
                            <input type="text" name="currency" class="form-control" maxlength="3"
                                value="{{ old('currency', $purchaseRequest->currency) }}">
                        </div>
                    </div>

                    <hr class="my-4">

                    {{-- Line Items --}}
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label mb-0 fw-bold">Line Items</label>
                            <button type="button" class="btn btn-sm btn-outline-primary" id="addLineBtn">
                                <i class="bi bi-plus-lg"></i> Add Line
                            </button>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered align-middle" id="linesTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="min-width:240px;">Product</th>
                                        <th style="min-width:180px;">Description</th>
                                        <th style="min-width:100px;">Unit</th>
                                        <th style="min-width:110px;">Quantity</th>
                                        <th style="min-width:130px;">Unit Price</th>
                                        <th style="min-width:130px;">Total</th>
                                        <th style="width:50px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="linesBody">
                                    {{-- rows injected by JS from existing lines + on Add --}}
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colspan="5" class="text-end fw-bold">Grand Total</td>
                                        <td class="fw-bold" id="grandTotalDisplay">0.00</td>
                                        <td></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        @error('lines')
                            <div class="text-danger small mt-1">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Notes --}}
                    <div class="mb-3">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control"
                            rows="2">{{ old('notes', $purchaseRequest->notes) }}</textarea>
                    </div>

                    {{-- Attachment --}}
                    <div class="mb-3">
                        <label class="form-label">Attachment</label>
                        @if($purchaseRequest->attachment)
                            <div class="mb-2">
                                <a href="{{ Storage::url($purchaseRequest->attachment) }}" target="_blank">
                                    View current attachment
                                </a>
                            </div>
                        @endif
                        <input type="file" name="attachment" class="form-control">
                        <small class="text-muted">Leave empty to keep the current file.</small>
                    </div>

                    {{-- Rejection Reason (only relevant if status is rejected) --}}
                    <div class="mb-3">
                        <label class="form-label">Rejection Reason</label>
                        <textarea name="rejection_reason" class="form-control"
                            rows="2">{{ old('rejection_reason', $purchaseRequest->rejection_reason) }}</textarea>
                    </div>

                    {{-- Approval Info (read-only, informational) --}}
                    @if($purchaseRequest->approved_by)
                        <div class="alert alert-secondary">
                            <strong>Approved/Reviewed by:</strong> {{ optional($purchaseRequest->approvedBy)->name }} <br>
                            <strong>On:</strong> {{ optional($purchaseRequest->approved_at)->format('Y-m-d H:i') }}
                        </div>
                    @endif

                    <!-- Actions -->
                    <div class="d-flex justify-content-end">
                        <a href="{{ route('purchases.purchasesrequests.index') }}" class="btn btn-outline-secondary me-2">
                            Cancel
                        </a>
                        <button type="submit" class="btn btn-primary">
                            Update
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@include('purchases.purchasesrequests._lines_script', ['lines' => array_values((array) old('lines', $existingLines->all()))])
