@php
    $chikaraAssistantUser = auth(\Chikara\Chikara::guardName())->user();
    $chikaraAssistantName = trim((string) data_get($chikaraAssistantUser, 'name', ''));
@endphp
<div
    class="offcanvas offcanvas-end chikara-ai-panel"
    tabindex="-1"
    id="chikara-ai"
    aria-labelledby="chikara-ai-title"
    data-chikara-ai
    data-conversations-url="{{ route('chikara.ai.conversations.index') }}"
    data-messages-url="{{ route('chikara.ai.messages.store') }}"
    data-user-name="{{ $chikaraAssistantName }}"
    data-assistant-name="{{ __('chikara::chikara.assistant.name') }}"
    data-empty="{{ __('chikara::chikara.assistant.empty') }}"
    data-error="{{ __('chikara::chikara.assistant.error') }}"
    data-delete-confirm="{{ __('chikara::chikara.assistant.delete_confirm') }}"
    data-delete-label="{{ __('chikara::chikara.assistant.delete') }}"
    data-attach-label="{{ __('chikara::chikara.assistant.attach') }}"
    data-remove-label="{{ __('chikara::chikara.assistant.remove') }}"
    data-analyze="{{ __('chikara::chikara.assistant.analyze') }}"
    data-attachment-limit="{{ __('chikara::chikara.assistant.attachment_limit') }}"
    data-attachment-type="{{ __('chikara::chikara.assistant.attachment_type') }}"
    data-attachment-large="{{ __('chikara::chikara.assistant.attachment_large') }}"
    data-copy-label="{{ __('chikara::chikara.assistant.copy') }}"
    data-copied-label="{{ __('chikara::chikara.assistant.copied') }}"
    data-download-label="{{ __('chikara::chikara.assistant.download') }}"
    data-ping-label="{{ __('chikara::chikara.assistant.ping') }}"
    data-ping-message="{{ __('chikara::chikara.assistant.ping_message') }}"
>
    <div class="offcanvas-header">
        <h2 class="offcanvas-title h5" id="chikara-ai-title">{{ __('chikara::chikara.assistant.title') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ __('chikara::chikara.close') }}"></button>
    </div>
    <div class="offcanvas-body chikara-ai-layout">
        <div class="chikara-ai-list">
            <button type="button" class="btn btn-sm btn-outline-secondary w-100 mb-2" data-chikara-ai-new>{{ __('chikara::chikara.assistant.new') }}</button>
            <p class="text-secondary small mb-0" data-chikara-ai-empty hidden>{{ __('chikara::chikara.assistant.empty') }}</p>
            <ul class="list-unstyled mb-0" data-chikara-ai-conversations></ul>
        </div>
        <div class="chikara-ai-thread">
            <div class="chikara-ai-thread-bar">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-chikara-ai-download disabled>
                    <i class="ti ti-download" aria-hidden="true"></i>
                    {{ __('chikara::chikara.assistant.download') }}
                </button>
            </div>
            <div class="chikara-ai-messages" data-chikara-ai-messages></div>
            <form class="chikara-ai-form" data-chikara-ai-form>
                <div class="chikara-ai-attachments" data-chikara-ai-attachments hidden></div>
                <label class="visually-hidden" for="chikara-ai-message">{{ __('chikara::chikara.assistant.message') }}</label>
                <textarea id="chikara-ai-message" class="form-control" name="message" rows="3" maxlength="8000" placeholder="{{ __('chikara::chikara.assistant.placeholder') }}" title="{{ __('chikara::chikara.assistant.newline') }}"></textarea>
                <div class="chikara-ai-tools">
                    <button type="button" class="btn btn-outline-secondary" data-chikara-ai-attach aria-label="{{ __('chikara::chikara.assistant.attach') }}">
                        <i class="ti ti-paperclip" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="btn btn-outline-secondary" data-chikara-ai-ping aria-label="{{ __('chikara::chikara.assistant.ping') }}">
                        <i class="ti ti-activity" aria-hidden="true"></i>
                        {{ __('chikara::chikara.assistant.ping') }}
                    </button>
                    <input type="file" class="visually-hidden" data-chikara-ai-files accept="image/jpeg,image/png,image/gif,image/webp,.csv,.xlsx" multiple>
                    <button class="btn btn-primary ms-auto" type="submit">{{ __('chikara::chikara.assistant.send') }}</button>
                </div>
            </form>
            <p class="text-danger small mb-0" data-chikara-ai-error hidden></p>
        </div>
    </div>
</div>
