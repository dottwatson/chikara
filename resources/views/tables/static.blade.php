@php
    $showActions = $actions ?? true;
@endphp
<div class="table-responsive">
    <table class="table table-striped mb-0">
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th>{{ $column['label'] }}</th>
                @endforeach
                @if ($showActions)
                    <th class="text-end">{{ __('chikara::chikara.actions') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row['cells'] as $cell)
                        <td>
                            @if ($cell['raw'])
                                {!! $cell['value'] !!}
                            @else
                                {{ $cell['value'] }}
                            @endif
                        </td>
                    @endforeach
                    @if ($showActions)
                        <td class="text-end text-nowrap">
                            @if ($row['showUrl'])
                                <a href="{{ $row['showUrl'] }}">{{ __('chikara::chikara.show') }}</a>
                            @endif
                            @if ($row['editUrl'])
                                <a href="{{ $row['editUrl'] }}">{{ __('chikara::chikara.edit') }}</a>
                            @endif
                            @if ($row['destroyUrl'])
                                <form class="d-inline" method="POST" action="{{ $row['destroyUrl'] }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="return" value="{{ url()->current() }}">
                                    <button class="btn btn-link p-0 align-baseline" type="submit">{{ __('chikara::chikara.delete') }}</button>
                                </form>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
