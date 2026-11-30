@props(['tone' => 'info', 'title' => null])
<div {{ $attributes->class(['proposal-notice', 'proposal-notice--'.$tone])->merge(['role' => $tone === 'error' ? 'alert' : 'status']) }}>
    @if($title)<strong>{{ $title }}</strong>@endif
    <div>{{ $slot }}</div>
</div>
