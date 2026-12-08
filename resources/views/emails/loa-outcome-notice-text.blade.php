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
{{ $kindLabel }} — {{ $outcomeTitle }} | For Office Record

Control Number: {{ $loa->control_number }}

Dear {{ $recipient->name }},

This is an automated notice that a student's {{ strtolower($kindLabel) }} {{ $summaryLine }} No approval action is required from your office.

APPLICATION DETAILS
-------------------
Student     : {{ $loa->full_name }} ({{ $loa->student_id }})
Department  : {{ $loa->department?->name ?? '—' }}
Program/Year: {{ $loa->program?->code ?? '—' }}{{ $loa->year_level ? ' · ' . $loa->year_level : '' }}
Leave period: {{ $loa->start_date?->format('M j, Y') }} to {{ $loa->return_date?->format('M j, Y') }}
@if ($actedBy)
Processed by: {{ $actedBy }}
@endif
@if (filled($detailReason))
Reason      : {{ $detailReason }}
@endif

View the LOA record directly using this link:
{{ $recordUrl }}

LeaveFlow · EVSU Ormoc Campus
