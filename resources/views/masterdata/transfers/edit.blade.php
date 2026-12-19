@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">Edit Transfer {{ $transfer->transfer_number }}</h1>

        <form method="POST" action="{{ route('masterdata.transfers.update', $transfer) }}">
            @csrf
            @method('PUT')
            @include('masterdata.transfers._form')
        </form>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
