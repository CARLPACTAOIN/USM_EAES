{{-- This MIME part is plain text, so HTML escaping would show entities to the reader. --}}
Eventia

{!! $title !!}
@if ($eventTitle)

{!! $eventTitle !!}
@endif

{!! $body !!}

{!! $actionLabel !!}
{!! $actionUrl !!}

You receive this because {!! $reason !!}
