{{--
    Like partials.quick-add, for a <select> that lists several kinds of records in one optgroup each.
    Expects $items: [['route' =>, 'title' =>, 'group' => optgroup label, 'prefix' => put before the id], ...]
--}}
@php($items = array_filter($items, fn($item) => auth()->user()?->canAccessRoute($item['route'])))
@if($items)
    <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
        title="Create new" aria-label="Create new"><i class="bi bi-plus-lg"></i></button>
    <ul class="dropdown-menu dropdown-menu-end">
        @foreach($items as $item)
            <li>
                <button type="button" class="dropdown-item" data-quick-add="{{ route($item['route'], ['quick' => 1]) }}"
                    data-quick-title="{{ $item['title'] }}" data-quick-group="{{ $item['group'] }}"
                    data-quick-prefix="{{ $item['prefix'] }}">{{ $item['title'] }}</button>
            </li>
        @endforeach
    </ul>
@endif
