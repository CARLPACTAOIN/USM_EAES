<x-proposal-notice tone="plain" title="OSA needs to fix this before you can submit">
    <ul>@foreach($problems as $problem)<li>{{ $problem }}</li>@endforeach</ul>
    <p>{{ $submission['canAlertOsa'] ? 'OSA is alerted when you try to submit.' : 'Contact OSA and mention this proposal by name.' }} Nothing in your draft needs to change for this.</p>
</x-proposal-notice>
