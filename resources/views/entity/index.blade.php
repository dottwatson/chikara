@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">{{ $title }}</h1>
        @if (($headerActions ?? '') !== '' || $createUrl)
            <div class="d-flex align-items-center gap-1">
                @if (($headerActions ?? '') !== '')
                    {!! $headerActions !!}
                @endif
                @if ($createUrl)
                    <a class="btn btn-primary" href="{{ $createUrl }}">{{ __('chikara::chikara.create') }}</a>
                @endif
            </div>
        @endif
    </div>
    <div class="card shadow-sm">
        <div class="card-body">
            <x-chikara.table
                :columns="$columns"
                :filters="$filters"
                :url="$dataUrl"
                :show-url="$showUrl"
                :edit-url="$editUrl"
                :destroy-url="$destroyUrl"
                :inline-url="$inlineUrl"
                :editors="$editors"
                :editor-assets="$editorAssets ?? ''"
                :export="$export ?? false"
                :colvis="$colvis ?? true"
            />
        </div>
    </div>
@endsection
