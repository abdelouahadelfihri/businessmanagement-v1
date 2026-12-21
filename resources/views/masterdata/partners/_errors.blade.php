@if($errors->any())
    <div class="alert alert-danger">
        <strong>Nothing was saved yet. Please fix the following:</strong>
        <ul class="mb-0">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif
