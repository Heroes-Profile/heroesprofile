@component('mail::message')
# API changes ready to email

This deploy brought {{ count($new) }} new {{ count($new) === 1 ? 'change' : 'changes' }} in the change log. {{ $unsent }} {{ $unsent === 1 ? 'change is' : 'changes are' }} waiting to be emailed in all.

@foreach ($new as $entry)
- **{{ $entry['date'] }}** · {{ ucfirst($entry['type']) }}{{ $entry['breaking'] ? ', breaking' : '' }} · {{ $entry['endpoints'] === [] ? 'The whole API' : implode(', ', $entry['endpoints']) }}: {{ $entry['text'] }}
@endforeach

@component('mail::button', ['url' => $sendUrl])
Send now
@endcomponent

Opens a page with a confirm button; the link works for 7 days without logging in. To send yourself a test copy first, use **Change Emails** in the [admin console]({{ url('/Api/Admin') }}).
@endcomponent
