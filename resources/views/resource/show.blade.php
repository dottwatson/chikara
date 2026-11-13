@extends('chikara::layouts.panel')

@section('title', $title)

@section('content')
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h3 mb-0">{{ $title }}</h1>
        @if ($editUrl)
            <a class="btn btn-primary" href="{{ $editUrl }}">{{ __('chikara::chikara.edit') }}</a>
        @endif
    </div>
    <dl class="row col-lg-8">
        @foreach ($fields as $field)
            <dt class="col-sm-4">{{ $field->label }}</dt>
            <dd class="col-sm-8">
                @if ($field->type === 'repeatable')
                    @php
                        $rows = $model->{$field->name};
                        $rows = is_array($rows) ? $rows : [];
                    @endphp
                    @foreach ($rows as $row)
                        @if (is_array($row))
                            <div class="mb-2">
                                @foreach ($field->visibleChildren() as $child)
                                    <div><span class="text-muted">{{ $child->label }}:</span> {{ $child->display($row[$child->name] ?? null) }}</div>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                @else
                    {{ $field->display($model->{$field->name}) }}
                @endif
            </dd>
        @endforeach
    </dl>
    <a href="{{ $backUrl }}">{{ __('chikara::chikara.back') }}</a>
@endsection
