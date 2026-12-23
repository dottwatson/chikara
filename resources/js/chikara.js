import './jquery.js';
import './attachments.js';
import select2 from 'select2';
import { Collapse, Dropdown, Modal, Offcanvas, Tab } from 'bootstrap';
import flatpickr from 'flatpickr';
import { calendarAltFormat, calendarLocale } from './calendar.js';
import { renderAssistantMarkdown } from './assistant-markdown.js';

select2(window, window.jQuery);

window.jQuery.fn.select2.defaults.set('theme', 'bootstrap-5');

// The locale file reads the global jQuery plugin, so it loads after Select2 is attached.
const select2Locales = {
    ar: () => import('select2/dist/js/i18n/ar'),
    bg: () => import('select2/dist/js/i18n/bg'),
    cs: () => import('select2/dist/js/i18n/cs'),
    da: () => import('select2/dist/js/i18n/da'),
    de: () => import('select2/dist/js/i18n/de'),
    el: () => import('select2/dist/js/i18n/el'),
    es: () => import('select2/dist/js/i18n/es'),
    fi: () => import('select2/dist/js/i18n/fi'),
    fr: () => import('select2/dist/js/i18n/fr'),
    hi: () => import('select2/dist/js/i18n/hi'),
    hr: () => import('select2/dist/js/i18n/hr'),
    hu: () => import('select2/dist/js/i18n/hu'),
    id: () => import('select2/dist/js/i18n/id'),
    it: () => import('select2/dist/js/i18n/it'),
    ja: () => import('select2/dist/js/i18n/ja'),
    ko: () => import('select2/dist/js/i18n/ko'),
    nb: () => import('select2/dist/js/i18n/nb'),
    nl: () => import('select2/dist/js/i18n/nl'),
    pl: () => import('select2/dist/js/i18n/pl'),
    pt: () => import('select2/dist/js/i18n/pt'),
    'pt-BR': () => import('select2/dist/js/i18n/pt-BR'),
    ro: () => import('select2/dist/js/i18n/ro'),
    ru: () => import('select2/dist/js/i18n/ru'),
    sk: () => import('select2/dist/js/i18n/sk'),
    sv: () => import('select2/dist/js/i18n/sv'),
    tr: () => import('select2/dist/js/i18n/tr'),
    uk: () => import('select2/dist/js/i18n/uk'),
    'zh-CN': () => import('select2/dist/js/i18n/zh-CN'),
};

const pageLang = document.documentElement.lang || '';
const select2Candidates = [pageLang, pageLang.replace('_', '-')];
if (pageLang.toLowerCase().startsWith('zh')) {
    select2Candidates.push('zh-CN');
}
if (pageLang.toLowerCase().startsWith('pt-br')) {
    select2Candidates.push('pt-BR');
}
if (pageLang.toLowerCase().startsWith('nb') || pageLang.toLowerCase().startsWith('no')) {
    select2Candidates.push('nb');
}
select2Candidates.push(pageLang.split(/[-_]/)[0]);

for (const code of select2Candidates) {
    if (!code || code === 'en' || !select2Locales[code]) {
        continue;
    }

    await select2Locales[code]();
    window.jQuery.fn.select2.defaults.set('language', code);
    break;
}

const saveAfterValues = ['index', 'stay', 'create'];

function applySaveChoice(group, value) {
    const choice = group.querySelector(`[data-chikara-save-choice="${value}"]`);
    const submit = group.querySelector('[data-chikara-save-submit]');

    if (!choice || !submit) {
        return;
    }

    submit.value = value;
    submit.textContent = choice.textContent.trim();
    group.querySelectorAll('[data-chikara-save-choice]').forEach((item) => {
        const current = item === choice;
        item.classList.toggle('active', current);

        if (current) {
            item.setAttribute('aria-current', 'true');
        } else {
            item.removeAttribute('aria-current');
        }
    });
}

