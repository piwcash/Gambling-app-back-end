<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $subjectText }}</title>
</head>
<body style="margin:0;padding:0;background:#05080c;font-family:Arial,Helvetica,sans-serif;color:#f7f7f7;">
    <div style="display:none;max-height:0;overflow:hidden;color:#05080c;">
        {{ $subjectText }}
    </div>

    <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="background:#05080c;padding:32px 12px;">
        <tr>
            <td align="center">
                <table width="100%" cellpadding="0" cellspacing="0" role="presentation" style="max-width:620px;background:#101417;border:1px solid #292f35;border-radius:18px;overflow:hidden;">
                    <tr>
                        <td style="background:#15191e;padding:28px 28px 22px;border-bottom:1px solid #2a3036;">
                            <table width="100%" cellpadding="0" cellspacing="0" role="presentation">
                                <tr>
                                    <td style="width:58px;vertical-align:middle;">
                                        <div style="width:48px;height:48px;border-radius:14px;background:#0b0f12;border:1px solid #343b42;text-align:center;line-height:48px;">
                                            <span style="display:inline-block;width:24px;height:24px;background:#35ff67;border-radius:6px;vertical-align:middle;box-shadow:0 0 18px rgba(53,255,103,0.45);"></span>
                                        </div>
                                    </td>
                                    <td style="vertical-align:middle;">
                                        <div style="font-size:20px;font-weight:700;color:#ffffff;line-height:1.2;">{{ config('app.name') }}</div>
                                        <div style="font-size:12px;color:#ff3038;letter-spacing:2px;text-transform:uppercase;margin-top:5px;">Support Reply</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:30px 28px;">
                            <div style="font-size:24px;font-weight:700;color:#ffffff;line-height:1.3;margin-bottom:14px;">
                                {{ $subjectText }}
                            </div>

                            <div style="background:#0b0f12;border:1px solid #262d33;border-radius:14px;padding:22px;color:#d8dbe0;font-size:15px;line-height:1.7;">
                                <p style="margin:0 0 16px;color:#ffffff;">Hello,</p>
                                <div>{!! nl2br(e($bodyText)) !!}</div>
                            </div>

                            <div style="margin-top:24px;padding:18px;border-left:4px solid #ff1a22;background:#141014;border-radius:10px;color:#aeb4bc;font-size:13px;line-height:1.6;">
                                This message was sent by the {{ config('app.name') }} support team in response to your contact request.
                            </div>

                            <p style="margin:26px 0 0;color:#ffffff;font-size:15px;line-height:1.6;">
                                Regards,<br>
                                <strong style="color:#ff3038;">{{ config('app.name') }} Team</strong>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:18px 28px;background:#0b0f12;border-top:1px solid #22282e;color:#777f88;font-size:12px;text-align:center;">
                            Keep voting, keep winning.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
