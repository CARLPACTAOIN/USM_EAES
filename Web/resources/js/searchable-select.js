/*
 * Searchable select (docs/ux ROADMAP P2-03, UX-STANDARDS §4).
 *
 * Progressive enhancement of a native <select data-searchable>. The native select stays in the
 * form, keeps its name, value, `required`, and listeners (x-model, wire:model, @change), and is the
 * only thing that submits. Without JavaScript it is an ordinary select. With JavaScript a combobox
 * is shown in its place: type to filter (option text and <optgroup> label), ↑↓ to move, Enter to
 * choose, Esc to close, Tab to leave. Choosing sets the select's value and fires input and change.
 */

let uid = 0;

const normalise = (text) => text.toLocaleLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ').trim();

function readOptions(select) {
    const items = [];

    for (const child of select.children) {
        if (child.tagName === 'OPTGROUP') {
            for (const option of child.querySelectorAll('option')) {
                items.push({ option, group: child.label });
            }
        } else if (child.tagName === 'OPTION') {
            items.push({ option: child, group: null });
        }
    }

    return items
        .filter(({ option }) => !option.hidden)
        .map(({ option, group }) => ({
            value: option.value,
            label: option.textContent.replace(/\s+/g, ' ').trim(),
            group,
            disabled: option.disabled,
            placeholder: option.value === '',
        }));
}

