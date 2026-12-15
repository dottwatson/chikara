import { Modal } from 'bootstrap';

const storagePrefix = 'chikara-attachment-layout:';

let pendingDelete = null;

function token() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

function message(board, text) {
    const node = board.querySelector('[data-chikara-attachment-message]');

    if (!node) {
        return;
    }

    node.textContent = text;
    node.hidden = text === '';
}

async function send(url, options) {
    const response = await fetch(url, {
        ...options,
        headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': token(),
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers ?? {}),
        },
    });
    const payload = await response.json();

    return payload;
}

function fieldValue(input) {
    if (input.type === 'checkbox') {
        return input.checked ? '1' : '0';
    }

    return input.value;
}

function fieldsOf(board) {
    const node = board.querySelector('[data-chikara-attachment-fields]');

    if (!node) {
        return [];
    }

    try {
        const fields = JSON.parse(node.textContent ?? '[]');

        return Array.isArray(fields) ? fields : [];
    } catch {
        return [];
    }
}

function metaField(field) {
    const label = document.createElement('label');
    label.className = 'form-label mb-0';
    label.textContent = field.label ?? field.name ?? '';
    const wrap = document.createDocumentFragment();
    wrap.appendChild(label);

    let input;

    if (field.type === 'boolean') {
        input = document.createElement('input');
        input.type = 'checkbox';
        input.className = 'form-check-input';
        input.value = '1';
    } else if (field.type === 'select') {
        input = document.createElement('select');
        input.className = 'form-select form-select-sm';

        if (!field.required) {
            const empty = document.createElement('option');
            empty.value = '';
            input.appendChild(empty);
        }

        Object.entries(field.choices ?? {}).forEach(([key, text]) => {
            const option = document.createElement('option');
            option.value = key;
            option.textContent = text;
            input.appendChild(option);
        });
    } else {
        input = document.createElement('input');
        input.type = 'text';
        input.className = 'form-control form-control-sm';
    }

    input.dataset.chikaraMetaField = field.name ?? '';
    wrap.appendChild(input);

    return wrap;
}

function iconButton(className, datasetName, icon, label) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.dataset[datasetName] = '';
    const glyph = document.createElement('i');
    glyph.className = `ti ti-${icon}`;
    button.append(glyph);
    const hidden = document.createElement('span');
    hidden.className = 'visually-hidden';
    hidden.textContent = label;
    button.append(hidden);

    return button;
}

function handleButton(board) {
    const button = iconButton(
        'btn btn-sm btn-link chikara-attachment-handle',
        'chikaraHandle',
        'grip-vertical',
        board.dataset.reorderLabel ?? '',
    );
    button.draggable = true;

    return button;
}

function removeButton(board) {
    return iconButton(
        'btn btn-sm btn-link text-danger',
        'chikaraRemove',
        'trash',
        board.dataset.removeLabel ?? '',
    );
}

function downloadLink(board, url) {
    const link = document.createElement('a');
    link.className = 'chikara-attachment-download';
    link.href = url;
    const label = board.dataset.downloadLabel ?? '';
    link.setAttribute('aria-label', label);
    const icon = document.createElement('i');
    icon.className = 'ti ti-download';
    const hidden = document.createElement('span');
    hidden.className = 'visually-hidden';
    hidden.textContent = label;
    link.append(icon, hidden);

    return link;
}

function canSort(board) {
    return board.dataset.readonly !== '1' && board.dataset.sortable === '1';
}

function canDelete(board) {
    return board.dataset.readonly !== '1' && board.dataset.deletable === '1';
}

function media(data) {
    const box = document.createElement('div');
    box.className = 'chikara-attachment-media';

    if (data.preview) {
        const image = document.createElement('img');
        image.src = data.preview;
        image.alt = '';
        image.className = 'chikara-attachment-preview';
        box.append(image);
    } else if (data.icon) {
        const icon = document.createElement('i');
        icon.className = `ti ti-${data.icon} chikara-attachment-icon`;
        box.append(icon);
    }

    return box;
}

function galleryBody(board, data) {
    const fragment = document.createDocumentFragment();
    const bar = document.createElement('div');
    bar.className = 'chikara-attachment-bar';

    if (canSort(board)) {
        bar.append(handleButton(board));
    }

    if (canDelete(board)) {
        bar.append(removeButton(board));
    }

    const name = document.createElement('span');
    name.className = 'chikara-attachment-name';
    name.title = data.name;
    name.textContent = data.name;
    const facts = document.createElement('div');
    facts.className = 'chikara-attachment-facts';
    const type = document.createElement('span');
    type.className = 'chikara-attachment-type';
    type.textContent = data.type;
    const size = document.createElement('span');
    size.className = 'chikara-attachment-size';
    size.textContent = data.fileSize;
    facts.append(type, size);
    fragment.append(bar, media(data), name, facts);

    return fragment;
}

