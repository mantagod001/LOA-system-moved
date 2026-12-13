<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>LOA Return Schedule Exceeded</title>
</head>
<body style="margin:0;padding:0;background-color:#f6ebe6;font-family:Arial,Helvetica,sans-serif;color:#2b070d;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f6ebe6;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;">
                    <tr>
                        <td style="background-color:#7f1d1d;padding:28px 32px;">
                            <p style="margin:0;font-size:12px;letter-spacing:0.16em;text-transform:uppercase;color:#fde68a;">EVSU Ormoc Campus · Official Notice</p>
                            <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;color:#fdf7f4;font-weight:700;">Expected Return Date Exceeded</h1>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:24px 32px 0;">
                            <p style="margin:0 0 6px;font-size:13px;color:#8a1c30;text-transform:uppercase;letter-spacing:0.1em;">Control Number</p>
                            <p style="margin:0;font-family:monospace;font-size:22px;font-weight:700;color:#4a0e18;letter-spacing:0.05em;">{{ $loa->control_number }}</p>
                        </td>
                    </tr>
                    <tr><td style="padding:20px 32px 0;"><hr style="border:none;border-top:1px solid #f6ebe6;"></td></tr>
                    <tr>
                        <td style="padding:20px 32px 32px;">
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.7;color:#2b070d;">Dear <strong>{{ $loa->full_name }}</strong>,</p>
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.7;color:#2b070d;">
                                Our records show that your approved Leave of Absence was scheduled to end on
                                <strong>{{ $loa->return_date?->format('F j, Y') }}</strong>
                                @if ($loa->daysOverdue() > 0)
                                    ({{ $loa->daysOverdue() }} day{{ $loa->daysOverdue() === 1 ? '' : 's' }} past your expected return date).
                                @endif
                            </p>
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.7;color:#2b070d;">
                                LeaveFlow has not yet recorded your return or enrollment. Please coordinate promptly with the
                                <strong>SASO Office</strong> and the <strong>Registrar</strong> to update your academic standing or request an extension if still eligible.
                            </p>
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 16px;">
                                <tr>
                                    <td style="border-radius:8px;background-color:#4a0e18;">
                                        <a href="{{ $statusUrl }}" style="display:inline-block;padding:12px 24px;font-size:14px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:8px;">Check LOA Status</a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0;font-size:13px;line-height:1.7;color:#4a0e18;">
                                You can view your current status anytime on Check LOA Status using your Control Number
                                (<span style="font-family:monospace;font-weight:700;">{{ $loa->control_number }}</span>), or visit
                                <a href="{{ $extendUrl }}" style="color:#6b1424;font-weight:600;">Extend leave</a> if you are applying for additional time within university limits.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td style="background-color:#fdf7f4;padding:16px 32px;border-top:1px solid #f6ebe6;">
                            <p style="margin:0;font-size:12px;color:#8a1c30;">LeaveFlow · Eastern Visayas State University — Ormoc Campus</p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
