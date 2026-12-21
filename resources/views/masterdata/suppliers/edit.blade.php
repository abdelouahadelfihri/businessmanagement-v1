@extends('layouts.app')

@section('title', 'Edit ' . $supplier->name)

@section('content')
    <div class="container mt-4">
        <h1 class="mb-4">Edit Supplier {{ $supplier->code }}</h1>

        @include('masterdata.suppliers._orders', ['allUrl' => route('masterdata.suppliers.show', $supplier) . '#orders'])

        <form method="POST" action="{{ route('masterdata.suppliers.update', $supplier) }}">
            @csrf
            @method('PUT')
            @include('masterdata.suppliers._form')
        </form>
    </div>
@endsection