function gridBody(board, data, meta) {
    const fragment = document.createDocumentFragment();
    const grip = document.createElement('div');
    grip.className = 'chikara-attachment-slot';

    if (canSort(board)) {
        grip.append(handleButton(board));
    }

    const body = document.createElement('div');
    body.className = 'chikara-attachment-body';
    const heading = document.createElement('div');
    heading.className = 'chikara-attachment-heading';

    if (data.icon) {
        const icon = document.createElement('i');
        icon.className = `ti ti-${data.icon} chikara-attachment-icon`;
        heading.append(icon);
    } else if (data.preview) {
        const image = document.createElement('img');
        image.src = data.preview;
        image.alt = '';
        image.className = 'chikara-attachment-preview';
        heading.append(image);
    }

    const name = document.createElement('span');
    name.className = 'chikara-attachment-name';
    name.title = data.name;
    name.textContent = data.name;
    heading.append(name);

    if (data.downloadUrl) {
        heading.append(downloadLink(board, data.downloadUrl));
    }
    const specs = document.createElement('div');
    specs.className = 'chikara-attachment-specs';
    const type = document.createElement('span');
    type.className = 'chikara-attachment-type';
    type.textContent = data.type;
    const size = document.createElement('span');
    size.className = 'chikara-attachment-size';
    size.textContent = data.fileSize;
    specs.append(type, size);
    body.append(heading, specs);

    if (meta) {
        body.append(meta);
    }

    const actions = document.createElement('div');
    actions.className = 'chikara-attachment-slot';

    if (canDelete(board)) {
        actions.append(removeButton(board));
    }

    fragment.append(grip, body, actions);

    return fragment;
}

function readItem(item) {
    const image = item.querySelector('img.chikara-attachment-preview');

    return {
        name: item.dataset.name ?? '',
        type: item.dataset.type ?? '',
        fileSize: item.dataset.fileSize ?? '',
        icon: item.dataset.icon ?? '',
        preview: image ? (image.getAttribute('src') ?? '') : '',
        downloadUrl: item.dataset.downloadUrl ?? '',
    };
}

function renderItem(board, item, data) {
    const meta = item.querySelector('[data-chikara-meta]');
    const gallery = board.dataset.layout === 'gallery';
    item.classList.remove('chikara-attachment-card', 'card', 'chikara-attachment-row');
    item.classList.add(...(gallery ? ['chikara-attachment-card', 'card'] : ['chikara-attachment-row']));
    item.replaceChildren(gallery ? galleryBody(board, data) : gridBody(board, data, meta));

    if (gallery && meta) {
        item.append(meta);
    }
}

function appendItem(board, payload) {
    const file = payload.file ?? {};
    const list = board.querySelector('[data-chikara-items]');

    if (!list || !file.id) {
        return;
    }

    const article = document.createElement('article');
    article.dataset.chikaraItem = file.id;
    article.dataset.name = file.name ?? '';
    article.dataset.type = payload.type ?? '';
    article.dataset.fileSize = payload.fileSize ?? '';

    if (payload.icon) {
        article.dataset.icon = payload.icon;
    }

    const downloadUrl = file.id && board.dataset.uploadUrl
        ? `${board.dataset.uploadUrl}/items/${file.id}`
        : '';

    if (downloadUrl) {
        article.dataset.deleteUrl = downloadUrl;
        article.dataset.metaUrl = downloadUrl;
        article.dataset.downloadUrl = downloadUrl;
    }

    if (board.dataset.readonly !== '1' && board.dataset.editable === '1') {
        const fields = fieldsOf(board);

        if (fields.length > 0) {
            const meta = document.createElement('div');
            meta.className = 'chikara-attachment-meta';
            meta.dataset.chikaraMeta = '';
            fields.forEach((field) => meta.append(metaField(field)));
            article.append(meta);
        }
    }

    renderItem(board, article, {
        name: file.name ?? '',
        type: payload.type ?? '',
        fileSize: payload.fileSize ?? '',
        icon: payload.icon ?? '',
        preview: payload.preview ?? '',
        downloadUrl,
    });

    list.append(article);
    bindItem(board, article);
    refreshCeiling(board);
}

