@props(['title', 'description' => null])
<header {{ $attributes->class('page-header') }}>
    <div>
        <h1>{{ $title }}</h1>
        @if($description)<p>{{ $description }}</p>@endif
        {{ $status ?? '' }}
    </div>
    @isset($actions)<div class="page-header-actions">{{ $actions }}</div>@endisset
</header>
