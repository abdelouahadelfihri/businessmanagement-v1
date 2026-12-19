@extends('layouts.app')

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">Edit Supplier Credit Note {{ $note->credit_note_number }}</h1>

        <form method="POST" action="{{ route('purchases.purchasescreditnotes.update', $note) }}">
            @csrf
            @method('PUT')
            @include('purchases.purchasescreditnotes._form')
        </form>
    </div>
@endsection

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
@endpush
