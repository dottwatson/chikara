@if ($dropdown)
    @if ($item->label !== '')
        <h6 class="dropdown-header">{{ $item->label }}</h6>
    @else
        <hr class="dropdown-divider">
    @endif
@elseif ($item->label !== '')
    <div class="chikara-menu-heading">{{ $item->label }}</div>
@else
    <hr class="chikara-menu-rule" aria-hidden="true">
@endif
