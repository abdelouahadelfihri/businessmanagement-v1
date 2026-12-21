@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    @php $canEdit = auth()->user()->canAccessRoute('admin.settings.update'); @endphp

    <div class="container mt-4">
        <h1 class="mb-3">Settings</h1>

        @include('admin._nav')

        @if($errors->any())
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul class="mb-0">
                    @foreach(array_unique($errors->all()) as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        @endif

        <div class="row g-3">
            <div class="col-lg-3">
                <div class="list-group shadow-sm">
                    @foreach($sections as $key => $item)
                        <a href="{{ route('admin.settings.index', $key) }}" @if($key === $section) aria-current="page" @endif
                            class="list-group-item list-group-item-action {{ $key === $section ? 'active' : '' }}">
                            <i class="bi {{ $item['icon'] }} me-1"></i> {{ $item['label'] }}
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="col-lg-9">
                <form method="POST" action="{{ route('admin.settings.update', $section) }}" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <fieldset @disabled(! $canEdit)>
                        @include("admin.settings._$section")
                    </fieldset>
                    @if($canEdit)
                        <button type="submit" class="btn btn-primary mb-4"><i class="bi bi-check-lg"></i> Save</button>
                    @endif
                </form>
            </div>
        </div>
    </div>
@endsection
