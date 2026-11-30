@extends('layouts.app')

@section('title', 'Access Restricted — LeaveFlow')

@section('content')
<div class="mx-auto flex w-full max-w-2xl flex-1 items-center justify-center px-4 py-16 sm:px-6">
    <div class="w-full rounded-2xl border border-maroon-900/10 bg-white p-8 text-center shadow-sm sm:p-12">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-amber-50 text-amber-700">
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
            </svg>
        </div>

        <h1 class="mt-5 text-2xl font-bold tracking-tight text-maroon-950 sm:text-3xl">Access Restricted</h1>
        <p class="mt-3 text-sm text-maroon-900/70 sm:text-base">
            {{ $exception->getMessage() ?: 'You do not have permission to view this page or department record.' }}
        </p>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            @auth
                <a href="{{ route('staff.pipeline') }}"
                    class="rounded-xl bg-maroon-900 px-5 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-800">
                    Go to Pipeline
                </a>
                <a href="{{ route('staff.dashboard') }}"
                    class="rounded-xl border border-maroon-900/20 bg-white px-5 py-2.5 text-sm font-semibold text-maroon-900 hover:bg-cream-100">
                    Back to Dashboard
                </a>
            @else
                <a href="{{ route('home') }}"
                    class="rounded-xl bg-maroon-900 px-5 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-800">
                    Back to Home
                </a>
            @endauth
        </div>
    </div>
</div>
@endsection