function enhance(select) {
    if (select.dataset.searchableReady === '1' || select.multiple) return;
    select.dataset.searchableReady = '1';

    const id = select.id || `searchable-select-${++uid}`;
    select.id = id;

    const wrapper = document.createElement('div');
    wrapper.className = 'searchable-select';
    wrapper.dataset.searchableFor = id;
    wrapper.innerHTML = `
        <input type="text" class="form-input form-select searchable-select-input" role="combobox"
               aria-autocomplete="list" aria-expanded="false" autocomplete="off" spellcheck="false"
               id="${id}-search" aria-controls="${id}-listbox">
        <ul class="searchable-select-list" role="listbox" id="${id}-listbox" hidden></ul>
        <p class="sr-only" role="status" aria-live="polite"></p>`;

    const input = wrapper.querySelector('input');
    const list = wrapper.querySelector('ul');
    const status = wrapper.querySelector('[role=status]');

    // The visible label now names the combobox; the native select is hidden from assistive tech.
    document.querySelectorAll(`label[for="${CSS.escape(id)}"]`).forEach((label) => { label.htmlFor = input.id; });
    if (select.getAttribute('aria-label')) input.setAttribute('aria-label', select.getAttribute('aria-label'));
    select.classList.add('searchable-select-native');
    // Inert keeps it out of focus (dialog autofocus, Tab) while it still submits and validates.
    select.inert = true;
    select.setAttribute('aria-hidden', 'true');
    select.insertAdjacentElement('afterend', wrapper);

    let items = [];
    let visible = [];
    let active = -1;
    let open = false;

    const selectedItem = () => items.find((item) => item.value === select.value && !(item.placeholder && select.selectedIndex < 0));
    const placeholderText = () => items.find((item) => item.placeholder)?.label || 'Select';

    function syncState() {
        input.disabled = select.disabled;
        input.required = false;
        input.classList.toggle('form-input-error', select.classList.contains('form-input-error'));
        if (select.getAttribute('aria-invalid')) input.setAttribute('aria-invalid', select.getAttribute('aria-invalid'));
    }

    function syncText() {
        if (open) return;
        const item = selectedItem();
        input.value = item && !item.placeholder ? item.label : '';
        input.placeholder = placeholderText();
    }

    function render() {
        const query = normalise(open ? input.value : '');
        const showAll = !query || query === normalise(selectedItem()?.label || '');
        visible = items.filter((item) => !item.placeholder || showAll)
            .filter((item) => showAll || normalise(`${item.group || ''} ${item.label}`).includes(query));

        list.replaceChildren();
        let lastGroup;
        visible.forEach((item, index) => {
            if (item.group && item.group !== lastGroup) {
                const heading = document.createElement('li');
                heading.className = 'searchable-select-group';
                heading.setAttribute('role', 'presentation');
                heading.textContent = item.group;
                list.append(heading);
            }
            lastGroup = item.group;

            const row = document.createElement('li');
            row.id = `${id}-option-${index}`;
            row.setAttribute('role', 'option');
            row.textContent = item.label;
            row.dataset.index = String(index);
            if (item.placeholder) row.classList.add('is-placeholder');
            if (item.disabled) row.setAttribute('aria-disabled', 'true');
            row.setAttribute('aria-selected', item.value === select.value ? 'true' : 'false');
            if (index === active) row.classList.add('is-active');
            list.append(row);
        });

        if (visible.length === 0) {
            const empty = document.createElement('li');
            empty.className = 'searchable-select-empty';
            empty.setAttribute('role', 'presentation');
            empty.textContent = 'No matches';
            list.append(empty);
        }

        const count = visible.filter((item) => !item.placeholder).length;
        status.textContent = open ? (count === 0 ? 'No matches.' : `${count} ${count === 1 ? 'option' : 'options'} available.`) : '';
        input.setAttribute('aria-activedescendant', open && active > -1 ? `${id}-option-${active}` : '');
    }

    function setActive(index) {
        active = index;
        list.querySelectorAll('.is-active').forEach((row) => row.classList.remove('is-active'));
        const row = list.querySelector(`[data-index="${index}"]`);
        row?.classList.add('is-active');
        row?.scrollIntoView({ block: 'nearest' });
        input.setAttribute('aria-activedescendant', row ? row.id : '');
    }

    function openList() {
        if (open || select.disabled) return;
        open = true;
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        active = -1;
        render();
        const current = visible.findIndex((item) => item.value === select.value && !item.placeholder);
        setActive(current > -1 ? current : visible.findIndex((item) => !item.disabled));
    }

    function closeList() {
        if (!open) return;
        open = false;
        list.hidden = true;
        active = -1;
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-activedescendant', '');
        status.textContent = '';
        syncText();
    }

    function choose(index) {
        const item = visible[index];
        if (!item || item.disabled) return;

        if (select.value !== item.value) {
            select.value = item.value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (!select.hasAttribute('aria-invalid')) input.removeAttribute('aria-invalid');
        closeList();
        syncText();
    }

    function move(step) {
        if (!open) { openList(); return; }
        if (visible.length === 0) return;
        let next = active;
        for (let tries = 0; tries < visible.length; tries++) {
            next = (next + step + visible.length) % visible.length;
            if (!visible[next].disabled) break;
        }
        setActive(next);
    }

    function refresh() {
        items = readOptions(select);
        syncState();
        if (open) render();
        syncText();
    }

    input.addEventListener('focus', () => input.select());
    input.addEventListener('click', openList);
    input.addEventListener('input', () => {
        if (!open) openList();
        active = -1;
        render();
        setActive(visible.findIndex((item) => !item.disabled && !item.placeholder));
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') { event.preventDefault(); move(1); }
        else if (event.key === 'ArrowUp') { event.preventDefault(); move(-1); }
        else if (event.key === 'Home' && open) { event.preventDefault(); setActive(visible.findIndex((item) => !item.disabled)); }
        else if (event.key === 'End' && open) { event.preventDefault(); setActive(visible.length - 1); }
        else if (event.key === 'Enter' && open) { event.preventDefault(); choose(active); }
        else if (event.key === 'Escape' && open) { event.preventDefault(); event.stopPropagation(); closeList(); }
        else if (event.key === 'Tab') closeList();
    });
    input.addEventListener('blur', () => setTimeout(() => { if (!wrapper.contains(document.activeElement)) closeList(); }, 0));
    list.addEventListener('mousedown', (event) => event.preventDefault());
    list.addEventListener('click', (event) => {
        const row = event.target.closest('[role=option]');
        if (row) choose(Number(row.dataset.index));
    });

    // Value or option changes made elsewhere (x-model, wire:model, other scripts).
    select.addEventListener('change', syncText);
    // For scripts that set the value without wanting change listeners to run.
    select.addEventListener('searchable-select:sync', syncText);
    // The native select is visually hidden, so report the browser's message on the combobox instead.
    select.addEventListener('invalid', (event) => {
        event.preventDefault();
        input.setAttribute('aria-invalid', 'true');
        if (select.form?.querySelector(':invalid') !== select) return;
        // After the browser has finished focusing the next invalid control it could reach.
        const message = select.validationMessage;
        setTimeout(() => {
            input.focus();
            input.setCustomValidity(message);
            input.reportValidity();
            input.setCustomValidity('');
        }, 0);
    });
    new MutationObserver(refresh).observe(select, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ['disabled', 'class', 'aria-invalid', 'label', 'selected'] });

    // Alpine's x-model sets option.selected directly, which fires no event and no mutation.
    const model = select.getAttribute('x-model');
    if (model && window.Alpine && select._x_dataStack) {
        window.Alpine.effect(() => {
            window.Alpine.evaluate(select, model);
            queueMicrotask(refresh);
        });
    }

    refresh();
}

export function enhanceSearchableSelects(root = document) {
    root.querySelectorAll('select[data-searchable]').forEach((select) => {
        // Livewire morphs remove the injected combobox and reset the select; rebuild when that happens.
        if (select.dataset.searchableReady === '1' && !select.nextElementSibling?.matches(`.searchable-select[data-searchable-for="${CSS.escape(select.id)}"]`)) {
            delete select.dataset.searchableReady;
        }
        enhance(select);
    });
}
