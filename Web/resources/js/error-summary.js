/**
 * Form error summary behavior (resources/views/components/error-summary.blade.php, P2-04).
 *
 * - Links each message to its field; a message with no field becomes plain text.
 * - Focuses a summary when it first shows on the page. Summaries inside a dialog take focus
 *   through `autofocus` when the dialog is opened with showModal().
 * - Clicking a link opens collapsed <details>, sends a bubbling `reveal-field` event so a page
 *   can show a hidden section (the proposal editor does), then focuses the field.
 */

const bracketName = (key) => key.split('.').map((part, index) => (index === 0 ? part : `[${part}]`)).join('');

const visible = (el) => el.getClientRects().length > 0;

function scopeOf(summary) {
    return summary.closest('dialog') ?? summary.closest('form') ?? document;
}

function findField(link) {
    const summary = link.closest('[data-error-summary]');
    if (link.dataset.errorTarget) return document.getElementById(link.dataset.errorTarget);

    const key = link.dataset.errorField;
    if (!key) return null;
    const scope = scopeOf(summary);
    const names = [key, bracketName(key)];
    const selectors = names.flatMap((name) => [`[name="${CSS.escape(name)}"]`, `[name="${CSS.escape(name)}[]"]`]);
    let candidates = [...scope.querySelectorAll(selectors.join(','))];
    if (candidates.length === 0) {
        candidates = [...scope.querySelectorAll('input, select, textarea')].filter((el) => [...el.attributes]
            .some((attr) => attr.name.startsWith('wire:model') && attr.value === key));
    }
    if (candidates.length === 0) {
        const byId = document.getElementById(key);
        if (byId) candidates = [byId];
    }
    candidates = candidates.filter((el) => el.type !== 'hidden');

    return candidates.find(visible) ?? candidates[0] ?? null;
}

// The control a person actually types in: the combobox of an enhanced select, or the field.
function focusTarget(field) {
    if (field.dataset.searchableReady === '1' && field.id) {
        return document.getElementById(`${field.id}-search`) ?? field;
    }
    return field;
}

function prepare(summary) {
    summary.querySelectorAll('a[data-error-field]').forEach((link) => {
        const field = findField(link);
        if (field) {
            if (field.id) link.setAttribute('href', `#${focusTarget(field).id}`);
            return;
        }
        const text = document.createElement('span');
        text.textContent = link.textContent;
        link.replaceWith(text);
    });
}

function focusSummary(summary) {
    summary.dataset.errorSummaryShown = '1';
    summary.focus({ preventScroll: true });
    // Content above can still collapse while the page finishes loading (fonts, Alpine x-show), so scroll once it settles.
    const scroll = () => requestAnimationFrame(() => summary.scrollIntoView({ block: 'start', behavior: 'instant' }));
    if (document.readyState === 'complete') scroll();
    else window.addEventListener('load', scroll, { once: true });
}

export function initErrorSummaries() {
    const summaries = [...document.querySelectorAll('[data-error-summary]')];
    summaries.forEach(prepare);

    // A summary in an open modal already has focus through autofocus.
    if (document.querySelector('dialog[open]')) {
        summaries.forEach((summary) => { if (summary.contains(document.activeElement)) summary.dataset.errorSummaryShown = '1'; });
        return;
    }
    const pending = summaries.find((summary) => summary.dataset.errorSummaryShown !== '1' && visible(summary));
    if (pending) focusSummary(pending);
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-error-summary] a[data-error-field]');
    if (!link) return;
    const field = findField(link);
    if (!field) return;
    event.preventDefault();

    for (let details = field.closest('details:not([open])'); details; details = details.parentElement?.closest('details:not([open])')) {
        details.open = true;
    }
    field.dispatchEvent(new CustomEvent('reveal-field', { bubbles: true }));

    // Let Alpine show a revealed section before measuring and focusing.
    setTimeout(() => {
        const target = focusTarget(field);
        target.scrollIntoView({ block: 'center' });
        target.focus({ preventScroll: true });
    }, 60);
});
