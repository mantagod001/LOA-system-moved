Notice: LOA Expected Return Date Exceeded — EVSU Ormoc Campus

Control Number: {{ $loa->control_number }}

Dear {{ $loa->full_name }},

Our records show that your approved Leave of Absence was scheduled to end on {{ $loa->return_date?->format('F j, Y') }}@if ($loa->daysOverdue() > 0) ({{ $loa->daysOverdue() }} day{{ $loa->daysOverdue() === 1 ? '' : 's' }} past your expected return date)@endif.

LeaveFlow has not yet recorded your return or enrollment. Please coordinate promptly with the SASO Office and the Registrar to update your academic standing or request an extension if still eligible.

Check your LOA status using your Control Number:
{{ $statusUrl }}

Request an extension (if still eligible within university limits):
{{ $extendUrl }}

LeaveFlow · Eastern Visayas State University — Ormoc Campus
