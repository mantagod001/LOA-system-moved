@extends('layouts.staff')

@section('eyebrow', 'Registrar records')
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

    <div class="overflow-hidden rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-cream-50 text-xs uppercase tracking-wider text-maroon-900/55">
                    <tr>
                        <th class="px-5 py-3 font-semibold">Student ID</th>
                        <th class="px-5 py-3 font-semibold">Name</th>
                        <th class="px-5 py-3 font-semibold">Email</th>
                        <th class="px-5 py-3 font-semibold">Result</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($preview['rows'] as $row)
                        <tr class="border-t border-maroon-900/10">
                            <td class="px-5 py-3 font-medium text-maroon-950">{{ $row['student_id'] ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-950">{{ trim($row['first_name'].' '.$row['middle_name'].' '.$row['last_name']) ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/70">{{ $row['email'] ?: '—' }}</td>
                            <td class="px-5 py-3 text-maroon-900/70">{{ $row['note'] }}</td>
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