document.querySelectorAll('[data-chikara-save]').forEach((group) => {
    let saved = 'index';

    try {
        const stored = localStorage.getItem('chikara-save-after');

        if (saveAfterValues.includes(stored)) {
            saved = stored;
        }
    } catch {
        saved = 'index';
    }

    applySaveChoice(group, saved);

    const submit = group.querySelector('[data-chikara-save-submit]');
    submit?.addEventListener('click', () => {
        try {
            localStorage.setItem('chikara-save-after', submit.value);
        } catch {
            // The choice still submits when storage is blocked.
        }
    });

    group.querySelectorAll('[data-chikara-save-choice]').forEach((choice) => {
        choice.addEventListener('click', () => {
            const value = choice.dataset.chikaraSaveChoice;

            if (!saveAfterValues.includes(value)) {
                return;
            }

            try {
                localStorage.setItem('chikara-save-after', value);
            } catch {
                // The choice still submits when storage is blocked.
            }

            applySaveChoice(group, value);
            submit?.form?.requestSubmit(submit);
        });
    });
});

const themeModes = ['light', 'dark', 'system'];

function themePreference() {
    let saved = null;

    try {
        saved = localStorage.getItem('chikara-theme');
    } catch {
        saved = null;
    }

    if (themeModes.includes(saved)) {
        return saved;
    }

    const configured = document.documentElement.dataset.defaultTheme || 'light';

    return themeModes.includes(configured) ? configured : 'system';
}

function applyTheme(mode) {
    const resolved = mode === 'light' || mode === 'dark'
        ? mode
        : (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');

    document.documentElement.setAttribute('data-bs-theme', resolved);
    document.querySelectorAll('button[data-chikara-theme]').forEach((button) => {
        button.setAttribute('aria-pressed', button.dataset.chikaraTheme === mode ? 'true' : 'false');
    });
}

applyTheme(themePreference());

document.querySelectorAll('button[data-chikara-theme]').forEach((button) => {
    button.addEventListener('click', () => {
        const mode = button.dataset.chikaraTheme;

        if (!themeModes.includes(mode)) {
            return;
        }

        try {
            localStorage.setItem('chikara-theme', mode);
        } catch {
            // The theme still applies when storage is blocked.
        }

        applyTheme(mode);
    });
});

document.querySelectorAll('select[data-chikara-skin]').forEach((select) => {
    const current = document.documentElement.dataset.chikaraSkin;
    if (current && [...select.options].some((option) => option.value === current)) {
        select.value = current;
    }
    select.addEventListener('change', () => {
        localStorage.setItem('chikara-skin', select.value);
        window.chikaraApplySkin?.(select.value);
    });
});

function chikaraSidebarCollapsed() {
    return document.documentElement.classList.contains('chikara-sidebar-collapsed')
        && window.matchMedia('(min-width: 992px)').matches;
}

function syncSidebarCollapse(button) {
    const collapsed = document.documentElement.classList.contains('chikara-sidebar-collapsed');
    button.setAttribute('aria-pressed', collapsed ? 'true' : 'false');
    button.setAttribute('aria-label', collapsed ? button.dataset.labelCollapsed : button.dataset.labelExpanded);
}

function closeSidebarFlyouts() {
    document.querySelectorAll('.chikara-sidebar-flyout.is-open').forEach((flyout) => {
        flyout.classList.remove('is-open');
        flyout.chikaraItem?.appendChild(flyout);
    });
}

document.querySelectorAll('[data-chikara-sidebar]').forEach((button) => {
    syncSidebarCollapse(button);
    button.addEventListener('click', () => {
        const collapsed = !document.documentElement.classList.contains('chikara-sidebar-collapsed');
        document.documentElement.classList.toggle('chikara-sidebar-collapsed', collapsed);
        localStorage.setItem('chikara-sidebar-collapsed', collapsed ? '1' : '0');
        syncSidebarCollapse(button);
        closeSidebarFlyouts();
    });
});

document.addEventListener('click', (event) => {
    if (!chikaraSidebarCollapsed()) {
        return;
    }

    if (event.target.closest('.chikara-sidebar [data-bs-toggle="collapse"]')) {
        event.preventDefault();
        event.stopPropagation();
    }
}, true);

document.querySelector('.chikara-sidebar-menu')?.addEventListener('scroll', closeSidebarFlyouts);

document.querySelectorAll('.chikara-sidebar-item').forEach((item) => {
    const flyout = item.querySelector('.chikara-sidebar-flyout');

    if (!flyout) {
        return;
    }

    flyout.chikaraItem = item;

    const open = () => {
        if (!chikaraSidebarCollapsed()) {
            return;
        }

        const rect = item.getBoundingClientRect();
        document.body.appendChild(flyout);
        flyout.style.top = `${rect.top}px`;
        flyout.style.left = `${rect.right}px`;
        flyout.classList.add('is-open');
    };

    const close = (event) => {
        const next = event.relatedTarget;

        if (next && (item.contains(next) || flyout.contains(next))) {
            return;
        }

        flyout.classList.remove('is-open');
        item.appendChild(flyout);
    };

    item.addEventListener('mouseenter', open);
    item.addEventListener('focusin', open);
    flyout.addEventListener('mouseleave', close);
    item.addEventListener('mouseleave', close);
    item.addEventListener('focusout', close);
    flyout.addEventListener('focusout', close);
});

function formPickerOptions(datetime) {
    const options = {
        locale: calendarLocale(),
        altInput: true,
        altFormat: calendarAltFormat(datetime),
        dateFormat: datetime ? 'Y-m-d\\TH:i' : 'Y-m-d',
        time_24hr: true,
        allowInput: false,
        disableMobile: true,
        appendTo: document.body,
    };

    if (datetime) {
        options.enableTime = true;
    }

    return options;
}

function attachFormPicker(input) {
    const kind = input.dataset.chikaraPicker;

    if (kind !== 'date' && kind !== 'datetime') {
        return null;
    }

    if (input.disabled) {
        return null;
    }

    if (input._flatpickr) {
        return input._flatpickr;
    }

    const picker = flatpickr(input, formPickerOptions(kind === 'datetime'));
    const visible = picker.altInput;

    if (!visible) {
        return picker;
    }

    if (input.id) {
        visible.id = input.id;
        input.removeAttribute('id');
    }

    if (input.required) {
        visible.required = true;
        input.required = false;
    }

    if (input.classList.contains('is-invalid')) {
        visible.classList.add('is-invalid');
    }

    // A readonly control is skipped by constraint validation, so an empty required field would submit.
    visible.readOnly = false;
    visible.addEventListener('beforeinput', (event) => {
        event.preventDefault();
    });

    const autocomplete = input.getAttribute('autocomplete');

    if (autocomplete !== null) {
        visible.setAttribute('autocomplete', autocomplete);
    }

    return picker;
}

function initFormPickers(root) {
    root.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        attachFormPicker(input);
    });
}

