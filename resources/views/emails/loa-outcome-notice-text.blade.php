@php
    $kindLabel = $loa->isUpdate()
        ? 'Early Return Update'
        : ($loa->isExtension() ? 'Leave Extension Request' : 'Leave of Absence Request');
@endphp
{{ $kindLabel }} — Approved | For Office Record

Control Number: {{ $loa->control_number }}

Dear {{ $recipient->name }},

This is an automated notice that a student's {{ strtolower($kindLabel) }} has received final approval from the Campus Director. Please update your office records accordingly (no approval action is required from your office).

APPLICATION DETAILS
-------------------
Student       : {{ $loa->full_name }} ({{ $loa->student_id }})
Department    : {{ $loa->department?->name ?? '—' }}
Program/Year  : {{ $loa->program?->code ?? '—' }}{{ $loa->year_level ? ' · ' . $loa->year_level : '' }}
Leave period  : {{ $loa->start_date?->format('M j, Y') }} to {{ $loa->return_date?->format('M j, Y') }}
@if ($loa->campusDirectorActor?->name)
Final approval: {{ $loa->campusDirectorActor->name }}
@endif

View the LOA record directly using this link:
{{ $recordUrl }}

LeaveFlow · EVSU Ormoc Campus
