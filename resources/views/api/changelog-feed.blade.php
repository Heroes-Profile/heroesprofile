{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<feed xmlns="http://www.w3.org/2005/Atom">
  <id>{{ url('/Api/Docs/changelog.atom') }}</id>
  <title>Heroes Profile API change log</title>
  <subtitle>Changes to the Heroes Profile API that affect what you send or get back.</subtitle>
  <link rel="self" type="application/atom+xml" href="{{ url('/Api/Docs/changelog.atom') }}"/>
  <link rel="alternate" type="text/html" href="{{ url('/Api/Docs#changelog') }}"/>
  <updated>{{ $updated }}</updated>
  <author>
    <name>Heroes Profile</name>
  </author>
@foreach ($entries as $entry)
  <entry>
    {{-- Never changes: feed readers use it to tell entries apart --}}
    <id>tag:heroesprofile.com,2026:api-changelog/{{ $entry['id'] }}</id>
    <title>{{ $entry['title'] }}</title>
    <link rel="alternate" type="text/html" href="{{ url('/Api/Docs#changelog') }}"/>
    <updated>{{ \Carbon\Carbon::parse($entry['date'])->toAtomString() }}</updated>
    <category term="{{ $entry['type'] }}"/>
@if ($entry['breaking'])
    <category term="breaking"/>
@endif
@foreach ($entry['endpoints'] as $endpoint)
    <category term="{{ $endpoint }}"/>
@endforeach
@if ($entry['endpoints'] === [])
    <category term="The whole API"/>
@endif
    <content type="html">{{ $entry['html'] }}</content>
  </entry>
@endforeach
</feed>
