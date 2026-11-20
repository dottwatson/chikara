@props([
    'columns',
    'filters' => [],
    'url' => null,
    'showUrl' => null,
    'editUrl' => null,
    'destroyUrl' => null,
    'inlineUrl' => null,
    'editors' => [],
    'editorAssets' => '',
    'export' => false,
    'colvis' => true,
])

@once
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['vendor/dottwatson/chikara/resources/css/datatables.css', 'vendor/dottwatson/chikara/resources/js/datatables.js'])
    @endif
@endonce

<table
    class="table table-striped w-100"
    data-chikara-table
    data-chikara-url="{{ $url }}"
    @if ($export) data-chikara-export="1" @endif
    @unless ($colvis) data-chikara-colvis="0" @endunless
    data-chikara-columns='@json($columns)'
    data-chikara-filters='@json($filters)'
    @if ($showUrl !== null) data-chikara-show="{{ $showUrl }}" @endif
    @if ($editUrl !== null) data-chikara-edit="{{ $editUrl }}" @endif
    @if ($destroyUrl !== null) data-chikara-destroy="{{ $destroyUrl }}" @endif
    data-chikara-show-label="{{ __('chikara::chikara.show') }}"
    data-chikara-edit-label="{{ __('chikara::chikara.edit') }}"
    data-chikara-delete-label="{{ __('chikara::chikara.delete') }}"
    data-chikara-confirm="{{ __('chikara::chikara.delete_confirm') }}"
    data-chikara-actions-label="{{ __('chikara::chikara.actions') }}"
    data-chikara-reset-label="{{ __('chikara::chikara.reset_filters') }}"
    @if ($inlineUrl !== null)
        data-chikara-inline="{{ $inlineUrl }}"
        data-chikara-editors='@json($editors)'
        data-chikara-edit-value="{{ __('chikara::chikara.edit_value') }}"
        data-chikara-done-editing="{{ __('chikara::chikara.done_editing') }}"
        data-chikara-inline-failed="{{ __('chikara::chikara.inline_failed') }}"
        data-chikara-save="{{ __('chikara::chikara.save') }}"
        data-chikara-close="{{ __('chikara::chikara.close') }}"
    @endif
></table>

@if ($editorAssets !== '')
    @push('scripts')
        {!! $editorAssets !!}
    @endpush
@endif
