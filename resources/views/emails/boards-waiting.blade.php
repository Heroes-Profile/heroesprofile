{{-- Names are what people typed, so they're escaped HTML, not markdown --}}
@if ($waiting)
<p>Waiting for approval:</p>
<ul>
@foreach ($waiting as $name)
  <li>{{ $name }}</li>
@endforeach
</ul>
@endif
@if ($shared)
<p>Shared boards flagged or reported:</p>
<ul>
@foreach ($shared as $name)
  <li>{{ $name }}</li>
@endforeach
</ul>
@endif
<p><a href="{{ url('/Api/Admin') }}">Look at them in the admin console</a>, under Dashboard Boards.</p>
