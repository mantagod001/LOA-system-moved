@php
    $kindLabel = $loa->isUpdate()
        ? 'Early Return Update'
        : ($loa->isExtension() ? 'Leave Extension Request' : 'Leave of Absence Request');

    $outcomeTitle = match ($outcome) {
        'approved'     => 'Approved',
        'rejected'     => 'Not Approved',
        'discontinued' => 'Discontinued',
        default        => ucfirst($outcome),
    };

    $badgeStyle = match ($outcome) {
        'approved'     => 'background-color:#ecfdf5;color:#065f46;border:1px solid #a7f3d0;',
        'rejected'     => 'background-color:#fef2f2;color:#991b1b;border:1px solid #fecaca;',
        default        => 'background-color:#f3f4f6;color:#374151;border:1px solid #d1d5db;',
    };

    $summaryLine = match ($outcome) {
        'approved'     => 'has received final approval from the Campus Director. Please update your office records accordingly.',
        'rejected'     => 'was not approved during review. This notice is sent for your office records.',
        'discontinued' => 'has been marked as discontinued / withdrawn. Please update your office records accordingly.',
        default        => 'has been updated. Please check your office records.',
    };

    $detailReason = match ($outcome) {
        'rejected'     => $loa->rejection_reason,
        'discontinued' => $loa->discontinuation_reason,
        default        => null,
    };

    $actedBy = match ($outcome) {
        'approved'     => $loa->campusDirectorActor?->name,
        'rejected'     => $loa->rejectedByActor?->name,
        'discontinued' => $loa->discontinuedByActor?->name,
        default        => null,
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $kindLabel }} {{ $outcomeTitle }} — LeaveFlow</title>
</head>
<body style="margin:0;padding:0;background-color:#f6ebe6;font-family:Arial,Helvetica,sans-serif;color:#2b070d;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#f6ebe6;padding:32px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:560px;background-color:#ffffff;border-radius:16px;overflow:hidden;">

                    {{-- Header --}}
                    <tr>
                        <td style="background-color:#4a0e18;padding:28px 32px;">
                            <p style="margin:0;font-size:12px;letter-spacing:0.16em;text-transform:uppercase;color:#d4b36a;">EVSU Ormoc Campus · For Office Record</p>
                            <h1 style="margin:8px 0 0;font-size:22px;line-height:1.3;color:#fdf7f4;font-weight:700;">{{ $kindLabel }} — {{ $outcomeTitle }}</h1>
                        </td>
                    </tr>

                    {{-- Control number & status --}}
                    <tr>
                        <td style="padding:24px 32px 0;">
                            <p style="margin:0 0 6px;font-size:13px;color:#8a1c30;text-transform:uppercase;letter-spacing:0.1em;">Control Number</p>
                            <p style="margin:0 0 10px;font-family:monospace;font-size:22px;font-weight:700;color:#4a0e18;letter-spacing:0.05em;">{{ $loa->control_number }}</p>
                            <span style="display:inline-block;padding:4px 12px;border-radius:999px;font-size:12px;font-weight:700;{{ $badgeStyle }}">{{ $outcomeTitle }}</span>
                        </td>
                    </tr>

                    {{-- Divider --}}
                    <tr><td style="padding:20px 32px 0;"><hr style="border:none;border-top:1px solid #f6ebe6;"></td></tr>

                    {{-- Message --}}
                    <tr>
                        <td style="padding:20px 32px 0;">
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.7;color:#2b070d;">
                                Dear <strong>{{ $recipient->name }}</strong>,
                            </p>
                            <p style="margin:0 0 16px;font-size:15px;line-height:1.7;color:#2b070d;">
                                This is an automated notice that a student’s <strong>{{ strtolower($kindLabel) }}</strong> {{ $summaryLine }} No approval action is required from your office.
                            </p>
                        </td>
                    </tr>

                    {{-- Application details --}}
                    <tr>
                        <td style="padding:0 32px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#fdf7f4;border-radius:8px;padding:16px 20px;">
                                <tr>
                                    <td style="padding:4px 0;font-size:13px;color:#8a1c30;width:38%;vertical-align:top;">Student</td>
                                    <td style="padding:4px 0;font-size:13px;color:#2b070d;font-weight:600;">{{ $loa->full_name }} ({{ $loa->student_id }})</td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 0;font-size:13px;color:#8a1c30;vertical-align:top;">Department</td>
                                    <td style="padding:4px 0;font-size:13px;color:#2b070d;font-weight:600;">{{ $loa->department?->name ?? '—' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 0;font-size:13px;color:#8a1c30;vertical-align:top;">Program / Year</td>
                                    <td style="padding:4px 0;font-size:13px;color:#2b070d;font-weight:600;">{{ $loa->program?->code ?? '—' }}{{ $loa->year_level ? ' · ' . $loa->year_level : '' }}</td>
                                </tr>
                                <tr>
                                    <td style="padding:4px 0;font-size:13px;color:#8a1c30;vertical-align:top;">Leave period</td>
                                    <td style="padding:4px 0;font-size:13px;color:#2b070d;font-weight:600;">
                                        {{ $loa->start_date?->format('M j, Y') }} — {{ $loa->return_date?->format('M j, Y') }}
                                    </td>
                                </tr>
                                @if ($actedBy)
                                    <tr>
                                        <td style="padding:4px 0;font-size:13px;color:#8a1c30;vertical-align:top;">Processed by</td>
                                        <td style="padding:4px 0;font-size:13px;color:#2b070d;font-weight:600;">{{ $actedBy }}</td>
                                    </tr>
                                @endif
                                @if (filled($detailReason))
                                    <tr>
                                        <td style="padding:4px 0;font-size:13px;color:#8a1c30;vertical-align:top;">Reason</td>
                                        <td style="padding:4px 0;font-size:13px;color:#2b070d;">{{ $detailReason }}</td>
                                    </tr>
                                @endif
                            </table>
                        </td>
                    </tr>

                    {{-- Direct link CTA --}}
                    <tr>
                        <td style="padding:24px 32px 0;">
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin:0 0 16px;">
                                <tr>
                                    <td align="center" bgcolor="#6b1424" style="border-radius:10px;">
                                        <a href="{{ $recordUrl }}" target="_blank" style="display:inline-block;padding:13px 24px;font-size:14px;font-weight:700;color:#fdf7f4;text-decoration:none;">
                                            View LOA Record
                                        </a>
                                    </td>
                                </tr>
                            </table>
                            <p style="margin:0 0 8px;font-size:12px;line-height:1.6;color:#8a1c30;">
                                If the button does not open, click or copy this direct link into your browser:
                            </p>
                            <p style="margin:0 0 24px;font-size:12px;word-break:break-all;color:#6b1424;">
                                <a href="{{ $recordUrl }}" style="color:#6b1424;text-decoration:underline;">{{ $recordUrl }}</a>
                            </p>
                        </td>
                    </tr>

                    {{-- Footer --}}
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
