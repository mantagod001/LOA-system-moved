@extends('layouts.staff')

@section('eyebrow', 'SASO records')
@section('title', 'Preview student list')

@section('content')
    <div class="mb-6 rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <div class="border-b border-maroon-900/10 px-5 py-4">
            <p class="text-sm font-semibold text-maroon-950">{{ $preview['name'] }}</p>
            <p class="mt-2 text-sm text-maroon-900/70">
                {{ $preview['added'] }} will be added, {{ $preview['updated'] }} will be updated, {{ $preview['skipped'] }} will be skipped.
                Nothing is saved until you confirm.
            </p>
        </div>
        <div class="flex flex-wrap gap-3 px-5 py-4">
            <form method="POST" action="{{ route('staff.students.store') }}">
                @csrf
                <input type="hidden" name="preview_token" value="{{ $preview['token'] }}">
                <button type="submit" class="rounded-lg bg-maroon-800 px-4 py-2.5 text-sm font-semibold text-cream-50 shadow-sm hover:bg-maroon-700">
                    Save this list
                </button>
            </form>
            <a href="{{ route('staff.students.index') }}" class="rounded-lg border border-maroon-900/15 bg-white px-4 py-2.5 text-sm font-medium text-maroon-800 hover:bg-cream-100">Cancel</a>
        </div>
    </div>

    @php
        $hasEmails = collect($preview['rows'])->contains(fn ($r) => filled($r['email'] ?? null));
    @endphp

    <div class="overflow-hidden rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-cream-50 text-xs uppercase tracking-wider text-maroon-900/55">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Student ID</th>
                        <th class="px-5 py-3 font-semibold">Student Name</th>
                        <th class="px-5 py-3 font-semibold">Gender</th>
                        <th class="px-5 py-3 font-semibold">Program</th>
                        @if ($hasEmails)
                            <th class="px-5 py-3 font-semibold">Email</th>
                        @endif
                        <th class="px-5 py-3 font-semibold">Status / Result</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($preview['rows'] as $row)
                        <tr class="border-t border-maroon-900/10 hover:bg-cream-50/50">
                            <td class="px-5 py-3 font-mono font-medium text-maroon-950">{{ $row['student_id'] ?: '—' }}</td>
                            <td class="px-5 py-3 font-medium text-maroon-950">
                                @if (filled($row['last_name']))
                                    {{ \App\Support\PersonName::formatLastFirst($row['first_name'], $row['middle_name'], $row['last_name']) }}
                                @else
                                    {{ \App\Support\PersonName::compose($row['first_name'], $row['middle_name'], $row['last_name']) ?: '—' }}
                                @endif
                            </td>
                            <td class="px-5 py-3 text-maroon-900/70">{{ $row['gender'] ?: '—' }}</td>
                            <td class="px-5 py-3 font-medium text-maroon-900/80">{{ $row['program'] ?: '—' }}</td>
                            @if ($hasEmails)
                                <td class="px-5 py-3 text-xs text-maroon-900/70">{{ $row['email'] ?: '—' }}</td>
                            @endif
                            <td class="px-5 py-3">
                                @if ($row['result'] === 'new')
                                    <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                                        {{ $row['note'] }}
                                    </span>
                                @elseif ($row['result'] === 'update')
                                    <span class="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2.5 py-0.5 text-xs font-semibold text-blue-800">
                                        {{ $row['note'] }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                        {{ $row['note'] }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($preview['row_count'] > count($preview['rows']))
            <p class="border-t border-maroon-900/10 px-5 py-3 text-sm text-maroon-900/60">
                Showing the first {{ count($preview['rows']) }} of {{ $preview['row_count'] }} rows.
            </p>
        @endif
    </div>
@endsection
