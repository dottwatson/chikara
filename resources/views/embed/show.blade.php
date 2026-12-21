<dl class="row{{ ! empty($screen) ? ' col-lg-8' : '' }}">
    @foreach ($fields as $field)
        <dt class="col-sm-4">{{ $field->label }}</dt>
        <dd class="col-sm-8">{{ $field->display($model->{$field->name}) }}</dd>
    @endforeach
</dl>
@foreach ($boards ?? [] as $board)
    @include('chikara::attachments.board', ['board' => $board])
@endforeach
