@extends('layouts.app')

@section('title', 'Page Not Found — LeaveFlow')

@section('content')
<div class="mx-auto flex w-full max-w-2xl flex-1 items-center justify-center px-4 py-16 sm:px-6">
    <div class="w-full rounded-2xl border border-maroon-900/10 bg-white p-8 text-center shadow-sm sm:p-12">
        <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-maroon-50 text-maroon-700">
            <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
            </svg>
        </div>

        <h1 class="mt-5 text-2xl font-bold tracking-tight text-maroon-950 sm:text-3xl">Page Not Found</h1>
        <p class="mt-3 text-sm text-maroon-900/70 sm:text-base">
            {{ $exception->getMessage() ?: 'The page or application link you are looking for does not exist, has expired, or was entered incorrectly.' }}
        </p>

        <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
            @auth
                <a href="{{ route('staff.dashboard') }}"
                    class="rounded-xl bg-maroon-900 px-5 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-800">
                    Back to Dashboard
                </a>
            @else
                <a href="{{ route('home') }}"
                    class="rounded-xl bg-maroon-900 px-5 py-2.5 text-sm font-semibold text-cream-50 hover:bg-maroon-800">
                    Return to Home
                </a>
            @endauth
        </div>
    </div>
</div>
@endsection
