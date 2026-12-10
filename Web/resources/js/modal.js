/**
 * Modal behavior for <dialog data-modal> (components/modal.blade.php, UX-STANDARDS §5, P2-06).
 *
 * - Open: `[data-modal-open="id"]` click, a window `open-modal` event ({ id }), or `data-modal-open-on-load`.
 * - On open the first editable field in the body takes focus, unless something inside has `autofocus`
 *   (an error summary does). On close, focus returns to the element that opened it.
 * - `[data-modal-close]` closes. Esc and a backdrop click close too, but ask first when a field changed.
 */

const FIELD = 'input:not([type="hidden"]):not([disabled]):not([readonly]):not(.searchable-select-native), select:not([disabled]):not(.searchable-select-native), textarea:not([disabled]):not([readonly])';

const visible = (el) => el.getClientRects().length > 0;

function snapshot(dialog) {
    return [...dialog.querySelectorAll('input, select, textarea')]
        .filter((el) => el.type !== 'hidden' && !el.classList.contains('searchable-select-input'))
        .map((el) => {
            if (el.type === 'checkbox' || el.type === 'radio') return el.checked ? '1' : '0';
            if (el.type === 'file') return String(el.files?.length ?? 0);
            if (el.multiple) return [...el.selectedOptions].map((o) => o.value).join(',');
            return el.value;
        })
        .join('\u0000');
}

const isDirty = (dialog) => dialog._modalSnapshot !== undefined && snapshot(dialog) !== dialog._modalSnapshot;

// A trigger can lose focus before its dialog opens (a Livewire button is disabled while its request runs),
// so remember the last control a person used as a fallback opener.
let lastTrigger = null;
document.addEventListener('pointerdown', (event) => { lastTrigger = event.target.closest('button, a, [tabindex]'); }, true);
document.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === ' ') lastTrigger = document.activeElement; }, true);

function opened(dialog) {
    if (!dialog._modalOpener || !dialog._modalOpener.isConnected) {
        // showModal() has already moved focus into the dialog, so the opener is the last control used outside it.
        const candidate = lastTrigger;
        dialog._modalOpener = candidate?.isConnected && !dialog.contains(candidate) ? candidate : null;
    }
    // Wait for Alpine and the searchable-select enhancer to fill the fields before taking the snapshot.
    requestAnimationFrame(() => {
        if (!dialog.querySelector('[autofocus]')) {
            const body = dialog.querySelector('.proposal-modal-body') ?? dialog;
            const field = [...body.querySelectorAll(FIELD)].find(visible);
            const target = field?.classList.contains('searchable-select-native')
                ? document.getElementById(`${field.id}-search`)
                : field;
            target?.focus();
        }
        setTimeout(() => { dialog._modalSnapshot = snapshot(dialog); }, 50);
    });
}

function closed(dialog) {
    const opener = dialog._modalOpener;
    dialog._modalOpener = null;
    dialog._modalSnapshot = undefined;
    if (opener?.isConnected && (document.activeElement === document.body || !document.activeElement || dialog.contains(document.activeElement))) {
        // A Livewire trigger may still be disabled from its request; wait a frame for it to be re-enabled.
        requestAnimationFrame(() => opener.focus());
    }
}

export function openModal(id, opener = document.activeElement) {
    const dialog = document.getElementById(id);
    if (!dialog || dialog.open) return;
    const candidate = opener && opener !== document.body ? opener : lastTrigger;
    dialog._modalOpener = candidate?.isConnected && !dialog.contains(candidate) ? candidate : null;
    dialog.showModal();
}

async function requestClose(dialog) {
    if (isDirty(dialog)) {
        const discard = await window.eventiaConfirm?.({
            title: 'Discard your changes?',
            message: 'What you entered in this dialog will be lost.',
            action: 'Discard',
            cancel: 'Keep editing',
            destructive: true,
        });
        if (!discard) return;
    }
    dialog.close();
}

// The `open` attribute is the one signal every way of opening a dialog shares.
new MutationObserver((records) => records.forEach(({ target }) => {
    if (!target.matches?.('dialog[data-modal]')) return;
    if (target.open && !target._modalIsOpen) { target._modalIsOpen = true; opened(target); }
    else if (!target.open && target._modalIsOpen) { target._modalIsOpen = false; closed(target); }
})).observe(document.documentElement, { attributes: true, attributeFilter: ['open'], subtree: true });

document.addEventListener('click', (event) => {
    const openTrigger = event.target.closest('[data-modal-open]');
    if (openTrigger) {
        event.preventDefault();
        openModal(openTrigger.dataset.modalOpen, openTrigger);
        return;
    }
    const closeTrigger = event.target.closest('dialog[data-modal] [data-modal-close]');
    if (closeTrigger) {
        closeTrigger.closest('dialog').close();
        return;
    }
    // A click on the backdrop lands on the dialog element itself.
    if (event.target.matches?.('dialog[data-modal][open]')) {
        const rect = event.target.getBoundingClientRect();
        const inside = event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom;
        if (!inside) requestClose(event.target);
    }
});

document.addEventListener('cancel', (event) => {
    const dialog = event.target;
    if (!dialog.matches?.('dialog[data-modal]') || !isDirty(dialog)) return;
    event.preventDefault();
    requestClose(dialog);
}, true);

window.addEventListener('open-modal', (event) => openModal(event.detail?.id));
window.addEventListener('close-modal', (event) => document.getElementById(event.detail?.id)?.close());

const openOnLoad = () => document.querySelectorAll('dialog[data-modal][data-modal-open-on-load]').forEach((dialog) => {
    if (!dialog.open) dialog.showModal();
});
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', openOnLoad);
else queueMicrotask(openOnLoad);
