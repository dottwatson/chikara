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
                :adapter="$adapter"
                :columns="$columns"
                :filters="$filters ?? []"
                :url="$dataUrl ?? null"
                :rows="$rows ?? []"
                :show-url="$showUrl ?? null"
                :edit-url="$editUrl ?? null"
                :destroy-url="$destroyUrl ?? null"
                :inline-url="$inlineUrl ?? null"
                :editors="$editors ?? []"
                :editor-assets="$editorAssets ?? ''"
                :export="$export ?? false"
                :colvis="$colvis ?? true"
                :scroll="$scroll ?? false"
                :responsive="$responsive ?? false"
                :compact="$compact ?? false"
            />
        </div>
    </div>
@endsection
