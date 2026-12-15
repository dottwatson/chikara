@php
    $frame = $layout === 'gallery' ? 'chikara-attachment-card card' : 'chikara-attachment-row';
    $type = $type ?? '';
    $fileSize = $fileSize ?? '';
@endphp
<article
    class="{{ $frame }}"
    data-chikara-item="{{ $file['id'] }}"
    data-name="{{ $file['name'] }}"
    data-type="{{ $type }}"
    data-file-size="{{ $fileSize }}"
    @if (is_string($icon ?? null) && $icon !== '') data-icon="{{ $icon }}" @endif
    @if (is_string($metaUrl ?? null) && $metaUrl !== '') data-meta-url="{{ $metaUrl }}" @endif
    @if (is_string($deleteUrl ?? null) && $deleteUrl !== '') data-delete-url="{{ $deleteUrl }}" @endif
    @if (is_string($downloadUrl ?? null) && $downloadUrl !== '') data-download-url="{{ $downloadUrl }}" @endif
>
    @if ($layout === 'gallery')
        <div class="chikara-attachment-bar">
            @if ($sortable)
                <button type="button" class="btn btn-sm btn-link chikara-attachment-handle" draggable="true" data-chikara-handle>
                    <i class="ti ti-grip-vertical"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.reorder') }}</span>
                </button>
            @endif
            @if ($deletable)
                <button type="button" class="btn btn-sm btn-link text-danger" data-chikara-remove>
                    <i class="ti ti-trash"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.remove') }}</span>
                </button>
            @endif
        </div>
        <div class="chikara-attachment-media">
            @if (is_string($preview))
                <img src="{{ $preview }}" alt="" class="chikara-attachment-preview">
            @elseif (is_string($icon))
                <i class="ti ti-{{ $icon }} chikara-attachment-icon"></i>
            @endif
        </div>
        <span class="chikara-attachment-name" title="{{ $file['name'] }}">{{ $file['name'] }}</span>
        <div class="chikara-attachment-facts">
            <span class="chikara-attachment-type">{{ $type }}</span>
            <span class="chikara-attachment-size">{{ $fileSize }}</span>
        </div>
    @else
        <div class="chikara-attachment-slot">
            @if ($sortable)
                <button type="button" class="btn btn-sm btn-link chikara-attachment-handle" draggable="true" data-chikara-handle>
                    <i class="ti ti-grip-vertical"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.reorder') }}</span>
                </button>
            @endif
        </div>
        <div class="chikara-attachment-body">
            <div class="chikara-attachment-heading">
                @if (is_string($icon ?? null) && $icon !== '')
                    <i class="ti ti-{{ $icon }} chikara-attachment-icon"></i>
                @elseif (is_string($preview ?? null) && $preview !== '')
                    <img src="{{ $preview }}" alt="" class="chikara-attachment-preview">
                @endif
                <span class="chikara-attachment-name" title="{{ $file['name'] }}">{{ $file['name'] }}</span>
                @if (is_string($downloadUrl ?? null) && $downloadUrl !== '')
                    <a href="{{ $downloadUrl }}" class="chikara-attachment-download" aria-label="{{ __('chikara::chikara.attachment.download') }}">
                        <i class="ti ti-download"></i>
                        <span class="visually-hidden">{{ __('chikara::chikara.attachment.download') }}</span>
                    </a>
                @endif
            </div>
            <div class="chikara-attachment-specs">
                <span class="chikara-attachment-type">{{ $type }}</span>
                <span class="chikara-attachment-size">{{ $fileSize }}</span>
            </div>
            @if ($editable && ($fields ?? []) !== [])
                <div class="chikara-attachment-meta" data-chikara-meta>
                    @foreach ($fields as $field)
                        <label class="form-label mb-0">{{ $field['label'] }}</label>
                        @if ($field['type'] === 'boolean')
                            <input type="checkbox" class="form-check-input" data-chikara-meta-field="{{ $field['name'] }}" value="1" @checked($field['value'])>
                        @elseif ($field['type'] === 'select')
                            <select class="form-select form-select-sm" data-chikara-meta-field="{{ $field['name'] }}">
                                @if (! $field['required'])
                                    <option value="">{{ __('chikara::chikara.choose') }}</option>
                                @endif
                                @foreach ($field['choices'] as $key => $label)
                                    <option value="{{ $key }}" @selected((string) $field['value'] === (string) $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" class="form-control form-control-sm" data-chikara-meta-field="{{ $field['name'] }}" value="{{ $field['value'] }}">
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
        <div class="chikara-attachment-slot">
            @if ($deletable)
                <button type="button" class="btn btn-sm btn-link text-danger" data-chikara-remove>
                    <i class="ti ti-trash"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.remove') }}</span>
                </button>
            @endif
        </div>
    @endif
    @if ($layout === 'gallery' && $editable && ($fields ?? []) !== [])
        <div class="chikara-attachment-meta" data-chikara-meta>
            @foreach ($fields as $field)
                <label class="form-label mb-0">{{ $field['label'] }}</label>
                @if ($field['type'] === 'boolean')
                    <input type="checkbox" class="form-check-input" data-chikara-meta-field="{{ $field['name'] }}" value="1" @checked($field['value'])>
                @elseif ($field['type'] === 'select')
                    <select class="form-select form-select-sm" data-chikara-meta-field="{{ $field['name'] }}">
                        @if (! $field['required'])
                            <option value="">{{ __('chikara::chikara.choose') }}</option>
                        @endif
                        @foreach ($field['choices'] as $key => $label)
                            <option value="{{ $key }}" @selected((string) $field['value'] === (string) $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                @else
                    <input type="text" class="form-control form-control-sm" data-chikara-meta-field="{{ $field['name'] }}" value="{{ $field['value'] }}">
                @endif
            @endforeach
        </div>
    @endif
</article>