function searchItem(item) {
    if (item.loading || item.id === undefined || item.id === '') {
        return item.text;
    }

    const span = window.jQuery('<span>');

    return item.html ? span.html(item.html) : span.text(item.text);
}

function initSearchSelects(root) {
    root.querySelectorAll('select[data-chikara-search]').forEach((select) => {
        const field = window.jQuery(select);

        if (field.hasClass('select2-hidden-accessible')) {
            return;
        }

        const url = select.dataset.chikaraSearchUrl || '';
        const config = {
            width: '100%',
            allowClear: !select.required,
            placeholder: select.dataset.placeholder || '',
        };

        if (url !== '') {
            config.minimumInputLength = 0;
            config.ajax = {
                url,
                dataType: 'json',
                delay: 250,
                data(params) {
                    return { q: params.term || '' };
                },
                processResults(rows) {
                    return {
                        results: rows.map((row) => ({
                            id: row.id,
                            text: row.text,
                            html: row.html || null,
                        })),
                    };
                },
            };
            config.templateResult = searchItem;
            config.templateSelection = searchItem;
        }

        field.select2(config);
    });
}

initFormPickers(document);
initSearchSelects(document);

document.addEventListener('click', (event) => {
    const add = event.target instanceof Element ? event.target.closest('[data-chikara-add-row]') : null;

    if (add) {
        const root = add.closest('[data-chikara-repeatable]');
        const rows = root?.querySelector('[data-chikara-rows]');
        const template = root?.querySelector('template');

        if (!root || !rows || !template) {
            return;
        }

        const next = Number(root.dataset.chikaraNext || '0');
        const token = root.dataset.chikaraToken || '';

        if (token === '') {
            return;
        }

        rows.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll(token, String(next)));
        root.dataset.chikaraNext = String(next + 1);
        const inserted = rows.lastElementChild;

        if (inserted) {
            initFormPickers(inserted);
            initSearchSelects(inserted);
        }

        return;
    }

    const remove = event.target instanceof Element ? event.target.closest('[data-chikara-remove-row]') : null;
    const row = remove?.closest('[data-chikara-row]');

    row?.querySelectorAll('[data-chikara-picker]').forEach((input) => {
        input._flatpickr?.destroy();
    });
    row?.remove();
});

