{{--
    "+" button placed after a <select> inside an .input-group. Opens the create page of the related
    record in a popup; once saved, the new record is added to the select and chosen (see quick-add-modal).
    Expects $route (name of the create route) and $title. Hidden from users who may not create the record.
--}}
@canroute($route)
<button type="button" class="btn btn-outline-primary" data-quick-add="{{ route($route, ['quick' => 1]) }}"
    data-quick-title="{{ $title }}" title="{{ $title }}" aria-label="{{ $title }}"><i class="bi bi-plus-lg"></i></button>
@endcanroute
