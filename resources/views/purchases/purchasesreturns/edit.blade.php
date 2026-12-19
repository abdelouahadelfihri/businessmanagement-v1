@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">Edit Purchase Return {{ $purchaseReturn->return_number }}</h1>

        <form method="POST" action="{{ route('purchases.purchasesreturns.update', $purchaseReturn) }}">
            @csrf
            @method('PUT')
            @include('purchases.purchasesreturns._form')
        </form>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