window.chikaraTab = Tab;

const bootstrapWidgets = {
    collapse: Collapse,
    dropdown: Dropdown,
    modal: Modal,
    offcanvas: Offcanvas,
    tab: Tab,
};

document.querySelectorAll('[data-bs-toggle]').forEach((node) => {
    const widget = bootstrapWidgets[node.getAttribute('data-bs-toggle')];

    if (widget) {
        widget.getInstance(node);
    }
});

document.addEventListener('submit', (event) => {
    const form = event.target instanceof HTMLFormElement ? event.target : null;

    if (!form?.hasAttribute('data-chikara-fragment') || event.defaultPrevented) {
        return;
    }

    event.preventDefault();
    submitChikaraFragment(form);
});

async function submitChikaraFragment(form) {
    const data = new FormData(form);
    data.set('_chikara_fragment', '1');

    if (form.hasAttribute('data-chikara-refresh')) {
        const selector = form.getAttribute('data-chikara-refresh') ?? '';
        data.set('_chikara_refresh', selector);

        if (selector !== '') {
            const node = document.querySelector(selector);
            const listing = node?.matches?.('[data-chikara-listing]')
                ? node
                : node?.querySelector?.('[data-chikara-listing]');

            if (listing?.dataset.chikaraListing) {
                data.set('_chikara_listing', listing.dataset.chikaraListing);
            }
        }
    }

    const response = await fetch(form.action, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: {
            'X-Chikara-Fragment': '1',
            'X-Requested-With': 'XMLHttpRequest',
            Accept: 'text/html',
        },
    });

    if (response.status === 401 || response.status === 419) {
        window.location.reload();

        return;
    }

    if (response.status === 422) {
        const html = await response.text();
        const holder = document.createElement('div');
        holder.innerHTML = html.trim();
        const next = holder.querySelector('form') || holder.firstElementChild;

        if (next) {
            form.replaceWith(next);
            initFormPickers(next);
            initSearchSelects(next);
        }

        return;
    }

    if (!response.ok) {
        return;
    }

    if (response.headers.get('X-Chikara-Valid') === '1') {
        return;
    }

    if (response.headers.get('X-Chikara-Reload') === '1') {
        closeChikaraModal(form);
        window.location.reload();

        return;
    }

    const refresh = response.headers.get('X-Chikara-Refresh');

    if (refresh) {
        const type = response.headers.get('Content-Type') || '';
        const body = await response.text();
        const node = document.querySelector(refresh);

        if (node && type.includes('text/html')) {
            node.innerHTML = body;
            initFormPickers(node);
            initSearchSelects(node);
            window.chikaraInitTables?.(node);
        } else if (node) {
            const page = await fetch(window.location.href, {
                credentials: 'same-origin',
                headers: { Accept: 'text/html' },
            });
            const parsed = new DOMParser().parseFromString(await page.text(), 'text/html');
            const fresh = parsed.querySelector(refresh);

            if (fresh) {
                node.innerHTML = fresh.innerHTML;
                window.chikaraInitTables?.(node);
            }
        }

        closeChikaraModal(form);

        return;
    }

    closeChikaraModal(form);
}

function closeChikaraModal(form) {
    const modal = form.closest('.modal');

    if (!modal) {
        return;
    }

    Modal.getOrCreateInstance(modal).hide();
}

const assistantPanel = document.querySelector('[data-chikara-ai]');

if (assistantPanel instanceof HTMLElement) {
    mountChikaraAssistant(assistantPanel);
}

