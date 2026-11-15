@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">{{ $title }}</h1>
        @if ($createUrl)
            <a class="btn btn-primary" href="{{ $createUrl }}">{{ __('chikara::chikara.create') }}</a>
        @endif
    </div>
    <div class="card shadow-sm">
        <div class="card-body">
            <table
                class="table table-striped w-100"
                data-chikara-table
                data-chikara-url="{{ $dataUrl }}"
                data-chikara-columns='@json($columns)'
                data-chikara-filters='@json($filters)'
                @if ($showUrl) data-chikara-show="{{ $showUrl }}" @endif
                @if ($editUrl) data-chikara-edit="{{ $editUrl }}" @endif
                @if ($destroyUrl) data-chikara-destroy="{{ $destroyUrl }}" @endif
                data-chikara-show-label="{{ __('chikara::chikara.show') }}"
                data-chikara-edit-label="{{ __('chikara::chikara.edit') }}"
                data-chikara-delete-label="{{ __('chikara::chikara.delete') }}"
                data-chikara-confirm="{{ __('chikara::chikara.delete_confirm') }}"
                data-chikara-actions-label="{{ __('chikara::chikara.actions') }}"
                data-chikara-reset-label="{{ __('chikara::chikara.reset_filters') }}"
                @if ($inlineUrl)
                    data-chikara-inline="{{ $inlineUrl }}"
                    data-chikara-editors='@json($editors)'
                    data-chikara-edit-value="{{ __('chikara::chikara.edit_value') }}"
                    data-chikara-done-editing="{{ __('chikara::chikara.done_editing') }}"
                    data-chikara-inline-failed="{{ __('chikara::chikara.inline_failed') }}"
                    data-chikara-save="{{ __('chikara::chikara.save') }}"
                    data-chikara-close="{{ __('chikara::chikara.close') }}"
                @endif
            ></table>
        </div>
    </div>
@endsection

@push('scripts')
    {!! $editorAssets ?? '' !!}
@endpush
