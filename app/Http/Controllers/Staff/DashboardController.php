<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\LoaRequest;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = auth()->user();

        if ($user->role->is(\App\Enums\UserRole::Administrator)) {
            return redirect()->route('staff.profile');
        }

        $filterStatus = $request->string('status')->toString() ?: null;
        $filterSearch = trim($request->string('search')->toString()) ?: null;

        $validStatuses = ['submitted', 'approved', 'returned', 'rejected', 'discontinued', 'overdue', 'did_not_enroll'];
        if ($filterStatus && ! in_array($filterStatus, $validStatuses, true)) {
            $filterStatus = null;
        }

        $loas = LoaRequest::query()
            ->with(['department', 'program', 'parentLoa', 'extensions', 'deptHeadActor', 'sasoActor', 'campusDirectorActor'])
            ->scopeForUser($user)
            ->withoutSuperseded()
            ->when($filterStatus, fn ($q) => $q->applyStatusFilter($filterStatus), fn ($q) => $q->where('status', '!=', 'draft'))
            ->when($filterSearch, fn ($q) => $q->where(function ($q2) use ($filterSearch) {
                $q2->where('full_name', 'like', "%{$filterSearch}%")
                   ->orWhere('student_id', 'like', "%{$filterSearch}%")
                   ->orWhere('control_number', 'like', "%{$filterSearch}%");
            }))
            ->latest('submitted_at')
            ->paginate(25)
            ->withQueryString();

        $baseScope = LoaRequest::query()->scopeForUser($user)->withoutSuperseded()->where('status', '!=', 'draft');
        $overdueQuery = LoaRequest::query()->scopeForUser($user)->withoutSuperseded()->overdue();

        // Count how many submitted LOAs are currently waiting specifically on this user's stage
        $awaitingMyAction = 0;
        if (in_array($user->role, [
            \App\Enums\UserRole::ProgramCoordinator,
            \App\Enums\UserRole::DepartmentHead,
            \App\Enums\UserRole::SasoOfficer,
            \App\Enums\UserRole::CampusDirector,
        ], true)) {
            $awaitingMyAction = (clone $baseScope)
                ->with('department')
                ->where('status', 'submitted')
                ->get(['id', 'status', 'department_id', 'program_id', 'program_coordinator_status', 'dept_head_status', 'saso_status', 'campus_director_status'])
                ->filter(fn (LoaRequest $item) => $item->canBeApprovedBy($user))
                ->count();
        }

        $stats = [
            'total'            => (clone $baseScope)->count(),
            'submitted'        => (clone $baseScope)->where('status', 'submitted')->count(),
            'approved'         => (clone $baseScope)->where('status', 'approved')->count(),
            'returned'         => (clone $baseScope)->whereNotNull('returned_at')->count(),
            'overdue'          => (clone $overdueQuery)->count(),
            'awaitingMyAction' => $awaitingMyAction,
            'activeRole'       => $user->role->label(),
        ];

        $overdueLoas = $filterStatus === 'overdue'
            ? collect()
            : (clone $overdueQuery)
                ->with(['department', 'program'])
                ->orderBy('return_date')
                ->limit(8)
                ->get();

        return view('staff.dashboard', compact('user', 'loas', 'stats', 'overdueLoas', 'filterStatus', 'filterSearch'));
    }
}
