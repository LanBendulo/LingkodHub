{{-- The look of every LingkodHub email (App\Mail\BrandedMail). Tables and inline styles, because email apps ignore most CSS. --}}
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f5f9;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $lines[0] ?? $heading }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f1f5f9;">
  <tr>
    <td align="center" style="padding:32px 16px;">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;font-family:'Inter','Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
        <tr>
          <td style="padding:0 4px 20px;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
              <tr>
                @isset($message)
                  <td style="padding-right:10px;vertical-align:middle;">
                    <img src="{{ $message->embed(resource_path('email/logo-mark.png')) }}" width="36" height="36" alt="" style="display:block;border:0;">
                  </td>
                @endisset
                <td style="vertical-align:middle;font-size:21px;font-weight:800;letter-spacing:-0.02em;color:#0f172a;">
                  Lingkod<span style="color:#2563eb;">Hub</span>
                </td>
              </tr>
            </table>
          </td>
        </tr>
        <tr>
          <td style="background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;padding:32px;">
            <h1 style="margin:0 0 16px;font-size:21px;line-height:1.35;font-weight:700;color:#0f172a;">{{ $heading }}</h1>
            @if ($greeting)
              <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#334155;">{{ $greeting }}</p>
            @endif
            @foreach ($lines as $line)
              <p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#334155;">{{ $line }}</p>
            @endforeach
            @if ($action)
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:22px 0 8px;">
                <tr>
                  <td style="border-radius:10px;background:#2563eb;">
                    <a href="{{ $action['url'] }}" target="_blank" style="display:inline-block;padding:13px 24px;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;">{{ $action['label'] }}</a>
                  </td>
                </tr>
              </table>
              <p style="margin:12px 0 0;font-size:12px;line-height:1.5;color:#64748b;">
                If the button doesn't work, copy this link into your browser:<br>
                <a href="{{ $action['url'] }}" style="color:#2563eb;word-break:break-all;">{{ $action['url'] }}</a>
              </p>
            @endif
            @if ($notes)
              <div style="margin-top:20px;padding-top:16px;border-top:1px solid #e2e8f0;">
                @foreach ($notes as $note)
                  <p style="margin:0 0 8px;font-size:13px;line-height:1.55;color:#64748b;">{{ $note }}</p>
                @endforeach
              </div>
            @endif
          </td>
        </tr>
        <tr>
          <td style="padding:20px 8px 0;font-size:12px;line-height:1.6;color:#64748b;text-align:center;">
            LingkodHub · Home services in Davao City
            @if ($settingsUrl)
              <br>You get these emails because email notifications are on for your account.
              <a href="{{ $settingsUrl }}" style="color:#2563eb;">Turn them off</a>
            @endif
          </td>
        </tr>
      </table>
    </td>
  </tr>
</table>
</body>
</html>