function refreshCeiling(board) {
    const max = board.dataset.max ? Number(board.dataset.max) : null;
    const count = board.querySelectorAll('[data-chikara-item]').length;
    const reached = max !== null && count >= max;
    board.dataset.reached = reached ? '1' : '0';
    const input = board.querySelector('[data-chikara-file]');

    if (input) {
        input.disabled = reached;
    }
}

function allowedMime(board) {
    try {
        const parsed = JSON.parse(board.dataset.mime ?? '[]');

        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
}

function precheck(board, file) {
    const maxBytes = board.dataset.maxBytes;

    if (maxBytes !== undefined && maxBytes !== '') {
        const limit = Number(maxBytes);

        if (Number.isFinite(limit) && file.size > limit) {
            return board.dataset.sizeMessage ?? '';
        }
    }

    if (typeof file.type === 'string' && file.type !== '' && !allowedMime(board).includes(file.type)) {
        return board.dataset.mimeMessage ?? '';
    }

    return null;
}

function pieceSize(board, file) {
    const value = Number(board.dataset.chunk);

    if (Number.isInteger(value) && value >= 1) {
        return value;
    }

    return Math.max(file.size, 1);
}

function progressBar(board, file) {
    const row = document.createElement('div');
    row.className = 'mb-2';
    row.dataset.chikaraUpload = '';
    const label = document.createElement('div');
    label.className = 'small text-truncate';
    label.textContent = file.name;
    const bar = document.createElement('div');
    bar.className = 'progress';
    bar.setAttribute('role', 'progressbar');
    bar.setAttribute('aria-valuemin', '0');
    bar.setAttribute('aria-valuemax', String(file.size));
    bar.setAttribute('aria-valuenow', '0');
    bar.setAttribute('aria-label', file.name);
    const fill = document.createElement('div');
    fill.className = 'progress-bar';
    fill.style.width = '0%';
    bar.append(fill);
    row.append(label, bar);
    const list = board.querySelector('[data-chikara-items]');

    if (list) {
        list.before(row);
    } else {
        board.append(row);
    }

    return { row, bar, fill };
}

function showProgress(ui, received, total) {
    const percent = total === 0 ? 100 : Math.min(100, (received / total) * 100);
    ui.fill.style.width = `${percent}%`;
    ui.bar.setAttribute('aria-valuenow', String(received));
    ui.bar.setAttribute('aria-valuemax', String(total));
}

async function uploadFile(board, file) {
    const url = board.dataset.uploadUrl;

    if (!url) {
        return;
    }

    const reason = precheck(board, file);

    if (reason !== null) {
        message(board, reason);

        return;
    }

    if (board.dataset.reached === '1') {
        message(board, board.dataset.maxMessage ?? '');

        return;
    }

    const ui = progressBar(board, file);
    const piece = pieceSize(board, file);
    let offset = 0;
    let temp = '';
    const total = file.size;

    try {
        for (;;) {
            const end = Math.min(offset + piece, total);
            const blob = file.slice(offset, total === 0 ? 0 : end);
            const body = new FormData();
            body.append('slot', board.dataset.slot ?? '');
            body.append('file', blob, file.name);
            body.append('name', file.name);
            body.append('size', String(total));
            body.append('offset', String(offset));

            if (temp !== '') {
                body.append('temp', temp);
            }

            const payload = await send(url, { method: 'POST', body });

            if (payload.status !== 'ok') {
                ui.row.remove();
                message(board, payload.message ?? '');

                return;
            }

            if (payload.file && payload.file.id) {
                showProgress(ui, total, total);
                ui.row.remove();
                message(board, '');
                appendItem(board, payload);

                return;
            }

            const received = Number(payload.received);

            if (!Number.isInteger(received) || received <= offset || typeof payload.temp !== 'string' || payload.temp === '') {
                ui.row.remove();
                message(board, payload.message ?? '');

                return;
            }

            showProgress(ui, received, total);
            temp = payload.temp;
            offset = received;

            if (total === 0 || offset >= total) {
                ui.row.remove();

                return;
            }
        }
    } catch {
        ui.row.remove();
    }
}

async function uploadFiles(board, files) {
    await Promise.all([...files].map((file) => uploadFile(board, file)));
}

async function saveOrder(board) {
    const url = board.dataset.orderUrl;

    if (!url) {
        return;
    }

    const order = [...board.querySelectorAll('[data-chikara-item]')].map((item) => item.dataset.chikaraItem);
    const payload = await send(url, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ order }),
    });

    if (payload.status !== 'ok') {
        message(board, payload.message ?? '');
    }
}

