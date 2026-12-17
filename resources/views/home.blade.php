@extends('layouts.app')

@section('title', 'Home')

@php
    $faq = [
        ['group' => 'Requesting', 'question' => 'How do I request a leave?', 'keywords' => ['request', 'apply', 'new leave', 'start', 'steps'], 'answer' => 'Students do not create an account. Choose Request LOA and enter your Student ID, First name, and Last name. Once matched against the SASO official student list, enter any active email to receive a 6-digit verification code (valid for 10 minutes). After verifying the code, we email a private form link valid for 24 hours. Complete the form and submit to receive your Control Number.'],
        ['group' => 'Requesting', 'question' => 'Which email can I use?', 'keywords' => ['email', 'gmail', 'yahoo', 'outlook', 'evsu'], 'answer' => 'You can use any active email address (Gmail, Yahoo, Outlook, or EVSU email) to receive your verification code and form link. Your Student ID and name must match the SASO official student directory first.'],
        ['group' => 'Requesting', 'question' => 'Why is my name already filled in?', 'keywords' => ['filled', 'prefill', 'student number', 'student id', 'name', 'whitelist', 'directory'], 'answer' => 'Your student number, name, and program details prefill from the SASO student directory once your record is verified. If your record is not listed yet, please consult SASO.'],
        ['group' => 'Requesting', 'question' => 'How long can a leave of absence last?', 'keywords' => ['how long', 'duration', 'months', '12 months', 'limit', 'minimum', 'maximum', '1 month', 'one year'], 'answer' => 'The minimum Leave of Absence duration is 1 month. Across your degree, total approved LOA time (including your initial leave, extensions, and any future leaves) cannot exceed 12 months (1 academic year).'],
        ['group' => 'Requesting', 'question' => 'What documents can I attach?', 'keywords' => ['document', 'documents', 'attach', 'attachment', 'medical', 'requirements', 'upload', 'file', 'category'], 'answer' => 'Supporting documents are optional. You can upload up to 10 files (PDF, JPG, JPEG, PNG, or WEBP, up to 5 MB each) and choose a document type for each file: medical certificate, valid ID, parent/guardian consent, barangay certificate, affidavit, transcript/grades, or other supporting document.'],
        ['group' => 'Requesting', 'question' => 'I did not get the code', 'keywords' => ['did not get', 'no code', 'spam', 'verification code', 'otp', 'code'], 'answer' => 'Check your inbox and spam/junk folder for the 6-digit code (valid for 10 minutes). If it expired or you entered the wrong email, return to Request LOA, Extend leave, or Update leave to request a new code.'],
        ['group' => 'Requesting', 'question' => 'My link expired. What now?', 'keywords' => ['expired', 'link expired', 'invalid link', '24 hours'], 'answer' => 'Private form links expire 24 hours after they are sent (verification codes last 10 minutes). Go back to Request LOA, Extend leave, or Update leave and verify again to receive a fresh link.'],
        ['group' => 'While it is reviewed', 'question' => 'Who approves a new leave?', 'keywords' => ['approve', 'approval', 'program coordinator', 'department head', 'saso', 'campus director', 'who approves', 'stages', 'pipeline'], 'answer' => 'All new leaves, extensions, and early return updates are reviewed sequentially by your Department Head, then SASO, then the Campus Director (Teacher Education requests start with the assigned Program Coordinator before Department Head). You receive email updates at each stage. Registrar and Guidance view and update records after approval; they do not approve or reject requests.'],
        ['group' => 'While it is reviewed', 'question' => 'How do I check my status?', 'keywords' => ['check status', 'check my status', 'where is my application', 'track my leave', 'status'], 'answer' => 'Choose Check LOA Status on the home page and enter the Control Number from your submission email. No student login is needed.'],
        ['group' => 'While it is reviewed', 'question' => 'Where is my control number?', 'keywords' => ['control number', 'where is my control', 'lost my number'], 'answer' => 'Your Control Number appears on the submission confirmation page and in your confirmation email. After approval, it also appears on your official LOA PDF.'],
        ['group' => 'While it is reviewed', 'question' => 'Can I change it after I submit?', 'keywords' => ['edit', 'change after', 'locked', 'already submitted'], 'answer' => 'Submitted applications cannot be edited. You can only edit an application if an office rejects it (using the resubmit link in that email), or modify an approved leave using Extend leave or Update leave.'],
        ['group' => 'If it is not approved', 'question' => 'What if my leave is not approved?', 'keywords' => ['rejected', 'not approved', 'why was i rejected', 'rejection'], 'answer' => 'You receive an email explaining the reason for non-approval. When you resubmit, your application goes back to the office that rejected it while keeping prior approvals, and keeps the same Control Number with a revision tag.'],
        ['group' => 'If it is not approved', 'question' => 'How do I resubmit?', 'keywords' => ['resubmit', 'submit again', 'fix my application', '7 days'], 'answer' => 'Open the non-approval email and click Resubmit My LOA Application. Update the requested details and submit within 7 days (the link works once). Existing files stay attached and you can add new ones. If the link expired, contact your Department Head or SASO.'],
        ['group' => 'After it is approved', 'question' => 'What happens after approval?', 'keywords' => ['after approval', 'what happens after', 'official pdf', 'guidance', 'registrar'], 'answer' => 'You receive an email with your official signed LOA PDF. Keep your Control Number. Registrar and Guidance update their office records; they do not approve the leave. Enrolling when you return is still done directly at the Registrar.'],
        ['group' => 'After it is approved', 'question' => 'How do I extend or update a leave?', 'keywords' => ['extend', 'extension', 'update', 'update leave', 'early return', 'more time', 'earlier', 'shorten'], 'answer' => 'Choose Extend leave to add more time (minimum 1 month, within your 12-month total cap from the original start date), or Update leave to return earlier (available while active, not overdue, and longer than 1 month, keeping at least 1 month total). On both pages, enter your Student ID—your verified leave email auto-fills and locks—and only one active extension/update request is allowed at a time.'],
        ['group' => 'After it is approved', 'question' => 'Will I be reminded before my leave ends?', 'keywords' => ['remind', 'reminder', 'seven days', 'leave ends', 'before my leave', 'almost done', 'return date'], 'answer' => 'Seven days before your declared return date, LeaveFlow sends one reminder email (unless you have already been marked returned, did not enroll, or have an approved extension). Enroll at the Registrar when returning, or file Extend leave before your return date if you need more time.'],
        ['group' => 'After it is approved', 'question' => 'How do I get my Certificate of Return?', 'keywords' => ['certificate', 'certificate of return', 'cor', 'return pdf', 'download certificate'], 'answer' => 'Once staff mark your leave as Returned in LeaveFlow, open Check LOA Status with your Control Number. A Download Certificate of Return (PDF) button appears right on your status card.'],
        ['group' => 'After it is approved', 'question' => 'What if I come back or do not enroll?', 'keywords' => ['come back', 'returned', 'enroll', 'did not', 'overdue', 'exceeded', 'reapply', 'new loa', 'again'], 'answer' => 'LeaveFlow does not track SIS enrollment automatically. After your return date, staff record Returned (unlocking your Certificate of Return PDF) or Did not enroll for that term. Until recorded, a past-due approved leave shows as Exceeded leave. Once marked Returned, you can request another leave later if at least 1 month remains of your 12-month allowance.'],
        ['group' => 'After it is approved', 'question' => 'What does discontinued mean?', 'keywords' => ['discontinue', 'discontinued', 'withdrawn', 'cancelled'], 'answer' => 'Staff can mark an active leave as discontinued or withdrawn. You receive an email notification and can confirm the status in Check LOA Status. Contact SASO or your Department Head if this was recorded in error.'],
    ];
