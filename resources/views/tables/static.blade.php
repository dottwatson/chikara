@php
    $showActions = $actions ?? true;
    $actionsAtStart = $actionsAtStart ?? false;
    $actionsAlign = $actionsAtStart ? 'text-start' : 'text-end';
@endphp
@if ($showActions)
    @once
        {!! \Chikara\Support\Assets::render([\Chikara\Support\Assets::TABLE_SCRIPT]) !!}
    @endonce
@endif
<div class="table-responsive">
    <table class="table table-striped mb-0" @if ($showActions) data-chikara-confirm="{{ __('chikara::chikara.delete_confirm') }}" @endif>
        <thead>
            <tr>
                @if ($showActions && $actionsAtStart)
                    <th class="{{ $actionsAlign }}">{{ __('chikara::chikara.actions') }}</th>
                @endif
                @foreach ($columns as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
                @if ($showActions && ! $actionsAtStart)
                    <th class="{{ $actionsAlign }}">{{ __('chikara::chikara.actions') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @if ($showActions && $actionsAtStart)
                        <td class="{{ $actionsAlign }} text-nowrap chikara-actions">
                            {!! $row['actions'] !!}
                        </td>
                    @endif
                    @foreach ($row['cells'] as $cell)
                        <td>
                            @if ($cell['raw'])
                                {!! $cell['value'] !!}
                            @else
                                {{ $cell['value'] }}
                            @endif
                        </td>
                    @endforeach
                    @if ($showActions && ! $actionsAtStart)
                        <td class="{{ $actionsAlign }} text-nowrap chikara-actions">
                            {!! $row['actions'] !!}
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
