{{-- Permit certificate masthead (F-038). Expects: $reference, $versionNumber, $issuedAt, optional $underPermit. --}}
<table class="masthead">
    <tr>
        <td class="seal"><img src="{{ public_path('images/usm-logo/usm-seal-240.png') }}" alt="University of Southern Mindanao seal"></td>
        <td class="institution">
            <p class="university">University of Southern Mindanao</p>
            <p class="office">Office of Student Affairs</p>
            <h1 class="document">Student activity permit</h1>
        </td>
        <td class="permit-number">
            <p class="label">Verification reference</p>
            <p class="reference">{{ $reference }}</p>
            <p class="issued">Version {{ $versionNumber }}, approved {{ $issuedAt?->copy()->setTimezone(config('app.timezone'))->format('M j, Y g:i A') }}</p>
            @if(! empty($underPermit))
                <p class="issued">Under permit {{ $underPermit }}</p>
            @endif
        </td>
    </tr>
</table>
<div class="band"></div>
<div class="band-gold"></div>
