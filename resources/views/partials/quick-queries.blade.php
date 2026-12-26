{{--
    Ready-made lists shown as pills above the table of a list page.
    $route    name of the list route
    $queries  key => ['label' => ..., 'icon' => ..., 'color' => ...] (QUICK_QUERIES of the model)
    $counts   key => number of records
    $current  key of the list being shown, or null
--}}
<div class="d-flex flex-nowrap flex-md-wrap gap-2 mb-3 overflow-auto pb-1">
    <a href="{{ route($route) }}"
        class="btn btn-sm rounded-pill text-nowrap {{ $current ? 'btn-outline-secondary' : 'btn-dark' }}">All</a>
    @foreach($queries as $key => $meta)
        <a href="{{ route($route, ['quick' => $key]) }}"
            class="btn btn-sm rounded-pill text-nowrap {{ $current === $key ? 'btn-dark' : 'btn-outline-secondary' }}">
            <i class="bi {{ $meta['icon'] }}"></i> {{ $meta['label'] }}
            <span class="badge bg-{{ $counts[$key] ? $meta['color'] : 'light text-dark' }} ms-1">{{ $counts[$key] }}</span>
        </a>
    @endforeach
</div>
