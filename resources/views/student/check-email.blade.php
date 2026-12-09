@php
    $isExtension = $isExtension ?? false;
    $isUpdate = $isUpdate ?? false;
    $isResubmit = $isResubmit ?? false;
    $flowName = $isResubmit
        ? 'resubmission'
        : ($isUpdate ? 'early return update' : ($isExtension ? 'leave extension' : 'LOA'));
    $buttonLabel = $isResubmit
        ? 'Open resubmit form'
        : ($isUpdate ? 'Open update form' : ($isExtension ? 'Open extension form' : 'Open LOA form'));
@endphp
@extends('layouts.app')

@section('title', 'Check your email')

@section('content')
<x-page-shell eyebrow="Link sent" title="Check your email">
    <x-slot:lead>
        We sent a private {{ $flowName }} form link to <strong>{{ session('email') }}</strong>.
        Open that message and click <strong>{{ $buttonLabel }}</strong>. Use the button within 24 hours of receiving the email.
    </x-slot:lead>

    <div class="space-y-4 rounded-2xl border border-maroon-900/10 bg-white p-6 sm:p-8">
        <div>
            <p class="text-sm font-semibold text-maroon-900">What happens next</p>
            <p class="mt-1 text-base leading-relaxed text-maroon-800/80">
                Open that email today, complete the form, and wait for a confirmation with your control number.
            </p>
        </div>

        <p class="text-base leading-relaxed text-maroon-800/80">
            Check your inbox and spam folder. Look for an email from <strong>LeaveFlow</strong>.
        </p>

        <ul class="space-y-2 text-sm text-maroon-800/70">
            <li class="flex gap-2">
                <span class="mt-0.5 shrink-0 text-maroon-700">→</span>
                <span>Open the link <strong>on the same device or network</strong> where this system is accessible. If you requested from a campus computer, open the email on that same computer.</span>
            </li>
            <li class="flex gap-2">
                <span class="mt-0.5 shrink-0 text-maroon-700">→</span>
                <span>Do <strong>not</strong> forward the email — the link is private to you and will only work once.</span>
            </li>
            <li class="flex gap-2">
                <span class="mt-0.5 shrink-0 text-maroon-700">→</span>
                <span>If the button does not work, copy the full link from the email and paste it into your browser's address bar.</span>
            </li>
            <li class="flex gap-2">
                <span class="mt-0.5 shrink-0 text-maroon-700">→</span>
                <span>If the link says "invalid" or "expired", come back here and request a new one.</span>
            </li>
        </ul>

        <div class="border-t border-maroon-900/10 pt-4 flex flex-wrap items-center justify-between gap-4">
            @php
                $startOverRoute = 'student.identity';
                if ($isUpdate) {
                    $startOverRoute = 'student.update';
                } elseif ($isExtension) {
                    $startOverRoute = 'student.extend';
                }
            @endphp
            <a href="{{ route($startOverRoute) }}" class="text-sm font-semibold text-maroon-700 underline underline-offset-2">Request a new link</a>
            <a href="{{ route('home') }}" class="text-sm font-semibold text-maroon-700 hover:text-maroon-900">Back to home</a>
        </div>
    </div>
</x-page-shell>
@endsection
