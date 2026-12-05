<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;background:#f3f8ef;color:#11291c;font-family:'Mona Sans',Arial,sans-serif">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f8ef">
        <tr>
            <td align="center" style="padding:24px 12px">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #d5e1cf">
                    <tr>
                        <td style="padding:16px 24px;background:#0a3d25;color:#ffffff;border-bottom:3px solid #f3b229;font-size:20px;font-weight:bold">Eventia</td>
                    </tr>
                    <tr>
                        <td style="padding:24px;font-size:16px;line-height:1.55">
                            <h1 style="margin:0 0 12px;font-size:25px;line-height:1.25">{{ $title }}</h1>
                            @if ($eventTitle)
                                <p style="margin:0 0 12px;font-weight:bold">{{ $eventTitle }}</p>
                            @endif
                            <p style="margin:0 0 20px">{{ $body }}</p>
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td bgcolor="#0e5d36" style="border-radius:6px">
                                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:12px 18px;color:#ffffff;font-weight:bold;text-decoration:underline">{{ $actionLabel }}</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:16px 0 0;font-size:14px;overflow-wrap:anywhere">
                                <a href="{{ $actionUrl }}" style="color:#0e5d36;text-decoration:underline">{{ $actionUrl }}</a>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 24px;border-top:1px solid #d5e1cf;color:#43584b;font-size:14px;line-height:1.5">You receive this because {{ $reason }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
