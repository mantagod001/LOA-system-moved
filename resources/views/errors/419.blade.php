@extends('layouts.app')

@section('title', 'Session Expired — LeaveFlow')

@section('content')
<div class="mx-auto flex w-full max-w-2xl flex-1 items-center justify-center px-4 py-16 sm:px-6">
    <div class="w-full rounded-2xl border border-maroon-900/10 bg-white p-8 text-center shadow-sm sm:p-12">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-50 text-amber-700">
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
        </div>

        <h1 class="mt-5 text-2xl font-bold tracking-tight text-maroon-950 sm:text-3xl">Session Expired</h1>
        <p class="mt-3 text-sm text-maroon-900/70 sm:text-base">
            Your form session or security token expired after a period of inactivity. Please refresh the page or return home to continue.
        </p>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            <button type="button" onclick="window.location.reload()"
                class="rounded-xl bg-maroon-900 px-5 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-800">
                Refresh Page
            </button>
            <a href="{{ route('home') }}"
                class="rounded-xl border border-maroon-900/20 bg-white px-5 py-2.5 text-sm font-semibold text-maroon-900 hover:bg-cream-100">
                Return to Home
            </a>
        </div>
    </div>
</div>
@endsection
