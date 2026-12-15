<div
    class="chikara-attachments chikara-attachments-{{ $board['layout'] }} mb-3"
    data-chikara-attachments
    data-layout="{{ $board['layout'] }}"
    data-columns="{{ $board['columns'] }}"
    data-slot="{{ $board['slot'] }}"
    data-mime="{{ json_encode(array_values($board['mime']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}"
    data-chunk="{{ (int) $board['chunk'] }}"
    data-mime-message="{{ __('chikara::chikara.attachment.mime') }}"
    data-size-message="{{ __('chikara::chikara.attachment.size') }}"
    @if ($board['maxBytes'] !== null) data-max-bytes="{{ (int) $board['maxBytes'] }}" @endif
    style="--chikara-attachment-columns: {{ (int) $board['columns'] }}"
    @if ($board['switchable']) data-switchable="1" @endif
    @if ($board['readonly']) data-readonly="1" @endif
    @if ($board['sortable']) data-sortable="1" @endif
    @if ($board['deletable']) data-deletable="1" @endif
    @if ($board['editable']) data-editable="1" @endif
    @if ($board['reached']) data-reached="1" @endif
    data-max-message="{{ __('chikara::chikara.attachment.max') }}"
    data-reorder-label="{{ __('chikara::chikara.attachment.reorder') }}"
    data-remove-label="{{ __('chikara::chikara.attachment.remove') }}"
    data-download-label="{{ __('chikara::chikara.attachment.download') }}"
    data-delete-confirm="{{ __('chikara::chikara.attachment.delete_confirm') }}"
    data-delete-label="{{ __('chikara::chikara.delete') }}"
    data-cancel-label="{{ __('chikara::chikara.cancel') }}"
    data-close-label="{{ __('chikara::chikara.close') }}"
    @if ($board['max'] !== null) data-max="{{ $board['max'] }}" @endif
    @if (is_string($board['draft'])) data-draft="{{ $board['draft'] }}" @endif
    @if (is_string($board['uploadUrl'])) data-upload-url="{{ $board['uploadUrl'] }}" @endif
    @if (is_string($board['orderUrl'])) data-order-url="{{ $board['orderUrl'] }}" @endif
>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <div class="fw-semibold">{{ $board['slot'] }}</div>
        @if ($board['switchable'])
            <div class="btn-group btn-group-sm" role="group">
                <button type="button" class="btn btn-outline-secondary" data-chikara-layout="gallery">
                    <i class="ti ti-layout-grid"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.gallery') }}</span>
                </button>
                <button type="button" class="btn btn-outline-secondary" data-chikara-layout="grid">
                    <i class="ti ti-layout-list"></i>
                    <span class="visually-hidden">{{ __('chikara::chikara.attachment.grid') }}</span>
                </button>
            </div>
        @endif
    </div>
    @if ($board['uploadable'])
        <label class="chikara-attachments-drop mb-3" data-chikara-drop>
            <input type="file" multiple data-chikara-file @if ($board['reached']) disabled @endif>
            <span>{{ __('chikara::chikara.attachment.drop') }}</span>
        </label>
    @endif
    <div class="chikara-attachments-items" data-chikara-items>
        @foreach ($board['items'] as $item)
            @include($item['view'], [
                'file' => $item['file'],
                'meta' => $item['meta'],
                'layout' => $item['layout'],
                'preview' => $item['preview'],
                'icon' => $item['icon'],
                'type' => $item['type'],
                'fileSize' => $item['fileSize'],
                'sortable' => $item['sortable'],
                'deletable' => $item['deletable'],
                'uploadable' => $item['uploadable'],
                'editable' => $item['editable'],
                'fields' => $item['fields'],
                'metaUrl' => $item['metaUrl'],
                'deleteUrl' => $item['deleteUrl'],
                'downloadUrl' => $item['downloadUrl'] ?? null,
            ])
        @endforeach
    </div>
    <div class="invalid-feedback d-block" data-chikara-attachment-message hidden></div>
    <script type="application/json" data-chikara-attachment-fields>@json($board['fields'])</script>
</div>
