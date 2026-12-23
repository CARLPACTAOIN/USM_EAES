{{--
    Breadcrumb for pages that are not sidebar destinations (docs/ux UX-STANDARDS §1, ROADMAP P1-05).
    items: list of ['label' => string, 'url' => ?string]; the last item is the current page and is never a link.
    Below 640 px only the nearest linked parent shows, as "‹ Parent". Pass back="<index>" to point that link at
    another item instead, e.g. the queue a reviewer came from (Eventia-Design-Brief §3.6).
--}}
@props(['items', 'back' => null])
@php
    $items = array_values(array_filter($items));
    $lastIndex = count($items) - 1;
    $backItem = $back !== null && filled($items[(int) $back]['url'] ?? null)
        ? $items[(int) $back]
        : collect($items)->take($lastIndex)->reverse()->first(fn ($item) => filled($item['url'] ?? null));
@endphp
<nav {{ $attributes->class('breadcrumb') }} aria-label="Breadcrumb">
    <ol class="breadcrumb-trail">
        @foreach($items as $index => $item)
            <li>
                @if($index === $lastIndex)
                    <span aria-current="page">{{ Str::limit($item['label'], 60) }}</span>
                @elseif(filled($item['url'] ?? null))
                    <a href="{{ $item['url'] }}">{{ Str::limit($item['label'], 40) }}</a>
                @else
                    <span>{{ Str::limit($item['label'], 40) }}</span>
                @endif
            </li>
        @endforeach
    </ol>
    @if($backItem)
        <a class="breadcrumb-back" href="{{ $backItem['url'] }}"><span aria-hidden="true">‹</span> {{ $backItem['label'] }}</a>
    @endif
</nav>