function deleteModal() {
    let modal = document.querySelector('[data-chikara-attachment-delete-modal]');

    if (modal) {
        return modal;
    }

    modal = document.createElement('div');
    modal.className = 'modal fade';
    modal.dataset.chikaraAttachmentDeleteModal = '';
    modal.tabIndex = -1;
    modal.setAttribute('aria-hidden', 'true');
    modal.innerHTML = `
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title h5" data-chikara-attachment-delete-title></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0" data-chikara-attachment-delete-text></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" data-chikara-attachment-cancel></button>
                    <button type="button" class="btn btn-danger" data-chikara-attachment-delete></button>
                </div>
            </div>
        </div>`;
    document.body.append(modal);
    modal.querySelector('[data-chikara-attachment-delete]')?.addEventListener('click', async () => {
        const current = pendingDelete;
        pendingDelete = null;
        Modal.getOrCreateInstance(modal).hide();

        if (!current) {
            return;
        }

        await removeItem(current.board, current.item);
    });
    modal.addEventListener('hidden.bs.modal', () => {
        pendingDelete = null;
    });

    return modal;
}

function askDelete(board, item) {
    const modal = deleteModal();
    const title = modal.querySelector('[data-chikara-attachment-delete-title]');
    const text = modal.querySelector('[data-chikara-attachment-delete-text]');
    const cancel = modal.querySelector('[data-chikara-attachment-cancel]');
    const confirm = modal.querySelector('[data-chikara-attachment-delete]');
    const close = modal.querySelector('.btn-close');

    if (title) {
        title.textContent = board.dataset.deleteLabel ?? '';
    }

    if (text) {
        text.textContent = board.dataset.deleteConfirm ?? '';
    }

    if (cancel) {
        cancel.textContent = board.dataset.cancelLabel ?? '';
    }

    if (confirm) {
        confirm.textContent = board.dataset.deleteLabel ?? '';
    }

    close?.setAttribute('aria-label', board.dataset.closeLabel ?? '');
    pendingDelete = { board, item };
    Modal.getOrCreateInstance(modal).show();
}

async function removeItem(board, item) {
    const url = item.dataset.deleteUrl;

    if (!url) {
        return;
    }

    const payload = await send(url, { method: 'DELETE' });

    if (payload.status !== 'ok') {
        message(board, payload.message ?? '');

        return;
    }

    item.remove();
    message(board, '');
    refreshCeiling(board);
}

function movePlaceholder(board, list, event) {
    const placeholder = list.querySelector('[data-chikara-placeholder]');
    const dragging = board.querySelector('[data-dragging]');

    if (!placeholder || !dragging) {
        return;
    }

    event.preventDefault();
    const target = event.target instanceof Element ? event.target.closest('[data-chikara-item]') : null;

    if (!target || target === dragging || !list.contains(target)) {
        return;
    }

    const bounds = target.getBoundingClientRect();
    const after = board.dataset.layout === 'gallery'
        ? event.clientX > bounds.left + (bounds.width / 2)
        : event.clientY > bounds.top + (bounds.height / 2);
    const reference = after ? target.nextSibling : target;

    if (reference === placeholder) {
        return;
    }

    list.insertBefore(placeholder, reference);
}

async function dropPlaceholder(board, list, event) {
    const placeholder = list.querySelector('[data-chikara-placeholder]');
    const dragging = board.querySelector('[data-dragging]');

    if (!placeholder || !dragging) {
        return;
    }

    event.preventDefault();
    event.stopPropagation();
    dragging.dataset.dropCommitted = '1';
    placeholder.replaceWith(dragging);
    delete dragging.dataset.dragging;
    delete dragging.dataset.held;
    await saveOrder(board);
    delete dragging.dataset.dropCommitted;
}

