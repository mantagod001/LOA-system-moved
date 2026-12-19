<?php

namespace App\Services;

use App\Enums\AcademicSemester;
use App\Enums\UserRole;
use App\Models\LoaRequest;
use App\Models\User;
use setasign\Fpdi\Tcpdf\Fpdi;

class CertificateOfReturnPdfGenerator
{
    /** FreeSans — Helvetica-equivalent sans TrueType font with full UTF-8/Unicode glyph coverage (Ñ/ñ, dashes, symbols) */
    private const FONT = 'freesans';

    private const PAGE_WIDTH_MM  = 210.0;
    private const PAGE_HEIGHT_MM = 297.0;

    /**
     * Generate the filled Certificate of Return PDF and return the raw binary string.
     */
    public function generate(LoaRequest $loa): string
    {
        $loa->loadMissing([
            'department',
            'program',
            'returnedByActor',
            'sasoActor',
        ]);

        // A4 Portrait (210mm × 297mm) matching EVSU_Certificate_of_Return_from_LOA_with_Logo.pdf
        $pdf = new Fpdi('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setFontSubsetting(true);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        $pdf->AddPage();

        $templatePath = base_path('resources/template/EVSU_Certificate_of_Return_from_LOA_with_Logo.pdf');
        if (! file_exists($templatePath)) {
            throw new \RuntimeException("Certificate of Return template not found at [{$templatePath}].");
        }

        $pdf->setSourceFile($templatePath);
        $tpl = $pdf->importPage(1);
        $pdf->useTemplate($tpl, 0, 0, self::PAGE_WIDTH_MM, self::PAGE_HEIGHT_MM);

        $pdf->SetTextColor(20, 24, 32);

        // 1. Certificate No.: SASO-________________ (line spans ~105.5mm to ~130mm, baseline ~65.8mm)
        $pdf->SetFont(self::FONT, '', 8);
        $certNo = $loa->control_number
            ? preg_replace('/^EVSU-OC-(?:LOA|EXT)-/', 'CR-', $loa->control_number)
            : sprintf('CR-%s-%04d', now()->format('Y'), $loa->id);
        $this->placeMm($pdf, 105.5, 62.1, $certNo);

        // Date Issued: ____________________ (line spans ~151.5mm to ~191mm, baseline ~73.9mm)
        $pdf->SetFont(self::FONT, '', 9);
        $dateIssued = $loa->returned_at?->format('F j, Y') ?? now()->format('F j, Y');
        $this->placeMm($pdf, 152.5, 69.8, $dateIssued);

        // Details column starts at 86.47mm; underline spans ~86.5mm to ~172.8mm (~86mm max width)
        $colX = 86.8;
        $maxColWidthMm = 85.0;

        // 2. Student Name — 10pt Bold (underline baseline 125.0mm; single-letter middle initial to fit cleanly)
        $pdf->SetFont(self::FONT, 'B', 10);
        $studentDisplayName = (filled($loa->first_name) || filled($loa->last_name))
            ? \App\Support\PersonName::composeWithInitial($loa->first_name, $loa->middle_name, $loa->last_name)
            : ($loa->full_name ?? '');
        $this->placeFitMm($pdf, $colX, 120.7, mb_strtoupper($studentDisplayName, 'UTF-8'), $maxColWidthMm, 10, 8);

        // 3. Student ID — 9.5pt Regular (underline baseline 134.0mm)
        $pdf->SetFont(self::FONT, '', 9.5);
        $this->placeMm($pdf, $colX, 129.7, $loa->student_id ?? '—');

        // 4. Course/Program — 9.5pt Regular (underline baseline 143.0mm)
        $courseText = $loa->program?->name ?? ($loa->department?->name ?? '—');
        $this->placeFitMm($pdf, $colX, 138.7, $courseText, $maxColWidthMm, 9.5, 7.5);

        // 5. Year Level — 9.5pt Regular (underline baseline 152.0mm)
        $pdf->SetFont(self::FONT, '', 9.5);
        $this->placeMm($pdf, $colX, 147.7, $loa->year_level ?? '—');

        // 6. Previous LOA — dates and term (underline baseline 161.0mm)
        $previousLoa = $this->formatPreviousLoa($loa);
        $this->placeFitMm($pdf, $colX, 156.7, $previousLoa, $maxColWidthMm, 9.5, 7.5);

        // 7. Returning Academic Year / Semester (underline baseline 170.0mm)
        $returningTerm = $loa->expectedReturnTermLabel();
        if ($returningTerm === '—' && $loa->returned_at) {
            $guessed = AcademicSemester::guessFromDate($loa->returned_at);
            if ($guessed) {
                $returningTerm = $guessed['semester']->label() . ' ' . $guessed['year'];
            }
        }
        $this->placeFitMm($pdf, $colX, 165.7, $returningTerm, $maxColWidthMm, 9.5, 7.5);

        // 8. Name of the Head of SASO (signature line above left blank for wet signature)
        // Resolve Head of SASO name from system actor or active SASO officer user
        $sasoOfficer = $loa->sasoActor
            ?? ($loa->returnedByActor && $loa->returnedByActor->role === UserRole::SasoOfficer ? $loa->returnedByActor : null)
            ?? User::query()->where('role', UserRole::SasoOfficer)->first();

        $sasoHeadName = mb_strtoupper($sasoOfficer?->displayNameWithInitial() ?? 'DIONISIO CECELIO', 'UTF-8');

        // Cover preprinted name placeholder cleanly (centered around 105mm, baseline ~223.7mm)
        $pdf->SetFillColor(255, 255, 255);
        $pdf->Rect(58.0, 219.8, 94.0, 5.2, 'F');

        $pdf->SetFont(self::FONT, 'B', 10);
        $pdf->SetTextColor(23, 54, 93);
        $this->placeCenteredMm($pdf, 61.85, 148.15, 220.2, $sasoHeadName);

        return $pdf->Output('certificate_of_return.pdf', 'S');
    }

    /**
     * Format Previous LOA description with academic term and date range.
     */
    private function formatPreviousLoa(LoaRequest $loa): string
    {
        $dates = '';
        if ($loa->start_date && $loa->return_date) {
            $dates = $loa->start_date->format('M j, Y') . ' – ' . $loa->return_date->format('M j, Y');
        } elseif ($loa->start_date) {
            $dates = 'Started ' . $loa->start_date->format('M j, Y');
        }

        $term = $loa->academicTermLabel();
        if ($term !== '—' && $dates !== '') {
            return $term . ' (' . $dates . ')';
        }

        if ($dates !== '') {
            return $dates . ' (' . $loa->durationLabel() . ')';
        }

        return $loa->durationLabel();
    }

    /**
     * Place left-aligned text at X/Y in millimeters.
     */
    private function placeMm(Fpdi $pdf, float $xMm, float $yMm, string $text): void
    {
        $pdf->SetXY($xMm, $yMm);
        $pdf->Cell(0, 4.5, $text, 0, 0, 'L');
    }

    /**
     * Place text centered between x1Mm and x2Mm at yMm.
     */
    private function placeCenteredMm(Fpdi $pdf, float $x1Mm, float $x2Mm, float $yMm, string $text): void
    {
        $pdf->SetXY($x1Mm, $yMm);
        $pdf->Cell($x2Mm - $x1Mm, 4.5, $text, 0, 0, 'C');
    }

    /**
     * Place text, shrinking font size if needed to fit maxWidthMm.
     */
    private function placeFitMm(Fpdi $pdf, float $xMm, float $yMm, string $text, float $maxWidthMm, float $defaultPt, float $minPt): void
    {
        $size = $defaultPt;
        $pdf->SetFontSize($size);

        while ($pdf->GetStringWidth($text) > $maxWidthMm && $size > $minPt) {
            $size -= 0.5;
            $pdf->SetFontSize($size);
        }

        $this->placeMm($pdf, $xMm, $yMm, $text);
    }
}
