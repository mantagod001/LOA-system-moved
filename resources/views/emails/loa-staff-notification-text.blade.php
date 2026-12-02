@php
    $kindLabel = $loa->isUpdate()
        ? 'Early Return Update'
        : ($loa->isExtension() ? 'Leave Extension Request' : 'New Leave of Absence Request');
@endphp
{{ $kindLabel }} — Action Required | EVSU Ormoc Campus

Control Number: {{ $loa->control_number }}

Dear {{ $recipient->name }},

A student has submitted a {{ strtolower($kindLabel) }} that is awaiting your review at the {{ $loa->currentStageLabel() }} stage.

APPLICATION DETAILS
-------------------
Student     : {{ $loa->full_name }} ({{ $loa->student_id }})
Department  : {{ $loa->department?->name ?? '—' }}
Program/Year: {{ $loa->program?->code ?? '—' }}{{ $loa->year_level ? ' · ' . $loa->year_level : '' }}
Leave period: {{ $loa->start_date?->format('M j, Y') }} to {{ $loa->return_date?->format('M j, Y') }}

Open the LOA request directly using this link:
{{ $reviewUrl }}

LeaveFlow · EVSU Ormoc Campus
