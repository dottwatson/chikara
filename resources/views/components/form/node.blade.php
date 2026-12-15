@if ($node->kind === 'field')
    @include($form->fieldView($node->attribute), [
        'attribute' => $node->attribute,
        'value' => old($node->attribute->name, $node->attribute->field()->value($form->model?->{$node->attribute->name}, $form->model !== null)),
    ])
@elseif ($node->kind === 'row')
    <div class="row">
        @foreach ($node->children as $column)
            <div class="col-12 col-lg">
                @include('chikara::components.form.node', ['node' => $column, 'form' => $form, 'chikaraTabs' => $chikaraTabs])
            </div>
        @endforeach
    </div>
@elseif ($node->kind === 'section')
    <h2 class="h5">{{ $node->title }}</h2>
    <hr>
    @foreach ($node->children as $child)
        @include('chikara::components.form.node', ['node' => $child, 'form' => $form, 'chikaraTabs' => $chikaraTabs])
    @endforeach
@elseif ($node->kind === 'tabs')
    @php
        $panes = [];

        foreach ($node->children as $tab) {
            $chikaraTabs->n++;
            $panes[] = ['id' => $chikaraTabs->prefix.'-'.$chikaraTabs->n, 'tab' => $tab];
        }
    @endphp
    @if ($panes !== [])
        <ul class="nav nav-tabs" role="tablist">
            @foreach ($panes as $index => $pane)
                <li class="nav-item" role="presentation">
                    <button class="nav-link{{ $index === 0 ? ' active' : '' }}" id="{{ $pane['id'] }}-button" data-bs-toggle="tab" data-bs-target="#{{ $pane['id'] }}" type="button" role="tab" aria-controls="{{ $pane['id'] }}" aria-selected="{{ $index === 0 ? 'true' : 'false' }}" @if ($index !== 0) tabindex="-1" @endif>{{ $pane['tab']->title }}</button>
                </li>
            @endforeach
        </ul>
        <div class="tab-content mt-3">
            @foreach ($panes as $index => $pane)
                <div class="tab-pane fade{{ $index === 0 ? ' show active' : '' }}" id="{{ $pane['id'] }}" role="tabpanel" aria-labelledby="{{ $pane['id'] }}-button" tabindex="0">
                    @foreach ($pane['tab']->children as $child)
                        @include('chikara::components.form.node', ['node' => $child, 'form' => $form, 'chikaraTabs' => $chikaraTabs])
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
@elseif ($node->kind === 'html')
    {!! $node->markup($form->model) !!}
@elseif ($node->kind === 'alert')
    <div class="alert alert-{{ $node->alertType }} mb-3" role="alert">{!! $node->markup($form->model) !!}</div>
@elseif ($node->kind === 'attachment')
    @include('chikara::attachments.board', [
        'board' => \Chikara\Attachments\AttachmentBoard::forForm($form, (string) $node->attachment),
    ])
@else
    @foreach ($node->children as $child)
        @include('chikara::components.form.node', ['node' => $child, 'form' => $form, 'chikaraTabs' => $chikaraTabs])
    @endforeach
@endif
