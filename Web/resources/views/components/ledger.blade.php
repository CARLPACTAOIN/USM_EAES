@props(['items'])
{{-- Related figures on one ruled line. "attention" is for figures someone must act on. --}}
<dl {{ $attributes->class('ledger') }}>
    @foreach($items as $item)
        <div @class(['is-attention' => ($item['attention'] ?? false) && (int) $item['value'] > 0])>
            <dd>{{ $item['value'] }}</dd>
            <dt>{{ $item['label'] }}</dt>
        </div>
    @endforeach
</dl>
