{{-- Expects $missing (list of labels) and $editRoute --}}
@if($missing)
    <div class="alert alert-warning d-print-none">
        <i class="bi bi-info-circle"></i> Missing details: <strong>{{ implode(', ', $missing) }}</strong>.
        @canroute($editRoute)
        <a href="{{ route($editRoute, $model) }}" class="alert-link">Complete them</a>
        @endcanroute
    </div>
@endif