function mountChikaraAssistant(panel) {
    const list = panel.querySelector('[data-chikara-ai-conversations]');
    const empty = panel.querySelector('[data-chikara-ai-empty]');
    const messages = panel.querySelector('[data-chikara-ai-messages]');
    const downloadButton = panel.querySelector('[data-chikara-ai-download]');
    const form = panel.querySelector('[data-chikara-ai-form]');
    const field = panel.querySelector('#chikara-ai-message');
    const error = panel.querySelector('[data-chikara-ai-error]');
    const attachButton = panel.querySelector('[data-chikara-ai-attach]');
    const fileInput = panel.querySelector('[data-chikara-ai-files]');
    const attachmentList = panel.querySelector('[data-chikara-ai-attachments]');
    const conversationsUrl = panel.dataset.conversationsUrl ?? '';
    const messagesUrl = panel.dataset.messagesUrl ?? '';
    let conversationId = '';
    let sending = false;
    /** @type {{ id: string, file: File, preview: string }[]} */
    let pending = [];

    panel.addEventListener('shown.bs.offcanvas', () => {
        loadConversations();
    });

    panel.querySelector('[data-chikara-ai-new]')?.addEventListener('click', () => {
        conversationId = '';
        messages?.replaceChildren();
        syncDownload();
        clearPending();
        markCurrent();
        field?.focus();
    });

    form?.addEventListener('submit', (event) => {
        event.preventDefault();
        sendMessage();
    });

    field?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || event.shiftKey || event.isComposing) {
            return;
        }

        event.preventDefault();
        sendMessage();
    });

    panel.querySelector('[data-chikara-ai-ping]')?.addEventListener('click', () => {
        sendMessage('ping');
    });

    attachButton?.addEventListener('click', () => {
        fileInput?.click();
    });

    fileInput?.addEventListener('change', () => {
        if (fileInput.files) {
            addFiles(fileInput.files);
        }

        fileInput.value = '';
    });

    field?.addEventListener('paste', (event) => {
        const items = event.clipboardData?.items;

        if (!items) {
            return;
        }

        const images = [];

        for (const item of items) {
            if (item.kind === 'file' && item.type.startsWith('image/')) {
                const file = item.getAsFile();

                if (file) {
                    images.push(file);
                }
            }
        }

        if (images.length === 0) {
            return;
        }

        event.preventDefault();
        addFiles(images);
    });

    function token() {
        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
    }

    function showError(text) {
        if (!(error instanceof HTMLElement)) {
            return;
        }

        error.textContent = text;
        error.hidden = text === '';
    }

    async function loadConversations() {
        const response = await fetch(conversationsUrl, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.status === 401 || response.status === 419) {
            window.location.assign(window.chikara?.loginUrl || '/admin/login');

            return;
        }

        if (!response.ok || !(list instanceof HTMLElement)) {
            return;
        }

        const rows = await response.json();
        list.replaceChildren();

        if (!Array.isArray(rows) || rows.length === 0) {
            if (empty instanceof HTMLElement) {
                empty.hidden = false;
            }

            return;
        }

        if (empty instanceof HTMLElement) {
            empty.hidden = true;
        }

        rows.forEach((row) => {
            if (!row || typeof row.id !== 'string') {
                return;
            }

            const item = document.createElement('li');
            item.className = 'chikara-ai-conversation mb-1';

            const open = document.createElement('button');
            open.type = 'button';
            open.className = 'btn btn-sm btn-link text-start flex-grow-1 chikara-ai-title';
            open.dataset.conversation = row.id;
            open.textContent = typeof row.title === 'string' && row.title !== '' ? row.title : row.id;

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-link text-danger';
            remove.dataset.conversation = row.id;
            remove.setAttribute('aria-label', panel.dataset.deleteLabel || '');
            remove.textContent = '×';

            open.addEventListener('click', () => {
                openConversation(row.id);
            });
            remove.addEventListener('click', () => {
                deleteConversation(row.id);
            });

            item.append(open, remove);
            list.append(item);
        });

        markCurrent();
    }

    function markCurrent() {
        list?.querySelectorAll('[data-conversation]').forEach((button) => {
            const current = button.dataset.conversation === conversationId && button.classList.contains('chikara-ai-title');
            button.classList.toggle('active', current);

            if (current) {
                button.setAttribute('aria-current', 'true');
            } else {
                button.removeAttribute('aria-current');
            }
        });
    }

    async function openConversation(id) {
        const response = await fetch(`${conversationsUrl}/${encodeURIComponent(id)}`, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.status === 401 || response.status === 419) {
            window.location.assign(window.chikara?.loginUrl || '/admin/login');

            return;
        }

        if (!response.ok) {
            showError(panel.dataset.error || '');

            return;
        }

        const body = await response.json();
        conversationId = typeof body.id === 'string' ? body.id : id;
        messages?.replaceChildren();
        syncDownload();
        clearPending();
        showError('');

        if (Array.isArray(body.messages)) {
            body.messages.forEach((message) => {
                appendMessage(
                    message.role === 'user' ? 'user' : 'assistant',
                    typeof message.content === 'string' ? message.content : '',
                    message.role === 'user' ? (message.name || panel.dataset.userName || '') : (panel.dataset.assistantName || ''),
                    message.created_at,
                );
            });
        }

        markCurrent();
    }

    async function deleteConversation(id) {
        const confirmText = panel.dataset.deleteConfirm || '';

        if (confirmText !== '' && !window.confirm(confirmText)) {
            return;
        }

        const response = await fetch(`${conversationsUrl}/${encodeURIComponent(id)}`, {
            method: 'DELETE',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': token(),
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (response.status === 401 || response.status === 419) {
            window.location.assign(window.chikara?.loginUrl || '/admin/login');

            return;
        }

        if (!response.ok) {
            showError(panel.dataset.error || '');

            return;
        }

        if (conversationId === id) {
            conversationId = '';
            messages?.replaceChildren();
            syncDownload();
        }

        await loadConversations();
    }

    const messageSources = new WeakMap();

    function showMarkdown(node, markdown) {
        messageSources.set(node, markdown);
        renderAssistantMarkdown(node, markdown);
    }

    function formatTime(value) {
        if (value === null || value === undefined || value === '') {
            return '';
        }

        const date = value instanceof Date ? value : new Date(value);

        if (Number.isNaN(date.getTime())) {
            return '';
        }

        return new Intl.DateTimeFormat(undefined, {
            dateStyle: 'short',
            timeStyle: 'short',
        }).format(date);
    }

    function appendMessage(role, content, name, at = new Date()) {
        if (!(messages instanceof HTMLElement)) {
            return null;
        }

        const bubble = document.createElement('div');
        bubble.className = role === 'user' ? 'chikara-ai-bubble chikara-ai-bubble-user' : 'chikara-ai-bubble';

        if (name !== '') {
            const who = document.createElement('div');
            who.className = 'small fw-semibold';
            who.textContent = name;
            bubble.append(who);
        }

        const when = formatTime(at);

        if (when !== '') {
            const time = document.createElement('time');
            time.className = 'chikara-ai-time';
            time.dateTime = new Date(at).toISOString();
            time.textContent = when;
            bubble.append(time);
        }

        const body = document.createElement('div');
        body.className = 'chikara-ai-body';
        showMarkdown(body, content);
        bubble.append(body);

        const copy = document.createElement('button');
        copy.type = 'button';
        copy.className = 'btn btn-sm btn-link chikara-ai-copy p-0';
        copy.setAttribute('aria-label', panel.dataset.copyLabel || '');
        const copyIcon = document.createElement('i');
        copyIcon.className = 'ti ti-copy';
        copyIcon.setAttribute('aria-hidden', 'true');
        copy.append(copyIcon);
        copy.addEventListener('click', () => {
            copyText(messageSources.get(body) || '');
            copy.setAttribute('aria-label', panel.dataset.copiedLabel || '');
            window.setTimeout(() => {
                copy.setAttribute('aria-label', panel.dataset.copyLabel || '');
            }, 1500);
        });
        bubble.append(copy);

        messages.append(bubble);
        messages.scrollTop = messages.scrollHeight;
        syncDownload();

        return body;
    }

    function threadEntries() {
        if (!(messages instanceof HTMLElement)) {
            return [];
        }

        return [...messages.querySelectorAll('.chikara-ai-bubble')].map((bubble) => {
            const body = bubble.querySelector('.chikara-ai-body');
            const who = bubble.querySelector('.small');

            return {
                name: who?.textContent?.trim() || '',
                time: bubble.querySelector('time')?.textContent?.trim() || '',
                text: body instanceof HTMLElement ? (messageSources.get(body) || '') : '',
            };
        }).filter((entry) => entry.text !== '');
    }

    function syncDownload() {
        if (!(downloadButton instanceof HTMLButtonElement)) {
            return;
        }

        downloadButton.disabled = threadEntries().length === 0;
    }

    function conversationFileName() {
        const current = list?.querySelector(`.chikara-ai-title[data-conversation="${CSS.escape(conversationId)}"]`);
        const title = current?.textContent?.trim() || '';
        const base = title.replace(/[^\p{L}\p{N}\-_ ]+/gu, '').trim().slice(0, 80);

        return `${base !== '' ? base : 'conversazione'}.md`;
    }

    function downloadConversation() {
        const entries = threadEntries();

        if (entries.length === 0) {
            return;
        }

        const blocks = entries.map((entry) => {
            const heading = [entry.name !== '' ? `## ${entry.name}` : '', entry.time].filter((line) => line !== '').join('\n');

            return heading !== '' ? `${heading}\n\n${entry.text}` : entry.text;
        });
        const file = new Blob([`# ${conversationFileName().replace(/\.md$/, '')}\n\n${blocks.join('\n\n')}\n`], {
            type: 'text/markdown;charset=utf-8',
        });
        const url = URL.createObjectURL(file);
        const link = document.createElement('a');
        link.href = url;
        link.download = conversationFileName();
        document.body.append(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    async function copyText(text) {
        try {
            await navigator.clipboard.writeText(text);
        } catch {
            const area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            document.body.append(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
    }

    downloadButton?.addEventListener('click', () => {
        downloadConversation();
    });

    const maxAttachments = 4;
    const maxImageBytes = 4 * 1024 * 1024;
    const maxSheetBytes = 2 * 1024 * 1024;

    function clearPending() {
        pending.forEach((item) => {
            if (item.preview !== '') {
                URL.revokeObjectURL(item.preview);
            }
        });
        pending = [];
        renderPending();
    }

    function namedFile(file) {
        if (typeof file.name === 'string' && file.name !== '') {
            return file;
        }

        const extensions = {
            'image/png': 'png',
            'image/jpeg': 'jpg',
            'image/gif': 'gif',
            'image/webp': 'webp',
        };
        const extension = extensions[file.type] || 'png';

        return new File([file], `clipboard.${extension}`, { type: file.type || 'image/png' });
    }

    function addFiles(files) {
        let rejected = '';

        for (const raw of files) {
            if (pending.length >= maxAttachments) {
                rejected = panel.dataset.attachmentLimit || '';
                break;
            }

            const file = namedFile(raw);
            const name = file.name.toLowerCase();
            const sheet = name.endsWith('.csv') || name.endsWith('.xlsx');
            const image = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'].includes(file.type);

            if (!image && !sheet) {
                rejected = panel.dataset.attachmentType || '';
                continue;
            }

            if ((image && file.size > maxImageBytes) || (sheet && file.size > maxSheetBytes)) {
                rejected = panel.dataset.attachmentLarge || '';
                continue;
            }

            const preview = image ? URL.createObjectURL(file) : '';
            pending.push({ id: crypto.randomUUID(), file, preview });
        }

        renderPending();
        showError(rejected);
    }

    function renderPending() {
        if (!(attachmentList instanceof HTMLElement)) {
            return;
        }

        attachmentList.replaceChildren();
        attachmentList.hidden = pending.length === 0;

        pending.forEach((item) => {
            const chip = document.createElement('div');
            chip.className = 'chikara-ai-chip';

            if (item.preview !== '') {
                const preview = document.createElement('img');
                preview.src = item.preview;
                preview.alt = '';
                chip.append(preview);
            }

            const label = document.createElement('span');
            label.textContent = item.file.name;
            chip.append(label);

            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn btn-sm btn-link p-0';
            remove.setAttribute('aria-label', panel.dataset.removeLabel || '');
            remove.textContent = '×';
            remove.addEventListener('click', () => {
                if (item.preview !== '') {
                    URL.revokeObjectURL(item.preview);
                }

                pending = pending.filter((row) => row.id !== item.id);
                renderPending();
            });
            chip.append(remove);
            attachmentList.append(chip);
        });
    }

    function firstError(body) {
        const errors = body?.errors;

        if (errors && typeof errors === 'object') {
            for (const value of Object.values(errors)) {
                if (Array.isArray(value) && typeof value[0] === 'string') {
                    return value[0];
                }
            }
        }

        return body?.message || panel.dataset.error || '';
    }

    async function refreshUserMessage(userBody) {
        if (!(userBody instanceof HTMLElement) || conversationId === '') {
            return;
        }

        const response = await fetch(`${conversationsUrl}/${encodeURIComponent(conversationId)}`, {
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (!response.ok) {
            return;
        }

        const body = await response.json();
        const users = Array.isArray(body.messages) ? body.messages.filter((row) => row.role === 'user') : [];
        const last = users[users.length - 1];

        if (last && typeof last.content === 'string') {
            showMarkdown(userBody, last.content);
        }
    }

    async function sendMessage(kind = 'message') {
        if (sending || !(field instanceof HTMLTextAreaElement)) {
            return;
        }

        const ping = kind === 'ping';
        const message = ping ? (panel.dataset.pingMessage || '').trim() : field.value.trim();

        if (ping && message === '') {
            return;
        }

        if (!ping && message === '' && pending.length === 0) {
            return;
        }

        const queued = ping ? [] : pending.slice();
        const hadAttachments = queued.length > 0;
        sending = true;
        showError('');

        if (!ping) {
            field.value = '';
        }

        const visible = message !== '' ? message : (panel.dataset.analyze || '');
        const names = queued.map((item) => item.file.name).join(', ');
        const userBody = appendMessage('user', names === '' ? visible : `${visible}\n\n${names}`, panel.dataset.userName || '');
        const reply = appendMessage('assistant', '', panel.dataset.assistantName || '');

        if (!ping) {
            pending = [];
            renderPending();
        }

        const restoreDraft = () => {
            userBody?.parentElement?.remove();
            reply?.parentElement?.remove();
            syncDownload();

            if (ping) {
                return;
            }

            field.value = message;
            pending = queued;
            renderPending();
        };

        const payload = new FormData();
        payload.append('message', message);

        if (conversationId !== '') {
            payload.append('conversation', conversationId);
        }

        queued.forEach((item) => {
            payload.append('attachments[]', item.file, item.file.name);
        });

        let accepted = false;

        try {
            const response = await fetch(messagesUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json, text/event-stream',
                    'X-CSRF-TOKEN': token(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload,
            });

            if (response.status === 401 || response.status === 419) {
                window.location.assign(window.chikara?.loginUrl || '/admin/login');

                return;
            }

            if (response.status === 422) {
                const body = await response.json();
                restoreDraft();
                showError(firstError(body));

                return;
            }

            if (!response.ok || !response.body) {
                restoreDraft();
                showError(panel.dataset.error || '');

                return;
            }

            const reader = response.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';
            const toolUrls = [];

            while (true) {
                const chunk = await reader.read();

                if (chunk.done) {
                    break;
                }

                buffer += decoder.decode(chunk.value, { stream: true });
                const parts = buffer.split('\n\n');
                buffer = parts.pop() ?? '';

                parts.forEach((part) => {
                    const line = part.split('\n').find((row) => row.startsWith('data: '));

                    if (!line) {
                        return;
                    }

                    const data = line.slice(6);

                    if (data === '[DONE]') {
                        return;
                    }

                    let event;

                    try {
                        event = JSON.parse(data);
                    } catch {
                        return;
                    }

                    if (event.type === 'RUN_STARTED' && typeof event.threadId === 'string') {
                        conversationId = event.threadId;
                    }

                    if (event.type === 'TEXT_MESSAGE_CONTENT' && typeof event.delta === 'string' && reply) {
                        showMarkdown(reply, `${messageSources.get(reply) || ''}${event.delta}`);
                        messages.scrollTop = messages.scrollHeight;
                    }

                    if (event.type === 'TOOL_CALL_RESULT' && typeof event.content === 'string') {
                        const found = event.content.match(/https?:\/\/[^\s<>"']+/g) || [];
                        found.forEach((url) => toolUrls.push(url.replace(/[),.;]+$/, '')));
                    }

                    if (event.type === 'RUN_ERROR') {
                        showError(typeof event.message === 'string' && event.message !== '' ? event.message : (panel.dataset.error || ''));
                    }
                });
            }

            if (reply) {
                let source = messageSources.get(reply) || '';
                toolUrls.forEach((url) => {
                    if (!source.includes(url)) {
                        source += `${source ? '\n\n' : ''}${url}`;
                    }
                });
                showMarkdown(reply, source);
                messages.scrollTop = messages.scrollHeight;
            }

            accepted = true;
            queued.forEach((item) => {
                if (item.preview !== '') {
                    URL.revokeObjectURL(item.preview);
                }
            });

            if (hadAttachments) {
                await refreshUserMessage(userBody);
            }

            await loadConversations();
        } catch {
            if (!accepted) {
                restoreDraft();
            }

            showError(panel.dataset.error || '');
        } finally {
            sending = false;
        }
    }
}
