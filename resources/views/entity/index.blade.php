@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <x-chikara::page-heading :title="$title">
        @if (($headerActions ?? '') !== '' || $createUrl)
            <x-slot:actions>
                @if (($headerActions ?? '') !== '')
                    {!! $headerActions !!}
                @endif
                @if ($createUrl)
                    <a class="btn btn-primary" href="{{ $createUrl }}">{{ __('chikara::chikara.create') }}</a>
                @endif
            </x-slot:actions>
        @endif
    </x-chikara::page-heading>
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
                :paging="$paging ?? 'bottom'"
                :scroll="$scroll ?? ($settings['scroll'] ?? false)"
                :responsive="$responsive ?? false"
                :compact="$compact ?? ($settings['compact'] ?? false)"
            />
        </div>
    </div>
@endsection