@endphp

@section('content')
<section class="hero-panel flex min-h-[calc(100vh-4.25rem)] items-center text-maroon-950">
    <div class="mx-auto grid w-full max-w-7xl gap-12 px-4 py-16 sm:px-8 lg:grid-cols-2 lg:items-center lg:gap-16 lg:px-10 lg:py-24">
        <div>
            <p class="text-sm font-semibold uppercase tracking-[0.22em] text-maroon-700">EVSU Ormoc Campus</p>
            <h1 class="mt-4 max-w-3xl text-4xl font-semibold leading-tight text-maroon-900 sm:text-5xl lg:text-6xl">Leave of Absence, without the paper trail.</h1>
            <p class="mt-6 max-w-2xl text-lg leading-relaxed text-maroon-800/80 lg:text-xl">
                LeaveFlow is the campus LOA system for students who need an official leave. Request online,
                verify your student record and email, then track your application with a Control Number.
            </p>
            <div class="mt-10 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                @guest
                    <a href="{{ route('student.identity') }}" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-6 py-3.5 text-center text-base font-semibold text-cream-50 hover:bg-maroon-700">
                        Request LOA
                    </a>
                    <a href="{{ route('student.extend') }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-800/20 bg-white px-6 py-3.5 text-center text-base font-semibold text-maroon-900 hover:bg-cream-100">
                        Extend leave
                    </a>
                    <a href="{{ route('student.update') }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-800/20 bg-white px-6 py-3.5 text-center text-base font-semibold text-maroon-900 hover:bg-cream-100">
                        Update leave
                    </a>
                    <a href="{{ route('student.status') }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-800/20 bg-white px-6 py-3.5 text-center text-base font-semibold text-maroon-900 hover:bg-cream-100">
                        Check LOA Status
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl border border-maroon-800/20 bg-white px-6 py-3.5 text-center text-base font-semibold text-maroon-900 hover:bg-cream-100">
                        Staff login
                    </a>
                @else
                    <a href="{{ route('staff.dashboard') }}" class="inline-flex items-center justify-center rounded-xl bg-maroon-800 px-6 py-3.5 text-center text-base font-semibold text-cream-50 hover:bg-maroon-700">
                        Go to Dashboard
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="inline-flex">
                        @csrf
                        <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-maroon-800/20 bg-white px-6 py-3.5 text-center text-base font-semibold text-maroon-900 hover:bg-cream-100">
                            Log out
                        </button>
                    </form>
                @endguest
            </div>
            @guest
                <p class="mt-5 text-sm text-maroon-800/70">Students do not create an account. Staff (Program Coordinator, Department Head, SASO, Campus Director, Registrar, Guidance) sign in here.</p>
            @else
                <p class="mt-5 text-sm text-maroon-800/70">Signed in as <strong>{{ auth()->user()->name }}</strong> &middot; {{ auth()->user()->role->label() }}.</p>
            @endguest
        </div>

        <div class="rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8 lg:p-10">
            <p class="text-base font-semibold text-maroon-800">How a student request works</p>
            <ol class="mt-6 space-y-5 text-base leading-relaxed text-maroon-800/80 lg:text-lg">
                <li class="flex gap-4">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-maroon-800 text-sm font-bold text-cream-50">1</span>
                    <span>For a new leave, verify your Student ID and name against the SASO list, then enter your active email. To extend or update a leave, use your Student ID and verified leave email.</span>
                </li>
                <li class="flex gap-4">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-maroon-800 text-sm font-bold text-cream-50">2</span>
                    <span>We send a 6-digit verification code to that email, followed by your private form link.</span>
                </li>
                <li class="flex gap-4">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-maroon-800 text-sm font-bold text-cream-50">3</span>
                    <span>Fill in your student information and leave details on EVSU-SASO-F-040. You receive a Control Number upon submission.</span>
                </li>
                <li class="flex gap-4">
                    <span class="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-maroon-800 text-sm font-bold text-cream-50">4</span>
                    <span>Department Head, SASO, then Campus Director review all leaves, extensions, and early return updates in sequence (Education starts with Program Coordinator).</span>
                </li>
            </ol>
        </div>
    </div>
