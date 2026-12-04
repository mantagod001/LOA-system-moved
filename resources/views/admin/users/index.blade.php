@extends('layouts.staff')

@section('eyebrow', 'Administrator')
@section('title', 'User Management')

@section('content')
@php
    $hasFilters = ($filters['search'] ?? '') !== '' || ($filters['role'] ?? '') !== '' || ($filters['status'] ?? '') !== '';
@endphp

    {{-- Header --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <p class="text-sm text-maroon-900/60">Manage staff accounts, roles, and invitations. Only the Administrator can add, edit, or remove users.</p>
        </div>
        <a href="{{ route('admin.users.create') }}"
           class="rounded-xl bg-maroon-800 px-4 py-2 text-sm font-semibold text-cream-50 shadow-sm hover:bg-maroon-700">
            + Invite User
        </a>
    </div>

    {{-- Summary cards --}}
    <div class="mb-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-maroon-900/10 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-maroon-900/55">Total Staff</p>
            <p class="mt-1 text-2xl font-bold text-maroon-950">{{ $counts['total'] }}</p>
        </div>
        <div class="rounded-2xl border border-emerald-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-700/80">Active Accounts</p>
            <p class="mt-1 text-2xl font-bold text-emerald-700">{{ $counts['active'] }}</p>
        </div>
        <div class="rounded-2xl border border-amber-200 bg-white px-5 py-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-amber-700/80">Pending Invites</p>
            <div class="mt-1 flex items-baseline gap-2">
                <p class="text-2xl font-bold text-amber-700">{{ $counts['pending'] }}</p>
                @if ($counts['expired'] > 0)
                    <span class="text-xs font-medium text-red-600">({{ $counts['expired'] }} expired)</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Invite link copy banner --}}
    @if (session('invite_link'))
        <div class="mb-5 rounded-xl border border-amber-400 bg-amber-50 p-4">
            <p class="mb-2 text-sm font-semibold text-amber-800">
                Setup link for <strong>{{ session('invite_link_for') }}</strong> — copy and share manually:
            </p>
            <div class="flex items-center gap-2">
                <input id="invite-link-input" type="text" readonly value="{{ session('invite_link') }}"
                       class="flex-1 rounded-lg border border-amber-300 bg-white px-3 py-2 font-mono text-xs text-amber-900 outline-none">
                <button type="button" onclick="navigator.clipboard.writeText(document.getElementById('invite-link-input').value).then(()=>this.textContent='Copied!')"
                        class="rounded-lg border border-amber-400 bg-white px-3 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-100">
                    Copy
                </button>
            </div>
            <p class="mt-1.5 text-xs text-amber-700">Expires in 48 hours. Generating this link replaced any previously sent invite link for this user.</p>
        </div>
    @endif

    {{-- Search & filters --}}
    <form method="GET" action="{{ route('admin.users.index') }}"
          class="mb-5 flex flex-wrap items-end gap-3 rounded-2xl border border-maroon-900/10 bg-white p-4 shadow-sm">
        <div class="min-w-[200px] flex-1">
            <label for="search" class="mb-1 block text-xs font-medium text-maroon-900/70">Search</label>
            <input id="search" name="search" type="text" value="{{ $filters['search'] ?? '' }}"
                   placeholder="Name or email…"
                   class="w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
        </div>
        <div class="w-full sm:w-48">
            <label for="role" class="mb-1 block text-xs font-medium text-maroon-900/70">Role</label>
            <select id="role" name="role"
                    class="w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                <option value="">All roles</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(($filters['role'] ?? '') === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="w-full sm:w-44">
            <label for="status" class="mb-1 block text-xs font-medium text-maroon-900/70">Status</label>
            <select id="status" name="status"
                    class="w-full rounded-xl border border-maroon-900/15 bg-cream-50 px-3 py-2 text-sm text-maroon-950 outline-none focus:ring-2 focus:ring-maroon-700">
                <option value="">All statuses</option>
                <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Pending invite</option>
                <option value="expired" @selected(($filters['status'] ?? '') === 'expired')>Invite expired</option>
            </select>
        </div>
        <div class="flex items-center gap-2">
            <button type="submit"
                    class="rounded-xl bg-maroon-800 px-4 py-2 text-sm font-semibold text-cream-50 hover:bg-maroon-700">
                Filter
            </button>
            @if ($hasFilters)
                <a href="{{ route('admin.users.index') }}"
                   class="rounded-xl border border-maroon-900/20 bg-white px-3.5 py-2 text-sm font-semibold text-maroon-700 hover:bg-maroon-50">
                    Reset
                </a>
            @endif
        </div>
    </form>

    {{-- Users table --}}
    <div class="overflow-x-auto rounded-2xl border border-maroon-900/10 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-maroon-900/10">
            <thead class="bg-maroon-950/5">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70">User</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70">Role &amp; Scope</th>
                    <th class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider text-maroon-900/70">Status</th>
                    <th class="px-5 py-3 text-right text-xs font-semibold uppercase tracking-wider text-maroon-900/70">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-maroon-900/10">
                @forelse ($users as $person)
                    @php
                        $parts     = explode(' ', trim($person->name));
                        $initials  = strtoupper(($parts[0][0] ?? 'U') . (end($parts)[0] ?? ''));
                        $roleColor = $person->role->badgeClass();
                        $isSelf    = $person->id === auth()->id();
                    @endphp
                    <tr class="hover:bg-maroon-950/[0.02]">
                        {{-- User column: avatar + name + email --}}
                        <td class="px-5 py-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-maroon-700 text-xs font-bold uppercase text-cream-50">
                                    {{ $initials }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <p class="truncate text-sm font-semibold text-maroon-950">{{ $person->name }}</p>
                                        @if ($isSelf)
                                            <span class="rounded-full bg-maroon-900/10 px-2 py-0.5 text-[10px] font-semibold text-maroon-800">You</span>
                                        @endif
                                    </div>
                                    <p class="truncate text-xs text-maroon-900/55">{{ $person->email }}</p>
                                </div>
                            </div>
                        </td>
                        {{-- Role & Scope column --}}
                        <td class="px-5 py-3">
                            <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold {{ $roleColor }}">
                                {{ $person->role->label() }}
                            </span>
                            <p class="mt-1 text-xs text-maroon-900/55">
                                {{ $person->role->needsDepartment() ? ($person->department?->name ?? 'Unassigned department') : 'Campus-wide' }}
                            </p>
                        </td>
                        {{-- Status column --}}
                        <td class="px-5 py-3">
                            @if ($person->isActivated())
                                <span class="rounded-full border border-emerald-600 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">Active</span>
                            @elseif ($person->isInvitationExpired())
                                <span class="rounded-full border border-red-400 bg-red-50 px-2.5 py-0.5 text-xs font-semibold text-red-700">Invite expired</span>
                                <p class="mt-1 text-[11px] text-red-600/80">Sent {{ $person->invitation_sent_at->diffForHumans() }}</p>
                            @else
                                <span class="rounded-full border border-amber-500 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-700">Pending invite</span>
                                <p class="mt-1 text-[11px] text-maroon-900/50">
                                    {{ $person->invitation_sent_at ? 'Sent ' . $person->invitation_sent_at->diffForHumans() : 'Not sent yet — resend invite' }}
                                </p>
                            @endif
                        </td>
                        {{-- Actions column --}}
                        <td class="px-5 py-3 text-right">
                            <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                @if ($isSelf)
                                    <a href="{{ route('staff.profile') }}"
                                       class="rounded-md border border-maroon-900/20 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-700 hover:bg-maroon-50">
                                        My Profile
                                    </a>
                                @else
                                    <a href="{{ route('admin.users.edit', $person) }}"
                                       class="rounded-md border border-maroon-900/20 bg-white px-3 py-1.5 text-xs font-semibold text-maroon-700 hover:bg-maroon-50">
                                        Edit
                                    </a>
                                @endif

                                @if (! $person->isActivated())
                                    <form method="POST" action="{{ route('admin.users.resend', $person) }}">
                                        @csrf
                                        <button type="submit"
                                                class="rounded-md border border-blue-400 bg-white px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50">
                                            Resend
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.get-link', $person) }}">
                                        @csrf
                                        <button type="submit"
                                                class="rounded-md border border-amber-400 bg-white px-3 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50">
                                            Get Link
                                        </button>
                                    </form>
                                @endif

                                @if (! $isSelf)
                                    <form method="POST" action="{{ route('admin.users.destroy', $person) }}"
                                          onsubmit="return confirm('Remove {{ addslashes($person->name) }}? This cannot be undone.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="rounded-md border border-red-400 bg-white px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50">
                                            Remove
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-5 py-12 text-center text-sm text-maroon-900/50">
                            {{ $hasFilters ? 'No users match the current filters.' : 'No users yet.' }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="mt-3 text-xs text-maroon-900/40">
        @if ($hasFilters)
            Showing {{ $users->count() }} of {{ $counts['total'] }} user{{ $counts['total'] !== 1 ? 's' : '' }}
        @else
            {{ $counts['total'] }} user{{ $counts['total'] !== 1 ? 's' : '' }} total
        @endif
    </p>
@endsection
