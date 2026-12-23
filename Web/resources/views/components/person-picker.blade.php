{{--
    Person picker (docs/ux UX-STANDARDS "Never ask someone to type an email or ID", ROADMAP P2-01).
    endpoint: GET URL taking ?q= and returning [{id, name, email, detail}].
    name: hidden input that submits the selected person's id (optional; hosts may listen instead).
    queryName: name for the typed search text, so old() can restore it (optional).
    selected: initial person ['id', 'name', 'email', 'detail'] or null.
    params: JS expression for extra query parameters, evaluated in the host's Alpine scope at each search, e.g. "{ role }".
    Events from the root: person-selected (detail: person), person-cleared.
--}}
@props([
    'id',
    'endpoint',
    'label' => 'Person',
    'name' => null,
    'queryName' => null,
    'query' => '',
    'placeholder' => 'Search people',
    // Shown under the label (unless the label already says it) so the searchable fields stay visible after typing starts (brief §2).
    'hint' => 'Search by name, email, or student ID',
    'selected' => null,
    'invalid' => false,
    'labelClass' => 'sr-only',
    'params' => null,
])
<div {{ $attributes->class('person-picker') }}
     id="{{ $id }}"
     x-data="personPicker({ searchUrl: @js($endpoint), query: @js($query), selected: @js($selected){!! $params ? ', params: () => ('.e($params).')' : '' !!} })"
     @click.outside="close()">
    @if($name)
        <input type="hidden" name="{{ $name }}" :value="selected?.id ?? ''">
    @endif

    <label for="{{ $id }}-input" class="{{ $labelClass }}">{{ $label }}</label>
    @if($hint && $hint !== $label)
        <p id="{{ $id }}-hint" class="person-picker-hint">{{ $hint }}</p>
    @endif

    <div class="person-picker-search" x-show="!selected" @if($selected) x-cloak @endif>
        <span class="person-picker-icon" aria-hidden="true">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
        </span>
        <input type="text"
               id="{{ $id }}-input"
               x-ref="input"
               @if($queryName) name="{{ $queryName }}" @endif
               x-model="query"
               @input.debounce.300ms="search()"
               @focus="if (results.length) open = true"
               @keydown.arrow-down.prevent="move(1)"
               @keydown.arrow-up.prevent="move(-1)"
               @keydown.enter="if (open && activeIndex > -1) { $event.preventDefault(); choose(); }"
               @keydown.escape="if (open) { $event.stopPropagation(); $event.preventDefault(); close(); }"
               role="combobox"
               aria-autocomplete="list"
               aria-controls="{{ $id }}-listbox"
               :aria-expanded="open && results.length > 0 ? 'true' : 'false'"
               :aria-activedescendant="open && activeIndex > -1 ? optionId(activeIndex) : ''"
               aria-describedby="{{ $hint && $hint !== $label ? $id.'-hint ' : '' }}{{ $id }}-status"
               placeholder="{{ $placeholder }}"
               autocomplete="off"
               @class(['form-input person-picker-input w-full', 'form-input-error' => $invalid])>
        <span class="person-picker-spinner" x-show="loading" x-cloak aria-hidden="true"></span>

        <ul id="{{ $id }}-listbox"
            class="person-picker-results"
            role="listbox"
            aria-label="{{ $label }} results"
            x-show="open && results.length > 0"
            x-cloak>
            <template x-for="(person, index) in results" :key="person.id">
                <li role="option"
                    :id="optionId(index)"
                    :aria-selected="index === activeIndex ? 'true' : 'false'"
                    :class="{ 'is-active': index === activeIndex }"
                    @mousedown.prevent
                    @mouseenter="activeIndex = index"
                    @click="choose(index)">
                    <span class="person-picker-name" x-text="person.name"></span>
                    <span class="person-picker-meta" x-text="person.email"></span>
                    <span class="person-picker-meta" x-show="person.detail" x-text="person.detail"></span>
                </li>
            </template>
        </ul>

        <p id="{{ $id }}-status"
           class="person-picker-status"
           role="status"
           aria-live="polite"
           x-text="selected ? '' : statusText()"
           :class="{ 'is-empty': searched && !loading && results.length === 0 && trimmed.length >= minLength }"></p>
    </div>

    <div class="person-picker-chip" x-show="selected" @unless($selected) x-cloak @endunless>
        <div class="person-picker-avatar" aria-hidden="true" x-text="initial()"></div>
        <div class="min-w-0 flex-1">
            <p class="person-picker-name" x-text="selected?.name || 'Selected person'"></p>
            <p class="person-picker-meta" x-text="selected?.email"></p>
            <p class="person-picker-meta" x-show="selected?.detail" x-text="selected?.detail"></p>
        </div>
        <button type="button"
                x-ref="change"
                @click="clear()"
                class="btn btn-ghost btn-sm shrink-0"
                :aria-label="`Change person, ${selected?.name || selected?.email || ''} selected`">Change</button>
    </div>
</div>
