<?php

namespace App\Http\Controllers\Staff;

use App\Enums\AcademicSemester;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\LoaRequest;
use App\Models\Program;
use App\Models\User;
use App\Services\ReportsExcelService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function __invoke(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $user = auth()->user();

        if ($user->role->is(UserRole::Administrator)) {
            return redirect()->route('staff.profile');
        }

        // ── Validate filters ──────────────────────────────────────────────────
        $filterDept     = $request->integer('department_id') ?: null;
        $filterStatus   = $request->string('status')->toString() ?: null;
        $filterAy       = $request->string('academic_year')->toString() ?: null;
        $filterSemester = $request->string('semester')->toString() ?: null;
        $filterYear     = $request->integer('year') ?: null;

        // Dept Head / Program Coordinator can only see their own scope — ignore filter override
        $isDh = $user->role->is(UserRole::DepartmentHead) || $user->role->is(UserRole::ProgramCoordinator);
        if ($isDh) {
            $filterDept = $user->department_id;
        }

        $validStatuses = ['submitted', 'approved', 'rejected', 'discontinued', 'overdue', 'returned'];
        if ($filterStatus && ! in_array($filterStatus, $validStatuses, true)) {
            $filterStatus = null;
        }

        // ── Base query scoped to role + dept/AY/semester filters ──────────────
        $base = LoaRequest::query()
            ->scopeForUser($user)
            ->withoutSuperseded()
            ->where('status', '!=', 'draft');

        if ($filterDept) {
            $base->where('department_id', $filterDept);
        }
        if ($filterAy) {
            $base->where('academic_year', $filterAy);
        }
        if ($filterSemester) {
            $base->where('semester', $filterSemester);
        }
        if ($filterYear) {
            $base->whereYear('submitted_at', $filterYear);
        }

        // ── Summary counts (Item 3: filed and returned counts) ────────────────
        $totalCount     = (clone $base)->count();
        $submittedCount = (clone $base)->where('status', 'submitted')->count();
        $approvedCount  = (clone $base)->where('status', 'approved')->count();
        $rejectedCount  = (clone $base)->where('status', 'rejected')->count();
        $returnedCount  = (clone $base)->whereNotNull('returned_at')->count();
        $exceededCount  = (clone $base)->overdue()->count();

        $approvalRate = $totalCount > 0
            ? round(($approvedCount / $totalCount) * 100)
            : 0;

        // ── Avg processing days (submission → Campus Director final approval) ──
        $processed = (clone $base)
            ->whereNotNull('submitted_at')
            ->whereNotNull('campus_director_at')
            ->get(['submitted_at', 'campus_director_at']);

        $avgProcessingDays = $processed->isNotEmpty()
            ? round($processed->avg(fn ($r) => $r->submitted_at->diffInDays($r->campus_director_at)), 1)
            : '—';

        // ── LOAs by department ────────────────────────────────────────────────
        $deptRows = Department::query()
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(function ($dept) use ($base) {
                $count = (clone $base)->where('department_id', $dept->id)->count();
                return [
                    'code'  => $dept->code,
                    'name'  => $dept->name,
                    'count' => $count,
                ];
            });

        $maxDeptCount = $deptRows->max('count') ?: 1;

        // ── Status distribution ───────────────────────────────────────────────
        $statusCounts = [
            'submitted'    => $submittedCount,
            'approved'     => $approvedCount,
            'rejected'     => $rejectedCount,
            'returned'     => $returnedCount,
            'exceeded'     => $exceededCount,
            'discontinued' => (clone $base)->where('status', 'discontinued')->count(),
        ];

        // ── Monthly submissions bar chart (year-scoped or current year) ───────
        $chartYear = $filterYear ?: now()->year;
        $months = collect(range(1, 12))->map(function ($m) use ($base, $chartYear) {
            $count = (clone $base)
                ->whereYear('submitted_at', $chartYear)
                ->whereMonth('submitted_at', $m)
                ->count();
            return [
                'month' => $m,
                'label' => date('M', mktime(0, 0, 0, $m, 1)),
                'count' => $count,
            ];
        });
        $maxMonthCount = $months->max('count') ?: 1;

        // ── Top 5 programs by volume ─────────────────────────────────────────
        $topPrograms = (clone $base)
            ->select('program_id', DB::raw('COUNT(*) as loa_count'))
            ->whereNotNull('program_id')
            ->groupBy('program_id')
            ->orderByDesc('loa_count')
            ->limit(5)
            ->get()
            ->map(function ($row) {
                $prog = Program::query()->find($row->program_id);
                return [
                    'code'  => $prog?->code ?? '—',
                    'name'  => $prog?->name ?? 'Unknown',
                    'count' => $row->loa_count,
                ];
            });

        $maxProgramCount = $topPrograms->max('count') ?: 1;
        $highestProgram = $topPrograms->first();

        // ── Course-Specific Records List (Items 5 & 6) ────────────────────────
        $courseRecordsQuery = (clone $base)
            ->with(['program', 'department']);

        if ($filterStatus) {
            if ($filterStatus === 'returned') {
                $courseRecordsQuery->whereNotNull('returned_at');
            } elseif ($filterStatus === 'overdue') {
                $courseRecordsQuery->overdue();
            } else {
                $courseRecordsQuery->where('status', $filterStatus);
            }
        }

        $courseRecords = $courseRecordsQuery
            ->orderBy('program_id')
            ->latest('submitted_at')
            ->get();

        $groupedByProgram = $courseRecords->groupBy(function ($loa) {
            return $loa->program?->code ? ($loa->program->code . ' — ' . $loa->program->name) : 'General / Unassigned Program';
        });

        // ── Data for filter dropdowns ─────────────────────────────────────────
        $departments   = Department::query()->orderBy('name')->get(['id', 'code', 'name']);
        $academicYears = AcademicSemester::yearOptions();
        $semesters     = AcademicSemester::cases();
        $years         = collect(range(now()->year, 2024));

        return view('staff.reports', compact(
            'user',
            'totalCount',
            'submittedCount',
            'approvedCount',
            'rejectedCount',
            'returnedCount',
            'exceededCount',
            'approvalRate',
            'avgProcessingDays',
            'deptRows',
            'maxDeptCount',
            'statusCounts',
            'months',
            'maxMonthCount',
            'topPrograms',
            'maxProgramCount',
            'highestProgram',
            'groupedByProgram',
            'courseRecords',
            'departments',
            'academicYears',
            'semesters',
            'years',
            'filterDept',
            'filterStatus',
            'filterAy',
            'filterSemester',
            'filterYear',
            'isDh',
        ));
    }

    /**
     * Export LOA records to Excel (.xlsx) with clickable PDF links, or CSV when ?format=csv is requested.
     */
    public function export(Request $request, ReportsExcelService $excelService): BinaryFileResponse|StreamedResponse|RedirectResponse
    {
        $user = auth()->user();

        if ($user->role->is(UserRole::Administrator)) {
            return redirect()->route('staff.profile');
        }

        ['query' => $query, 'filterAy' => $filterAy, 'filterSemester' => $filterSemester] = $this->filteredExportQuery($request, $user);

        $records = $query->with(['program', 'department', 'attachments'])
            ->orderBy('program_id')
            ->latest('submitted_at')
            ->get();

        if (strtolower($request->string('format')->toString()) === 'csv') {
            $filename = sprintf(
                'LOA-Records-%s-%s.csv',
                $filterAy ?: 'All-AY',
                $filterSemester ?: 'All-Sem'
            );

            $headers = [
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ];

            return response()->stream(function () use ($records, $excelService) {
                $handle = fopen('php://output', 'w');
                fwrite($handle, "\xEF\xBB\xBF");
                fputcsv($handle, ReportsExcelService::HEADERS);

                foreach ($records as $loa) {
                    $mapped = $excelService->mapRecord($loa);
                    $cells = $mapped['cells'];
                    // In plain CSV, put the actual URL for columns that have a PDF link
                    foreach ($mapped['links'] as $colIndex => $url) {
                        $cells[$colIndex] = $url;
                    }
                    fputcsv($handle, $cells);
                }

                fclose($handle);
            }, 200, $headers);
        }

        $workbook = $excelService->createWorkbook($records, $filterAy, $filterSemester);

        return response()
            ->download($workbook['path'], $workbook['filename'], [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * @return array{query: Builder<LoaRequest>, filterAy: ?string, filterSemester: ?string}
     */
    private function filteredExportQuery(Request $request, User $user): array
    {
        $filterDept     = $request->integer('department_id') ?: null;
        $filterStatus   = $request->string('status')->toString() ?: null;
        $filterAy       = $request->string('academic_year')->toString() ?: null;
        $filterSemester = $request->string('semester')->toString() ?: null;
        $filterYear     = $request->integer('year') ?: null;

        if ($user->role->is(UserRole::DepartmentHead) || $user->role->is(UserRole::ProgramCoordinator)) {
            $filterDept = $user->department_id;
        }

        $query = LoaRequest::query()
            ->scopeForUser($user)
            ->withoutSuperseded()
            ->where('status', '!=', 'draft');

        if ($filterDept) {
            $query->where('department_id', $filterDept);
        }
        if ($filterAy) {
            $query->where('academic_year', $filterAy);
        }
        if ($filterSemester) {
            $query->where('semester', $filterSemester);
        }
        if ($filterYear) {
            $query->whereYear('submitted_at', $filterYear);
        }
        if ($filterStatus) {
            if ($filterStatus === 'returned') {
                $query->whereNotNull('returned_at');
            } elseif ($filterStatus === 'overdue') {
                $query->overdue();
            } else {
                $query->where('status', $filterStatus);
            }
        }

        return [
            'query'          => $query,
            'filterAy'       => $filterAy,
            'filterSemester' => $filterSemester,
        ];
    }
}
