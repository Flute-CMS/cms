{{-- E-mail clients strip <head> styles unevenly: every rule that matters is inline; the <style> block only carries dark-mode overrides and the mobile padding tweak. --}}
<!DOCTYPE html>
<html lang="{{ $locale }}" xmlns="http://www.w3.org/1999/xhtml">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="color-scheme" content="{{ $l['dark_mode'] ? 'light dark' : 'light' }}">
    <meta name="supported-color-schemes" content="{{ $l['dark_mode'] ? 'light dark' : 'light' }}">
    <title>{{ $subject }}</title>
    <style>
        body { margin: 0; padding: 0; width: 100% !important; -webkit-text-size-adjust: 100%; }
        img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
        @media only screen and (max-width: 620px) {
            .fl-card { padding: 24px 20px !important; }
            .fl-outer { padding: 16px 8px !important; }
        }
        @if ($l['dark_mode'])
        @media {{ $forceDark ? 'all' : '(prefers-color-scheme: dark)' }} {
            .fl-bg { background-color: #0f1115 !important; }
            .fl-card { background-color: #17191e !important; color: #e6e8eb !important; }
            .fl-muted { color: #9aa1ab !important; }
            .fl-brand { color: #e6e8eb !important; }
        }
        @endif
    </style>
</head>
<body class="fl-bg" style="margin:0;padding:0;background-color:{{ $l['background'] }};">
    @if ($preheader !== '')
        <div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:{{ $l['background'] }};">{{ $preheader }}&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;</div>
    @endif
    <table role="presentation" class="fl-bg" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:{{ $l['background'] }};">
        <tr>
            <td class="fl-outer" align="center" style="padding:32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;">
                    <tr>
                        <td align="center" style="padding:0 0 24px;">
                            <a href="{{ $siteUrl }}" target="_blank" style="text-decoration:none;">
                                @if ($logoUrl)
                                    <img src="{{ $logoUrl }}" alt="{{ $siteName }}" height="36" style="display:block;height:36px;width:auto;max-width:220px;">
                                @else
                                    <span class="fl-brand" style="font-family:{{ $l['font_stack'] }};font-size:20px;font-weight:700;color:{{ $l['text'] }};">{{ $siteName }}</span>
                                @endif
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td class="fl-card" style="background-color:{{ $l['surface'] }};border-radius:12px;padding:36px 40px;font-family:{{ $l['font_stack'] }};font-size:15px;line-height:1.6;color:{{ $l['text'] }};">
                            {!! $content !!}
                        </td>
                    </tr>
                    <tr>
                        <td class="fl-muted" align="center" style="padding:24px 16px 0;font-family:{{ $l['font_stack'] }};font-size:12px;line-height:1.6;color:#6b7280;">
                            @if ($socials !== [])
                                <p style="margin:0 0 8px;">
                                    @foreach ($socials as $social)
                                        <a href="{{ $social['url'] }}" target="_blank" style="color:{{ $l['accent'] }};text-decoration:none;">{{ $social['name'] }}</a>@if (!$loop->last)&nbsp;&middot;&nbsp;@endif
                                    @endforeach
                                </p>
                            @endif
                            <p style="margin:0;">{!! $footer !!}</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
