<?php

namespace App\Services;

use App\Models\Program;
use App\Models\StudentWhitelist;
use App\Support\PersonName;
use App\Support\StudentId;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StudentWhitelistService
{
    /**
     * @return array{added: int, updated: int, skipped: int}
     */
    public function import(UploadedFile $file): array
    {
        $rows = $this->readRows($file);
        $extracted = $this->locateHeadersAndData($rows);
        $map = $extracted['map'];
        $dataRows = $extracted['rows'];

        $summary = ['added' => 0, 'updated' => 0, 'skipped' => 0];

        DB::transaction(function () use ($dataRows, $map, &$summary) {
            foreach ($dataRows as $row) {
                if ($this->rowIsBlank($row)) {
                    continue;
                }

                $studentId = StudentId::normalize($this->cell($row, $map['student_id']));
                $email = isset($map['email']) ? trim((string) $this->cell($row, $map['email'])) : '';
                $contact = isset($map['contact']) ? trim((string) $this->cell($row, $map['contact'])) : '';
                $gender = isset($map['gender']) ? trim((string) $this->cell($row, $map['gender'])) : '';
                $program = isset($map['program']) ? trim((string) $this->cell($row, $map['program'])) : '';
                $parts = $this->namePartsFromRow($row, $map);

                if ($studentId === null || ! filled($parts['first_name']) || ! filled($parts['last_name'])) {
                    $summary['skipped']++;
                    continue;
                }

                $existing = StudentWhitelist::query()->where('student_id', $studentId)->first();
                $wasNew = $existing === null;

                $payload = [
                    'first_name' => $parts['first_name'],
                    'middle_name' => $parts['middle_name'] ?? '',
                    'last_name' => $parts['last_name'],
                ];

                if ($gender !== '') {
                    $payload['gender'] = $gender;
                }
                if ($program !== '') {
                    $payload['program'] = $program;
                }
                if ($email !== '') {
                    $payload['email'] = $email;
                }
                if ($contact !== '') {
                    $payload['contact_number'] = $contact;
                }

                StudentWhitelist::updateOrCreate(
                    ['student_id' => $studentId],
                    $payload
                );

                if ($wasNew) {
                    $summary['added']++;
                } else {
                    $summary['updated']++;
                }
            }
        });

        return $summary;
    }

    /**
     * Read a file without saving it, so SASO can inspect the rows before importing.
     *
     * @return array{added: int, updated: int, skipped: int, rows: list<array{student_id: string, first_name: string, middle_name: string, last_name: string, email: string, contact_number: string, result: string, note: string, payload: array<string, string>}>}
     */
    public function preview(UploadedFile $file): array
    {
        $rows = $this->readRows($file);
        $extracted = $this->locateHeadersAndData($rows);
        $map = $extracted['map'];
        $dataRows = $extracted['rows'];

        $summary = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'rows' => []];

        foreach ($dataRows as $row) {
            if ($this->rowIsBlank($row)) {
                continue;
            }

            $studentId = StudentId::normalize($this->cell($row, $map['student_id']));
            $email = isset($map['email']) ? trim((string) $this->cell($row, $map['email'])) : '';
            $contact = isset($map['contact']) ? trim((string) $this->cell($row, $map['contact'])) : '';
            $gender = isset($map['gender']) ? trim((string) $this->cell($row, $map['gender'])) : '';
            $program = isset($map['program']) ? trim((string) $this->cell($row, $map['program'])) : '';
            $parts = $this->namePartsFromRow($row, $map);

            if ($studentId === null || ! filled($parts['first_name']) || ! filled($parts['last_name'])) {
                $summary['skipped']++;
                $summary['rows'][] = [
                    'student_id' => $studentId ?? '',
                    'first_name' => $parts['first_name'],
                    'middle_name' => $parts['middle_name'] ?? '',
                    'last_name' => $parts['last_name'],
                    'gender' => $gender,
                    'program' => $program,
                    'email' => $email,
                    'contact_number' => $contact,
                    'result' => 'skip',
                    'note' => 'Missing student number or name',
                    'payload' => [],
                ];
                continue;
            }

            $existing = StudentWhitelist::query()->where('student_id', $studentId)->first();
            $payload = [
                'first_name' => $parts['first_name'],
                'middle_name' => $parts['middle_name'] ?? '',
                'last_name' => $parts['last_name'],
            ];
            if ($gender !== '') {
                $payload['gender'] = $gender;
            }
            if ($program !== '') {
                $payload['program'] = $program;
            }
            if ($email !== '') {
                $payload['email'] = $email;
            }
            if ($contact !== '') {
                $payload['contact_number'] = $contact;
            }

            $summary[$existing ? 'updated' : 'added']++;
            $summary['rows'][] = [
                'student_id' => $studentId,
                'first_name' => $parts['first_name'],
                'middle_name' => $parts['middle_name'] ?? '',
                'last_name' => $parts['last_name'],
                'gender' => $gender !== '' ? $gender : (string) ($existing->gender ?? ''),
                'program' => $program !== '' ? $program : (string) ($existing->program ?? ''),
                'email' => $email !== '' ? $email : (string) ($existing->email ?? ''),
                'contact_number' => $contact !== '' ? $contact : (string) ($existing->contact_number ?? ''),
                'result' => $existing ? 'update' : 'new',
                'note' => $existing ? 'Will update this student' : 'Will add this student',
                'payload' => $payload,
            ];
        }

        return $summary;
    }

    /**
     * @return list<list<string|null>>
     */
    private function readRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());

        if (in_array($ext, ['xls', 'xsl', 'xslx'], true)) {
            throw new InvalidArgumentException('Please save the file as an Excel Workbook or a CSV file, then upload that.');
        }

        if ($ext === 'xlsx') {
            return $this->readXlsx((string) $file->getRealPath());
        }

        return $this->readCsv((string) $file->getRealPath());
    }

    /** @return list<list<string|null>> */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new InvalidArgumentException('The file could not be read.');
        }

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        if ($rows === []) {
            throw new InvalidArgumentException('The file is empty.');
        }

        return $rows;
    }

    /** @return list<list<string|null>> */
    private function readXlsx(string $path): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('The Excel file could not be read. Save it as .xlsx or .csv.');
        }

        $shared = [];
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        if ($strings !== false) {
            $xml = @simplexml_load_string($strings);
            if ($xml) {
                foreach ($xml->si as $si) {
                    $text = '';
                    foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $node) {
                        $text .= (string) $node;
                    }
                    $shared[] = $text;
                }
            }
        }

        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        if ($sheet === false) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if (preg_match('#^xl/worksheets/[^/]+\.xml$#', $name)) {
                    $sheet = $zip->getFromName($name);
                    break;
                }
            }
        }
        $zip->close();

        if ($sheet === false) {
            throw new InvalidArgumentException('The Excel file has no first sheet to read.');
        }

        $xml = @simplexml_load_string($sheet);
        if (! $xml) {
            throw new InvalidArgumentException('The Excel file could not be parsed.');
        }

        $rows = [];

        foreach ($xml->xpath('//*[local-name()="row"]') ?: [] as $rowNode) {
            $cells = [];
            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $index = $this->xlsxColumnIndex($ref);
                $type = (string) $cell['t'];
                $value = '';

                if ($type === 's') {
                    $value = $shared[(int) $cell->v] ?? '';
                } elseif ($type === 'inlineStr') {
                    foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $node) {
                        $value .= (string) $node;
                    }
                } else {
                    $value = (string) $cell->v;
                }

                $cells[$index] = $value;
            }

            if ($cells === []) {
                continue;
            }

            $width = max(array_keys($cells)) + 1;
            $row = array_fill(0, $width, '');
            foreach ($cells as $index => $value) {
                $row[$index] = $value;
            }
            $rows[] = $row;
        }

        if ($rows === []) {
            throw new InvalidArgumentException('The Excel file is empty.');
        }

        return $rows;
    }

    private function xlsxColumnIndex(string $cellRef): int
    {
        preg_match('/^([A-Z]+)/i', $cellRef, $matches);
        $letters = strtoupper($matches[1] ?? 'A');
        $index = 0;
        $length = strlen($letters);
        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $index - 1);
    }

    /** @return array<string, mixed> */
    public function lookupPayload(string $studentId): array
    {
        $student = StudentWhitelist::findByStudentId($studentId);
        if (! $student) {
            return [
                'found' => false,
                'message' => 'This student number is not on the official list.',
            ];
        }

        $prog = $student->program ? $this->resolveProgram($student->program) : null;

        return [
            'found' => true,
            'student_id' => $student->student_id,
            'name' => $student->name,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'program' => $student->program,
            'department_id' => $prog?->department_id,
            'program_id' => $prog?->id,
            'message' => 'Student found on the official list.',
        ];
    }

    /**
     * Match a free-form program/course string (code, full name, or combined label) to a Program record.
     */
    public function resolveProgram(?string $rawProgram): ?Program
    {
        $needle = trim((string) $rawProgram);
        if ($needle === '') {
            return null;
        }

        $lower = strtolower($needle);
        $programs = Program::query()->get();

        // 1. Exact code or exact full name
        if ($exact = $programs->first(fn (Program $p) => strtolower($p->code) === $lower || strtolower($p->name) === $lower)) {
            return $exact;
        }

        // 2. Prefix before " — " or " - " (e.g., "BSIT — Bachelor of Science...")
        if (preg_match('/^([A-Za-z0-9\-]+)\s*(?:—|-)\s*/u', $needle, $m)) {
            $prefixLower = strtolower(trim($m[1]));
            if ($byPrefix = $programs->first(fn (Program $p) => strtolower($p->code) === $prefixLower)) {
                return $byPrefix;
            }
        }

        // 3. Longest program code matching as a distinct word/token (e.g., "BSED-MATH 3rd", "BSIT 2nd Year")
        $sortedByCodeLen = $programs->sortByDesc(fn (Program $p) => strlen($p->code));
        foreach ($sortedByCodeLen as $program) {
            $pattern = '/(?<![A-Za-z0-9])' . preg_quote($program->code, '/') . '(?![A-Za-z0-9])/i';
            if (preg_match($pattern, $needle)) {
                return $program;
            }
        }

        // 4. Program name without trailing parenthetical acronym (e.g., "Bachelor of Science in Information Technology")
        foreach ($programs as $program) {
            $baseName = strtolower(trim((string) preg_replace('/\s*\([^)]+\)\s*$/', '', $program->name)));
            if ($baseName !== '' && ($lower === $baseName || str_contains($lower, $baseName) || str_contains($baseName, $lower))) {
                return $program;
            }
        }

        return null;
    }

    /**
     * Infer a canonical year_level string (e.g., "BSIT-3rd") when year digits appear in the raw program text.
     */
    public function inferYearLevel(?string $rawProgram, Program $program): ?string
    {
        $needle = trim((string) $rawProgram);
        if ($needle === '') {
            return null;
        }

        if (preg_match('/\b(1st|2nd|3rd|4th)\b/i', $needle, $m)) {
            return $program->code . '-' . strtolower($m[1]);
        }

        if (preg_match('/(?:^|[\s\-])([1-4])(?:\s*year|\s*[A-Za-z]?\b)/i', $needle, $m)) {
            $map = ['1' => '1st', '2' => '2nd', '3' => '3rd', '4' => '4th'];
            if (isset($map[$m[1]])) {
                return $program->code . '-' . $map[$m[1]];
            }
        }

        return null;
    }

    /**
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     * @return array{first_name: string, middle_name: string, last_name: string}
     */
    private function namePartsFromRow(array $row, array $map): array
    {
        if (isset($map['first_name'], $map['middle_name'], $map['last_name'])) {
            return [
                'first_name' => $this->cell($row, $map['first_name']),
                'middle_name' => $this->cell($row, $map['middle_name']),
                'last_name' => $this->cell($row, $map['last_name']),
            ];
        }

        $full = isset($map['name']) ? $this->cell($row, $map['name']) : '';

        return PersonName::split($full);
    }

    /**
     * Locate the header row anywhere in the first 15 rows of the spreadsheet,
     * ignoring any blank rows or school banner / title rows.
     *
     * @param  list<list<string|null>>  $rows
     * @return array{map: array<string, int>, rows: list<list<string|null>>}
     */
    private function locateHeadersAndData(array $rows): array
    {
        if (empty($rows)) {
            throw new InvalidArgumentException('The file is empty.');
        }

        $searchLimit = min(count($rows), 15);
        for ($i = 0; $i < $searchLimit; $i++) {
            $candidate = $rows[$i];
            if (! is_array($candidate) || $this->rowIsBlank($candidate)) {
                continue;
            }

            // Strip UTF-8 BOM if present on the first cell
            if (isset($candidate[0])) {
                $candidate[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $candidate[0]) ?? (string) $candidate[0];
            }

            $map = $this->headerMap($candidate);
            $hasSplitName = isset($map['first_name'], $map['last_name']);
            $hasFullName = isset($map['name']);

            if (isset($map['student_id']) && ($hasSplitName || $hasFullName)) {
                return [
                    'map'  => $map,
                    'rows' => array_slice($rows, $i + 1),
                ];
            }
        }

        // Diagnostics for clear error message
        $firstNonEmpty = null;
        foreach ($rows as $r) {
            if (is_array($r) && ! $this->rowIsBlank($r)) {
                $firstNonEmpty = $r;
                break;
            }
        }

        $detected = [];
        if ($firstNonEmpty) {
            foreach ($firstNonEmpty as $cell) {
                $val = trim((string) $cell);
                if ($val !== '') {
                    $detected[] = '"' . $val . '"';
                }
            }
        }

        $hint = ! empty($detected)
            ? ' (Detected row headers: ' . implode(', ', array_slice($detected, 0, 8)) . ')'
            : '';

        throw new InvalidArgumentException(
            'The file must include column headers for Student ID, First Name (or Given Name), and Last Name.' . $hint
        );
    }

    /**
     * @param  list<string|null>  $headers
     * @return array<string, int>
     */
    private function headerMap(array $headers): array
    {
        $map = [];

        foreach ($headers as $index => $header) {
            $raw = trim((string) $header);
            $key = $this->normalizeHeader($raw);
            $clean = str_replace(' ', '', $key);

            if ($clean === '') {
                continue;
            }

            // ── Student ID ───────────────────────────────────────────────────────
            if (
                in_array($clean, [
                    'studentid', 'id', 'studentno', 'studentnumber', 'studid', 'studno',
                    'idnumber', 'idno', 'studentidno', 'studentidnumber', 'studentnum',
                    'idnum', 'student', 'rollno', 'srn', 'srcode', 'idnbr', 'studnum',
                ], true)
                || str_starts_with($clean, 'studentid')
                || str_starts_with($clean, 'studentno')
                || str_starts_with($clean, 'idnumber')
                || str_starts_with($clean, 'idno')
                || (str_contains($key, 'student') && (str_contains($key, 'id') || str_contains($key, 'no') || str_contains($key, 'num')))
            ) {
                $map['student_id'] = $index;
            }
            // ── First / Given Name ───────────────────────────────────────────────
            elseif (
                in_array($clean, [
                    'firstname', 'first', 'fname', 'givenname', 'given', 'givennames', 'firstnames',
                ], true)
                || str_contains($clean, 'given')
                || str_starts_with($clean, 'firstname')
                || (str_contains($key, 'first') && str_contains($key, 'name'))
            ) {
                $map['first_name'] = $index;
            }
            // ── Middle Name / Initial ────────────────────────────────────────────
            elseif (
                in_array($clean, [
                    'middlename', 'middle', 'mname', 'mi', 'middleinitial', 'middlenameinitial',
                ], true)
                || str_starts_with($clean, 'middlename')
                || (str_contains($key, 'middle') && (str_contains($key, 'name') || str_contains($key, 'initial')))
            ) {
                $map['middle_name'] = $index;
            }
            // ── Last Name / Surname ──────────────────────────────────────────────
            elseif (
                in_array($clean, [
                    'lastname', 'last', 'lname', 'surname', 'surnames', 'familyname',
                ], true)
                || str_starts_with($clean, 'lastname')
                || str_starts_with($clean, 'surname')
                || str_contains($clean, 'family')
                || (str_contains($key, 'last') && str_contains($key, 'name'))
            ) {
                $map['last_name'] = $index;
            }
            // ── Full Name (combined in single column) ────────────────────────────
            elseif (
                in_array($clean, [
                    'name', 'fullname', 'studentname', 'nameofstudent', 'studentsname', 'learnername',
                ], true)
                || (str_contains($key, 'student') && str_contains($key, 'name') && ! str_contains($key, 'id') && ! str_contains($key, 'no'))
            ) {
                $map['name'] = $index;
            }
            // ── Gender / Sex ─────────────────────────────────────────────────────
            elseif (
                in_array($clean, [
                    'gender', 'sex', 'gendersex', 'sexgender',
                ], true)
                || str_contains($clean, 'gender')
                || str_contains($clean, 'sex')
            ) {
                $map['gender'] = $index;
            }
            // ── Program / Course ─────────────────────────────────────────────────
            elseif (
                in_array($clean, [
                    'program', 'course', 'degree', 'curriculum', 'programofstudy',
                    'programcourse', 'courseprogram', 'degreeprogram', 'coursedegree',
                    'prog', 'coursecode', 'programcode',
                ], true)
                || str_contains($clean, 'program')
                || str_contains($clean, 'course')
                || str_contains($clean, 'degree')
                || str_contains($clean, 'curriculum')
            ) {
                $map['program'] = $index;
            }
            // ── Email ────────────────────────────────────────────────────────────
            elseif (str_contains($clean, 'email') || str_contains($clean, 'mail')) {
                $map['email'] = $index;
            }
            // ── Contact / Phone ──────────────────────────────────────────────────
            elseif (
                str_contains($clean, 'contact')
                || str_contains($clean, 'phone')
                || str_contains($clean, 'mobile')
                || str_contains($clean, 'cell')
            ) {
                $map['contact'] = $index;
            }
        }

        return $map;
    }

    private function normalizeHeader(string $header): string
    {
        $header = strtolower(trim($header));
        $header = str_replace(['_', '-', '/', '.', ',', ':', ';', '(', ')'], ' ', $header);
        $header = preg_replace('/\s+/', ' ', $header) ?? $header;

        return trim($header);
    }

    /** @param  list<string|null>  $row */
    private function rowIsBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param  list<string|null>  $row */
    private function cell(array $row, int $index): string
    {
        return isset($row[$index]) ? trim((string) $row[$index]) : '';
    }
}