</section>

<section id="about" class="mx-auto max-w-7xl px-4 py-16 sm:px-8 lg:px-10 lg:py-24">
    <div class="max-w-3xl">
        <h2 class="text-3xl font-semibold text-maroon-900 lg:text-4xl">Built for EVSU Ormoc’s LOA process</h2>
        <p class="mt-4 text-base leading-relaxed text-maroon-800/80 lg:text-lg">
            The current paper route is slow when a student cannot come to campus. LeaveFlow keeps the same offices
            in sequence, stores supporting files, and logs every approval with name and date.
        </p>
    </div>

    <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ([
            ['Public request', 'No student account needed. Verify your Student ID and name against the SASO list, then confirm any active email via a 6-digit code.'],
            ['Control Number', 'Each application gets an ID such as EVSU-OC-LOA-2026-0001 for tracking and the PDF.'],
            ['Multi-level review', 'All leaves, extensions, and early return updates: Department Head → SASO → Campus Director (Education starts with Program Coordinator).'],
            ['Registrar & Guidance', 'After Campus Director approval, Registrar and Guidance update office records. They do not approve the leave.'],
            ['Return follow-up', 'Seven days before your return date, you receive a reminder email. Enroll at the Registrar, or file Extend leave / Update leave beforehand. Once marked Returned, download your Certificate of Return PDF from Check LOA Status.'],
            ['Staff workspace', 'Employees are invited by the System Administrator to access their office queue.'],
        ] as $card)
            <article class="rounded-2xl border border-maroon-900/10 bg-white p-6 lg:p-7">
                <h3 class="text-lg font-semibold text-maroon-900">{{ $card[0] }}</h3>
                <p class="mt-3 text-base leading-relaxed text-maroon-800/75">{{ $card[1] }}</p>
            </article>
        @endforeach
    </div>