function bindItem(board, item) {
    item.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-chikara-remove]') : null;

        if (!button || !item.contains(button)) {
            return;
        }

        event.preventDefault();
        askDelete(board, item);
    });

    item.addEventListener('change', async (event) => {
        const input = event.target instanceof Element ? event.target.closest('[data-chikara-meta-field]') : null;

        if (!input || !item.contains(input)) {
            return;
        }

        const url = item.dataset.metaUrl;

        if (!url) {
            return;
        }

        const meta = {};
        item.querySelectorAll('[data-chikara-meta-field]').forEach((field) => {
            meta[field.dataset.chikaraMetaField] = fieldValue(field);
        });
        const payload = await send(url, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ meta }),
        });

        if (payload.status !== 'ok') {
            message(board, payload.message ?? '');
        }
    });

    item.addEventListener('dragstart', (event) => {
        const handle = event.target instanceof Element ? event.target.closest('[data-chikara-handle]') : null;

        if (!handle || !item.contains(handle)) {
            return;
        }

        const transfer = event.dataTransfer;

        if (!transfer) {
            return;
        }

        item.dataset.dragging = '1';
        transfer.effectAllowed = 'move';
        transfer.setData('text/plain', item.dataset.chikaraItem ?? '');
        transfer.setDragImage(item, 16, 16);
        const bounds = item.getBoundingClientRect();
        const placeholder = document.createElement('div');
        placeholder.className = 'chikara-attachment-placeholder';
        placeholder.dataset.chikaraPlaceholder = '';
        placeholder.style.width = `${bounds.width}px`;
        placeholder.style.height = `${bounds.height}px`;
        item.before(placeholder);
        requestAnimationFrame(() => {
            if (item.dataset.dragging === '1') {
                item.dataset.held = '1';
            }
        });
        event.stopPropagation();
    });
    item.addEventListener('dragend', () => {
        if (item.dataset.dropCommitted === '1') {
            delete item.dataset.dragging;
            delete item.dataset.held;

            return;
        }

        board.querySelector('[data-chikara-placeholder]')?.remove();
        delete item.dataset.dragging;
        delete item.dataset.held;
    });
}

function applyColumns(board) {
    const columns = Number(board.dataset.columns);

    if (Number.isInteger(columns) && columns >= 1) {
        board.style.setProperty('--chikara-attachment-columns', String(columns));
    }
}

function applyLayout(board, layout) {
    board.dataset.layout = layout;
    board.classList.toggle('chikara-attachments-gallery', layout === 'gallery');
    board.classList.toggle('chikara-attachments-grid', layout === 'grid');
    applyColumns(board);
    board.querySelectorAll('[data-chikara-item]').forEach((item) => {
        renderItem(board, item, readItem(item));
    });

    try {
        localStorage.setItem(storagePrefix + (board.dataset.slot ?? ''), layout);
    } catch {
        // The switch still applies when storage is blocked.
    }
}

function bindList(board) {
    const list = board.querySelector('[data-chikara-items]');

    if (!list || list.dataset.chikaraListReady === '1') {
        return;
    }

    list.dataset.chikaraListReady = '1';
    list.addEventListener('dragover', (event) => movePlaceholder(board, list, event));
    list.addEventListener('drop', (event) => dropPlaceholder(board, list, event));
}

function bind(board) {
    if (board.dataset.chikaraAttachmentsReady === '1') {
        return;
    }

    board.dataset.chikaraAttachmentsReady = '1';
    applyColumns(board);

    if (board.dataset.switchable === '1') {
        let saved = board.dataset.layout;

        try {
            const stored = localStorage.getItem(storagePrefix + (board.dataset.slot ?? ''));

            if (stored === 'gallery' || stored === 'grid') {
                saved = stored;
            }
        } catch {
            saved = board.dataset.layout;
        }

        applyLayout(board, saved);
        board.querySelectorAll('[data-chikara-layout]').forEach((button) => {
            button.addEventListener('click', () => {
                const layout = button.dataset.chikaraLayout;

                if (layout === 'gallery' || layout === 'grid') {
                    applyLayout(board, layout);
                }
            });
        });
    }

    const input = board.querySelector('[data-chikara-file]');
    const drop = board.querySelector('[data-chikara-drop]');
    input?.addEventListener('change', () => {
        const files = [...(input.files ?? [])];
        input.value = '';
        uploadFiles(board, files);
    });
    drop?.addEventListener('dragover', (event) => {
        if (event.dataTransfer?.types?.includes('Files')) {
            event.preventDefault();
        }
    });
    drop?.addEventListener('drop', (event) => {
        if (!event.dataTransfer?.types?.includes('Files')) {
            return;
        }

        event.preventDefault();

        if (board.dataset.reached === '1') {
            message(board, board.dataset.maxMessage ?? '');
            return;
        }

        uploadFiles(board, [...event.dataTransfer.files]);
    });
    bindList(board);
    board.querySelectorAll('[data-chikara-item]').forEach((item) => bindItem(board, item));
    refreshCeiling(board);
}

function boot() {
    document.querySelectorAll('[data-chikara-attachments]').forEach(bind);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
