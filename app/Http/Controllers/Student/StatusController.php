<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LoaRequest;
use App\Services\CertificateOfReturnPdfGenerator;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class StatusController extends Controller
{
    public function show(Request $request): View
    {
        $loa      = null;
        $notFound = false;

        if ($request->isMethod('post')) {
            $request->validate([
                'control_number' => ['required', 'string', 'max:30'],
                'student_id'     => ['required', 'string', 'regex:/^\d{4}-\d{4,6}$/'],
            ], [
                'control_number.required' => 'Please enter your control number.',
                'student_id.required'     => 'Please enter your student ID number.',
                'student_id.regex'        => 'Student ID must follow the format YYYY-NNNNN, e.g. 2021-12345.',
            ]);

            $inputControl = trim($request->input('control_number'));
            $baseControl  = explode('.', $inputControl, 2)[0];

            // Both control number (base or revision) AND student ID must match — prevents cross-student lookup.
            $loa = LoaRequest::query()
                ->with([
                    'department',
                    'program',
                    'parentLoa',
                    'extensions',
                    'deptHeadActor',
                    'sasoActor',
                    'campusDirectorActor',
                    'rejectedByActor',
                    'rejectionHistory.rejectedByActor',
                ])
                ->where(function ($q) use ($inputControl, $baseControl) {
                    $q->where('control_number', $inputControl)
                        ->orWhere('control_number', $baseControl)
                        ->orWhere('control_number', 'like', addcslashes($baseControl, '%_\\') . '.%');
                })
                ->where('student_id', trim($request->input('student_id')))
                ->whereIn('status', ['submitted', 'approved', 'rejected', 'discontinued'])
                ->latest('id')
                ->first();

            if (! $loa) {
                $notFound = true;
            }
        }

        return view('student.status', compact('loa', 'notFound'));
    }

    public function certificatePdf(Request $request, string $controlNumber): Response
    {
        $studentId = $request->query('student_id');
        abort_unless($studentId && is_string($studentId), 403, 'Student ID is required to verify Certificate of Return.');

        $loa = LoaRequest::query()
            ->where('control_number', trim($controlNumber))
            ->where('student_id', trim($studentId))
            ->where('status', 'approved')
            ->whereNotNull('returned_at')
            ->latest('id')
            ->firstOrFail();

        $generator = new CertificateOfReturnPdfGenerator();
        $pdfContent = $generator->generate($loa);

        $filename = 'Certificate-of-Return-' . $loa->control_number . '.pdf';

        return response($pdfContent, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }
}