</section>

@guest
<div class="fixed bottom-4 right-4 z-50 flex flex-col items-end gap-3">
    <section id="faq-chat" class="hidden w-[min(100vw-2rem,24rem)] overflow-hidden rounded-2xl border border-maroon-900/10 bg-white shadow-xl" aria-label="Student LOA help">
        <div class="bg-maroon-900 px-4 py-3 text-cream-50">
            <p class="text-sm font-semibold">Student help</p>
            <p class="text-xs text-cream-100/80">How a leave works, from request to return</p>
        </div>
        <div id="faq-chat-log" class="max-h-80 space-y-3 overflow-y-auto px-4 py-4 text-sm"></div>
        <div class="border-t border-maroon-900/10 px-4 py-3">
            <label for="faq-chat-list" class="mb-1 block text-xs font-semibold text-maroon-800">Choose a question</label>
            <select id="faq-chat-list" class="w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm outline-none ring-maroon-700 focus:ring-2">
                <option value="">Choose a question</option>
            </select>
        </div>
        <form id="faq-chat-form" class="flex gap-2 border-t border-maroon-900/10 px-4 py-3">
            <label for="faq-chat-input" class="sr-only">Ask a question</label>
            <input id="faq-chat-input" type="text" maxlength="200" placeholder="Ask about your leave" class="min-w-0 flex-1 rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm outline-none ring-maroon-700 focus:ring-2">
            <button type="submit" class="rounded-xl bg-maroon-800 px-3 py-2 text-sm font-semibold text-cream-50 hover:bg-maroon-700">Ask</button>
        </form>
    </section>
    <button type="button" id="faq-chat-toggle" class="rounded-full bg-maroon-800 px-5 py-3 text-sm font-semibold text-cream-50 shadow-lg hover:bg-maroon-700" aria-expanded="false" aria-controls="faq-chat">
        Ask about LOA
    </button>
</div>
<script type="application/json" id="faq-chat-data">@json($faq)</script>
<script src="{{ asset('js/faq-chat.js') }}?v={{ filemtime(public_path('js/faq-chat.js')) }}"></script>
@endguest
@endsection
