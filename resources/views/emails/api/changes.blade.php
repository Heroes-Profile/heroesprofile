<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{ $announcement ? 'Get an email when the API changes' : 'What changed in the API' }}</title>
</head>
<body style="margin:0;padding:0;">
  {{-- The standing emails' layout (emails.api.standing) --}}
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:#f1f3f4;margin:0;padding:32px 0;">
    <tr>
      <td align="center" style="padding:0 12px;">
        <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;width:600px;background-color:#ffffff;">
          <tr>
            <td style="padding:44px 44px 40px;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;font-size:15px;line-height:1.6;color:#3c4043;">
              @if ($announcement)
                <div style="font-size:22px;font-weight:700;color:#202124;margin:0 0 20px;">Get an email when the API changes</div>
                <p style="margin:0 0 16px;">The Heroes Profile API now has a change log, and you can choose to get an email whenever we change something you send to or get back from it. Turn it on under <strong>Change emails</strong> on your <a href="{{ url('/Api/Account#change-emails') }}" style="color:#008b8b;">account page</a>, for every endpoint or only the ones you use.</p>
                <p style="margin:0 0 16px;">These are the changes since the new API launched that may need a change on your side:</p>
              @else
                <div style="font-size:22px;font-weight:700;color:#202124;margin:0 0 20px;">What changed in the API</div>
                <p style="margin:0 0 16px;">We've made {{ count($entries) === 1 ? 'a change' : 'changes' }} to the Heroes Profile API that {{ count($entries) === 1 ? 'touches' : 'touch' }} the endpoints you get these emails for.</p>
              @endif

              @foreach ($entries as $entry)
                <div style="border-left:4px solid #008b8b;padding:4px 0 4px 16px;margin:0 0 16px;">
                  <div style="font-size:13px;color:#5f6368;margin:0 0 4px;">
                    @if ($entry['breaking'])<strong style="color:#c5221f;">Breaking</strong> · @endif{{ $entry['type'] }} · {{ $entry['date'] }} ·
                    @if ($entry['endpoints'] === [])
                      The whole API
                    @else
                      <span style="font-family:Consolas,Menlo,monospace;">{{ implode(', ', array_slice($entry['endpoints'], 0, 3)) }}</span>@if (count($entry['endpoints']) > 3) and {{ count($entry['endpoints']) - 3 }} more @endif
                    @endif
                  </div>
                  <div style="color:#202124;">{!! $entry['html'] !!}</div>
                </div>
              @endforeach

              <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 24px;">
                <tr>
                  <td style="background-color:#008b8b;border-radius:4px;">
                    <a href="{{ url('/Api/Docs#changelog') }}" style="display:inline-block;padding:10px 20px;color:#ffffff;font-weight:700;text-decoration:none;">See the full change log</a>
                  </td>
                </tr>
              </table>

              <p style="margin:0;">
                Thanks,<br>
                Zemill<br>
                <a href="mailto:zemill@heroesprofile.com" style="color:#008b8b;">zemill@heroesprofile.com</a>
              </p>

              <p style="margin:32px 0 0;font-size:12px;color:#5f6368;">
                @if ($copyFor)
                  Your copy of the email sent to {{ $copyFor }}. Its unsubscribe link is left out here, so nothing in this copy changes their emails.
                @elseif ($announcement)
                  You're getting this because you have a Heroes Profile API plan.
                @else
                  You're getting this because you turned on change emails for your Heroes Profile API account.
                  Choose which endpoints on your <a href="{{ url('/Api/Account#change-emails') }}" style="color:#5f6368;">account page</a>, or
                  <a href="{{ $unsubscribeUrl }}" style="color:#5f6368;">unsubscribe</a>.
                @endif
              </p>

              {{-- The admin's test copy: who gets what --}}
              @if ($adminInfo)
                <div style="margin:32px 0 0;padding:16px;background-color:#fff8e1;border:1px solid #e4b800;font-size:13px;color:#202124;">
                  <div style="font-weight:700;margin:0 0 8px;">Test copy — only you see this</div>
                  @foreach ($adminInfo as $line)
                    <div style="margin:0 0 4px;">{{ $line }}</div>
                  @endforeach
                </div>
              @endif
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
