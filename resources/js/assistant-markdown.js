import DOMPurify from 'dompurify';
import { Marked } from 'marked';

const marked = new Marked({
    gfm: true,
    breaks: true,
});

marked.use({
    renderer: {
        html({ text }) {
            return escapeHtml(text);
        },
    },
});

const fileName = /^[\p{L}\p{N}\-_ .]{1,80}\.(csv|xlsx|pdf)$/u;

/**
 * Replace the node's children with sanitized HTML for one chat message.
 *
 * File links under /ai/files/ get a download attribute. Other links open in a new tab.
 *
 * @param {HTMLElement} node
 * @param {string} markdown
 */
export function renderAssistantMarkdown(node, markdown) {
    const parsed = marked.parse(markdown ?? '', { async: false });
    const clean = DOMPurify.sanitize(typeof parsed === 'string' ? parsed : '', {
        USE_PROFILES: { html: true },
        FORBID_TAGS: ['img', 'style', 'form', 'input', 'button', 'iframe', 'object', 'embed', 'link', 'meta', 'svg', 'math'],
        FORBID_ATTR: ['style'],
    });
    const template = document.createElement('template');
    template.innerHTML = clean;
    promoteFileCodes(template.content);
    decorateLinks(template.content);
    template.content.querySelectorAll('table').forEach((table) => {
        table.className = 'table table-sm mb-2';
    });
    node.replaceChildren(template.content);
}

/**
 * @param {string} value
 * @returns {string}
 */
function escapeHtml(value) {
    return value
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;')
        .replaceAll("'", '&#39;');
}

/**
 * A file URL written in inline code becomes a link so the download attribute can be set.
 *
 * @param {DocumentFragment} root
 */
function promoteFileCodes(root) {
    root.querySelectorAll('code').forEach((code) => {
        if (code.parentElement?.tagName === 'PRE') {
            return;
        }

        const text = (code.textContent || '').trim();
        const url = fileUrl(text);

        if (!url) {
            return;
        }

        const link = document.createElement('a');
        link.href = url.href;
        link.textContent = text;
        code.replaceWith(link);
    });
}

/**
 * @param {DocumentFragment} root
 */
function decorateLinks(root) {
    root.querySelectorAll('a').forEach((link) => {
        const url = fileUrl(link.getAttribute('href') || '') ?? httpUrl(link.getAttribute('href') || '');

        link.removeAttribute('download');
        link.removeAttribute('target');
        link.removeAttribute('rel');

        if (!url) {
            link.removeAttribute('href');

            return;
        }

        link.href = url.href;

        if (url.pathname.includes('/ai/files/')) {
            const name = url.searchParams.get('name') || '';
            const safeName = fileName.test(name) ? name : '';
            link.setAttribute('download', safeName);

            const label = (link.textContent || '').trim();

            if (safeName !== '' && label.includes('/ai/files/') && !label.includes(' ')) {
                link.textContent = safeName;
            }

            return;
        }

        link.target = '_blank';
        link.rel = 'noopener noreferrer';
    });
}

/**
 * @param {string} value
 * @returns {URL|null}
 */
function fileUrl(value) {
    const url = httpUrl(value);

    if (!url || !url.pathname.includes('/ai/files/')) {
        return null;
    }

    return url;
}

/**
 * @param {string} value
 * @returns {URL|null}
 */
function httpUrl(value) {
    try {
        const url = new URL(value, window.location.origin);

        if (url.protocol !== 'http:' && url.protocol !== 'https:') {
            return null;
        }

        return url;
    } catch {
        return null;
    }
}
