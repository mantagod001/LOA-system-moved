<?php

namespace App\Services;

use App\Models\Department;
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
        $summary = $this->evaluateUpload($file, persist: true);

        return [
            'added'   => $summary['added'],
            'updated' => $summary['updated'],
            'skipped' => $summary['skipped'],
        ];
    }

    /**
     * Read a file without saving it, so SASO can inspect the rows before importing.
     *
     * @return array{added: int, updated: int, skipped: int, rows: list<array{student_id: string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: string, contact_number: string, result: string, note: string, payload: array<string, string>}>}
     */
    public function preview(UploadedFile $file): array
    {
        return $this->evaluateUpload($file, persist: false);
    }

    /**
     * @return array{added: int, updated: int, skipped: int, rows: list<array{student_id: string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: string, contact_number: string, result: string, note: string, payload: array<string, string>}>}
     */
    private function evaluateUpload(UploadedFile $file, bool $persist): array
    {
        $rows = $this->readRows($file);
        $extracted = $this->locateHeadersAndData($rows);
        $map = $extracted['map'];
        $dataRows = $extracted['rows'];

        $summary = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'rows' => []];
        $seenIds = [];

        $run = function () use ($dataRows, $map, $persist, &$summary, &$seenIds): void {
            foreach ($dataRows as $row) {
                if ($this->rowIsBlank($row)) {
                    continue;
                }

                $parsed = $this->parseDataRow($row, $map);
                $studentId = $parsed['student_id'];

                if ($studentId === null || ! filled($parsed['first_name']) || ! filled($parsed['last_name'])) {
                    $summary['skipped']++;
                    $summary['rows'][] = $this->previewRow($parsed, $studentId ?? '', null, 'skip', 'Missing student number or name');
                    continue;
                }

                if (isset($seenIds[$studentId])) {
                    $summary['skipped']++;
                    $summary['rows'][] = $this->previewRow(
                        $parsed,
                        $studentId,
                        null,
                        'skip',
                        "Duplicate Student ID in file ({$studentId})"
                    );
                    continue;
                }

                $seenIds[$studentId] = true;

                $existing = StudentWhitelist::findByStudentId($studentId);
                if ($existing) {
                    $sameName = $existing->matchesIdentityName($parsed['first_name'], $parsed['middle_name'], $parsed['last_name']);
                    $existingName = PersonName::formatLastFirst($existing->first_name, $existing->middle_name, $existing->last_name);
                    $note = $sameName
                        ? "Already in official list ({$studentId} — existing record kept)"
                        : "Student ID {$studentId} already belongs to {$existingName}";

                    $summary['skipped']++;
                    $summary['rows'][] = $this->previewRow(
                        $parsed,
                        $studentId,
                        $existing,
                        'skip',
                        $note
                    );
                    continue;
                }

                if ($persist) {
                    StudentWhitelist::create(array_merge(
                        ['student_id' => $studentId],
                        $parsed['payload']
                    ));
                }

                $summary['added']++;
                $summary['rows'][] = $this->previewRow(
                    $parsed,
                    $studentId,
                    null,
                    'new',
                    'Will add this student',
                    $parsed['payload'],
                );
            }
        };

        if ($persist) {
            DB::transaction($run);
        } else {
            $run();
        }

        return $summary;
    }

    /**
     * @param  array{student_id: ?string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: string, contact_number: string, payload: array<string, string>}  $parsed
     * @param  array<string, string>  $payload
     * @return array{student_id: string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: string, contact_number: string, result: string, note: string, payload: array<string, string>}
     */
    private function previewRow(
        array $parsed,
        string $studentId,
        ?StudentWhitelist $existing,
        string $result,
        string $note,
        array $payload = [],
    ): array {
        return [
            'student_id'     => $studentId,
            'first_name'     => $parsed['first_name'],
            'middle_name'    => $parsed['middle_name'],
            'last_name'      => $parsed['last_name'],
            'gender'         => $parsed['gender'] !== '' ? $parsed['gender'] : (string) ($existing->gender ?? ''),
            'program'        => $parsed['program'] !== '' ? $parsed['program'] : (string) ($existing->program ?? ''),
            'email'          => $parsed['email'] !== '' ? $parsed['email'] : (string) ($existing->email ?? ''),
            'contact_number' => $parsed['contact_number'] !== '' ? $parsed['contact_number'] : (string) ($existing->contact_number ?? ''),
            'result'         => $result,
            'note'           => $note,
            'payload'        => $payload,
        ];
    }

    /**
     * Extract normalized UTF-8 values and DB-safe payload for a spreadsheet row.
     *
     * @param  list<string|null>  $row
     * @param  array<string, int>  $map
     * @return array{student_id: ?string, first_name: string, middle_name: string, last_name: string, gender: string, program: string, email: string, contact_number: string, payload: array<string, string>}
     */
    private function parseDataRow(array $row, array $map): array
    {
        $studentId = StudentId::normalize($this->cell($row, $map['student_id']));
        $email = isset($map['email']) ? mb_substr($this->cell($row, $map['email']), 0, 255, 'UTF-8') : '';
        $contact = isset($map['contact']) ? mb_substr($this->cell($row, $map['contact']), 0, 30, 'UTF-8') : '';
        $gender = isset($map['gender']) ? mb_substr($this->cell($row, $map['gender']), 0, 20, 'UTF-8') : '';
        $program = isset($map['program']) ? mb_substr($this->cell($row, $map['program']), 0, 100, 'UTF-8') : '';
        $parts = $this->namePartsFromRow($row, $map);

        $firstName = mb_substr(PersonName::collapse($this->cleanUtf8($parts['first_name'] ?? '')), 0, 100, 'UTF-8');
        $middleRaw = $this->cleanUtf8($parts['middle_name'] ?? '');
        $middleName = mb_substr(PersonName::normalizeMiddle($middleRaw) ?? '', 0, 100, 'UTF-8');
        $lastName = mb_substr(PersonName::collapse($this->cleanUtf8($parts['last_name'] ?? '')), 0, 100, 'UTF-8');

        $payload = [
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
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

        return [
            'student_id' => $studentId,
            'first_name' => $firstName,
            'middle_name' => $middleName,
            'last_name' => $lastName,
            'gender' => $gender,
            'program' => $program,
            'email' => $email,
            'contact_number' => $contact,
            'payload' => $payload,
        ];
    }

    /**
     * @return list<list<string|null>>
     */
    private function readRows(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = (string) $file->getRealPath();

        if (in_array($ext, ['xsl', 'xslx'], true)) {
            throw new InvalidArgumentException('Please save the file as an Excel Workbook (.xlsx) or a CSV file, then upload that.');
        }

        $head = @file_get_contents($path, false, null, 0, 512) ?: '';
        if ($ext === 'xlsx' || str_starts_with($head, "PK\x03\x04")) {
            return $this->readXlsx($path);
        }

        if ($ext === 'xls') {
            $trimmedHead = ltrim($this->normalizeTextEncoding($head));
            if (preg_match('/^(?:<!doctype|<html|<table|<meta)/i', $trimmedHead)) {
                return $this->readHtmlTable($path);
            }

            throw new InvalidArgumentException('Legacy binary Excel (.xls) format is not supported. Please open the file in Excel and Save As "Excel Workbook (.xlsx)" or "CSV UTF-8 (.csv)".');
        }

        return $this->readCsv($path);
    }

    /** @return list<list<string|null>> */
    private function readCsv(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException('The file could not be read.');
        }

        $utf8 = $this->normalizeTextEncoding($raw);
        if (trim($utf8) === '') {
            throw new InvalidArgumentException('The file is empty.');
        }

        $delimiter = $this->detectCsvDelimiter($utf8);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('The file could not be read.');
        }
        fwrite($stream, $utf8);
        rewind($stream);

        $rows = [];
        while (($row = fgetcsv($stream, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($cell) => $this->cleanUtf8((string) $cell), $row);
        }
        fclose($stream);

        if ($rows === []) {
            throw new InvalidArgumentException('The file is empty.');
        }

        return $rows;
    }

    /** @return list<list<string|null>> */
    private function readHtmlTable(string $path): array
    {
        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') {
            throw new InvalidArgumentException('The Excel HTML file is empty or unreadable.');
        }

        $utf8 = $this->normalizeTextEncoding($raw);
        $prev = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $loaded = $dom->loadHTML('<?xml encoding="UTF-8">' . $utf8, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $loaded) {
            throw new InvalidArgumentException('The Excel file could not be parsed. Please save it as .xlsx or .csv.');
        }

        $rows = [];
        foreach ($dom->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $node) {
                if ($node instanceof \DOMElement && in_array(strtolower($node->tagName), ['td', 'th'], true)) {
                    $cells[] = $this->cleanUtf8($node->textContent);
                }
            }
            if ($cells !== []) {
                $rows[] = $cells;
            }
        }

        if ($rows === []) {
            throw new InvalidArgumentException('No table rows were found in the uploaded Excel file.');
        }

        return $rows;
    }

    /** @return list<list<string|null>> */
    private function readXlsx(string $path): array
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new InvalidArgumentException('Excel (.xlsx) support requires PHP zip extension. Please upload a .csv file.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new InvalidArgumentException('The Excel file could not be read. Save it as .xlsx or .csv.');
        }

        $shared = [];
        $strings = $this->zipGetEntry($zip, 'xl/sharedStrings.xml');
        if ($strings !== false) {
            $xml = $this->parseXmlSafe($strings);
            if ($xml) {
                foreach ($xml->xpath('//*[local-name()="si"]') ?: [] as $si) {
                    $text = '';
                    // Exclude phonetic <rPh> ruby nodes so Japanese/special annotations don't leak into names
                    foreach ($si->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') ?: [] as $node) {
                        $text .= (string) $node;
                    }
                    $shared[] = $this->cleanUtf8($text);
                }
            }
        }

        $sheet = $this->findFirstWorksheetXml($zip);
        $zip->close();

        if ($sheet === false) {
            throw new InvalidArgumentException('The Excel file has no readable worksheet.');
        }

        $xml = $this->parseXmlSafe($sheet);
        if (! $xml) {
            throw new InvalidArgumentException('The Excel worksheet XML could not be parsed.');
        }

        $rows = [];

        foreach ($xml->xpath('//*[local-name()="row"]') ?: [] as $rowNode) {
            $cells = [];
            $colCursor = 0;

            foreach ($rowNode->children() as $cell) {
                if ($cell->getName() !== 'c') {
                    continue;
                }

                $ref = (string) ($cell['r'] ?? '');
                $index = $ref !== '' ? $this->xlsxColumnIndex($ref) : $colCursor;
                $colCursor = $index + 1;

                $type = (string) ($cell['t'] ?? '');
                $value = '';

                if ($type === 's') {
                    $strIdx = (int) ($cell->v ?? -1);
                    $value = $shared[$strIdx] ?? '';
                } elseif ($type === 'inlineStr') {
                    foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $node) {
                        $value .= (string) $node;
                    }
                } elseif ($type === 'b') {
                    $value = ((string) ($cell->v ?? '')) === '1' ? 'TRUE' : 'FALSE';
                } elseif ($type === 'e') {
                    $value = '';
                } else {
                    $value = (string) ($cell->v ?? '');
                }

                $cells[$index] = $this->cleanUtf8($value);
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

    private function zipGetEntry(\ZipArchive $zip, string $wantedPath): string|false
    {
        $wantedPath = ltrim(str_replace('\\', '/', $wantedPath), '/');
        $direct = $zip->getFromName($wantedPath);
        if ($direct !== false) {
            return $direct;
        }

        $lowerWanted = strtolower($wantedPath);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = ltrim(str_replace('\\', '/', (string) $zip->getNameIndex($i)), '/');
            if (strtolower($name) === $lowerWanted) {
                return $zip->getFromIndex($i);
            }
        }

        return false;
    }

    private function findFirstWorksheetXml(\ZipArchive $zip): string|false
    {
        $workbookXml = $this->zipGetEntry($zip, 'xl/workbook.xml');
        $relsXml = $this->zipGetEntry($zip, 'xl/_rels/workbook.xml.rels');

        if ($workbookXml !== false && $relsXml !== false) {
            $wb = $this->parseXmlSafe($workbookXml);
            $rels = $this->parseXmlSafe($relsXml);

            if ($wb && $rels) {
                $targets = [];
                foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                    $id = (string) ($rel['Id'] ?? '');
                    $target = (string) ($rel['Target'] ?? '');
                    if ($id !== '' && $target !== '') {
                        $targets[$id] = $target;
                    }
                }

                $sheets = $wb->xpath('//*[local-name()="sheet"]') ?: [];
                $activeView = ($wb->xpath('//*[local-name()="workbookView"]') ?: [])[0] ?? null;
                $activeIdx = $activeView && isset($activeView['activeTab']) ? (int) $activeView['activeTab'] : null;

                $ordered = [];
                if ($activeIdx !== null && isset($sheets[$activeIdx])) {
                    $state = strtolower((string) ($sheets[$activeIdx]['state'] ?? ''));
                    if ($state !== 'hidden' && $state !== 'veryhidden') {
                        $ordered[] = $sheets[$activeIdx];
                    }
                }
                foreach ($sheets as $sheetNode) {
                    $state = strtolower((string) ($sheetNode['state'] ?? ''));
                    if ($state !== 'hidden' && $state !== 'veryhidden') {
                        $ordered[] = $sheetNode;
                    }
                }
                foreach ($sheets as $sheetNode) {
                    $ordered[] = $sheetNode;
                }

                foreach ($ordered as $sheetNode) {
                    $rAttrs = $sheetNode->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
                    $rid = (string) ($rAttrs['id'] ?? $sheetNode['id'] ?? '');
                    if ($rid !== '' && isset($targets[$rid])) {
                        $target = ltrim(str_replace('\\', '/', $targets[$rid]), '/');
                        if (! str_starts_with(strtolower($target), 'xl/')) {
                            $target = 'xl/' . $target;
                        }
                        $resolved = $this->zipGetEntry($zip, $target);
                        if ($resolved !== false) {
                            return $resolved;
                        }
                    }
                }
            }
        }

        $sheet = $this->zipGetEntry($zip, 'xl/worksheets/sheet1.xml');
        if ($sheet !== false) {
            return $sheet;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = ltrim(str_replace('\\', '/', (string) $zip->getNameIndex($i)), '/');
            if (preg_match('#^xl/worksheets/[^/]+\.xml$#i', $name)) {
                return $zip->getFromIndex($i);
            }
        }

        return false;
    }

    private function parseXmlSafe(string $xmlString): ?\SimpleXMLElement
    {
        // Strip invalid XML 1.0 control bytes (e.g., 0x00-0x08, 0x0B, 0x0C, 0x0E-0x1F)
        $sanitized = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xmlString) ?? $xmlString;
        $sanitized = preg_replace('/^\xEF\xBB\xBF/', '', $sanitized) ?? $sanitized;

        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($sanitized, 'SimpleXMLElement', LIBXML_NOBLANKS | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        return $xml instanceof \SimpleXMLElement ? $xml : null;
    }

    private function normalizeTextEncoding(string $bytes): string
    {
        if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
            return substr($bytes, 3);
        }

        if (str_starts_with($bytes, "\xFF\xFE")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE');
        }

        if (str_starts_with($bytes, "\xFE\xFF")) {
            return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
        }

        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        }

        return $bytes;
    }

    private function detectCsvDelimiter(string $utf8): string
    {
        $lines = preg_split('/\r\n|\r|\n/', ltrim($utf8), 10) ?: [];
        $sample = implode("\n", array_slice($lines, 0, 5));

        $counts = [
            ','  => substr_count($sample, ','),
            ';'  => substr_count($sample, ';'),
            "\t" => substr_count($sample, "\t"),
        ];

        arsort($counts);
        $top = array_key_first($counts);

        return ($top && $counts[$top] > 0) ? $top : ',';
    }

    private function cleanUtf8(?string $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $str = $this->normalizeTextEncoding($str);
        // Replace non-breaking spaces and zero-width markers commonly pasted from Excel/browsers
        $str = preg_replace('/[\x{00A0}\x{200B}\x{FEFF}]/u', ' ', $str) ?? $str;
        $str = preg_replace('/[[:cntrl:]]/u', ' ', str_replace(["\r", "\n", "\t"], ' ', $str)) ?? $str;
        $str = preg_replace('/\s+/u', ' ', $str) ?? $str;

        return trim($str);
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
        $dept = $prog ? null : ($student->program ? $this->resolveDepartment($student->program) : null);
        $inferredYear = $prog ? $this->inferYearLevel($student->program, $prog) : null;

        return [
            'found' => true,
            'student_id' => $student->student_id,
            'name' => $student->name,
            'first_name' => $student->first_name,
            'middle_name' => $student->middle_name,
            'last_name' => $student->last_name,
            'program' => $student->program,
            'department_id' => $prog?->department_id ?? $dept?->id,
            'program_id' => $prog?->id,
            'year_level' => $inferredYear,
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

        $lower = mb_strtolower(preg_replace('/\s+/u', ' ', $needle) ?? $needle, 'UTF-8');
        $cleanNeedle = trim((string) preg_replace('/\s*\([^)]+\)\s*/u', ' ', $lower));
        $cleanNeedle = preg_replace('/\s+/u', ' ', $cleanNeedle) ?? $cleanNeedle;
        $programs = Program::query()->get();

        // 1. Exact code or exact full name
        if ($exact = $programs->first(fn (Program $p) => strtolower($p->code) === $lower || mb_strtolower($p->name, 'UTF-8') === $lower)) {
            return $exact;
        }

        // 2. Prefix before " — " or " - " (e.g., "BSIT — Bachelor of Science...")
        if (preg_match('/^([A-Za-z0-9\-]+)\s*(?:—|-)\s*/u', $needle, $m)) {
            $prefixLower = strtolower(trim($m[1]));
            if ($byPrefix = $programs->first(fn (Program $p) => strtolower($p->code) === $prefixLower)) {
                return $byPrefix;
            }
        }

        // 3. Longest program code matching as a distinct word/token (also allow space instead of hyphen, e.g. "BSED MATH")
        $sortedByCodeLen = $programs->sortByDesc(fn (Program $p) => strlen($p->code));
        foreach ($sortedByCodeLen as $program) {
            $code = $program->code;
            $pattern = '/(?<![A-Za-z0-9])' . preg_quote($code, '/') . '(?![A-Za-z0-9])/i';
            if (preg_match($pattern, $needle)) {
                return $program;
            }

            if (str_contains($code, '-')) {
                $spacedPattern = '/(?<![A-Za-z0-9])' . str_replace('\-', '[\s\-]+', preg_quote($code, '/')) . '(?![A-Za-z0-9])/i';
                if (preg_match($spacedPattern, $needle)) {
                    return $program;
                }
            }
        }

        // 4. Program name with all parenthetical acronyms stripped (handles "(BSEd)", "(BIT)", "(CA)", etc.)
        foreach ($programs as $program) {
            $baseName = mb_strtolower(trim((string) preg_replace('/\s*\([^)]+\)\s*/u', ' ', $program->name)), 'UTF-8');
            $baseName = preg_replace('/\s+/u', ' ', $baseName) ?? $baseName;
            if ($baseName !== '' && (
                $cleanNeedle === $baseName
                || str_contains($cleanNeedle, $baseName)
                || str_contains($baseName, $cleanNeedle)
            )) {
                return $program;
            }
        }

        // 5. Common major shorthand variants (e.g., "BSED Mathematics", "BIT Culinary Arts", "BIT Electronics")
        $shorthand = [
            'BSED-MATH' => fn (string $s) => preg_match('/\bbsed\b/i', $s) && preg_match('/\bmath(?:ematics)?\b/i', $s),
            'BSED-SCI'  => fn (string $s) => preg_match('/\bbsed\b/i', $s) && preg_match('/\bsci(?:ence)?\b/i', $s),
            'BIT-CA'    => fn (string $s) => preg_match('/\bbit\b/i', $s) && preg_match('/\b(?:ca|culinary(?:\s+arts)?)\b/i', $s),
            'BIT-ET'    => fn (string $s) => preg_match('/\bbit\b/i', $s) && preg_match('/\b(?:et|electronics?)\b/i', $s),
        ];
        foreach ($shorthand as $code => $matcher) {
            if ($matcher($needle)) {
                if ($found = $programs->first(fn (Program $p) => strtoupper($p->code) === $code)) {
                    return $found;
                }
            }
        }

        // 6. Spelling / typo-tolerant similarity match on core discipline text (without boilerplate "Bachelor of Science in ...")
        $needleCore = $this->stripDegreeBoilerplate($cleanNeedle);
        if ($needleCore !== '' && mb_strlen($needleCore, 'UTF-8') >= 5) {
            $scored = [];
            foreach ($programs as $program) {
                $progClean = mb_strtolower(trim((string) preg_replace('/\s*\([^)]+\)\s*/u', ' ', $program->name)), 'UTF-8');
                $progClean = preg_replace('/\s+/u', ' ', $progClean) ?? $progClean;
                $progCore = $this->stripDegreeBoilerplate($progClean);

                $pctCore = 0.0;
                if ($progCore !== '') {
                    similar_text($needleCore, $progCore, $pctCore);
                    if ($needleCore === $progCore) {
                        $pctCore = 100.0;
                    } elseif (str_contains($progCore, $needleCore)) {
                        // Partial match (e.g. "secondary education" in both Math & Sci) stays tied so ambiguous majors won't guess
                        $pctCore = 90.0;
                    }
                }

                $scored[] = [
                    'program' => $program,
                    'score' => $pctCore,
                ];
            }

            usort($scored, fn (array $a, array $b) => $b['score'] <=> $a['score']);
            $best = $scored[0] ?? null;
            $second = $scored[1] ?? null;

            if ($best && $best['score'] >= 80.0 && (! $second || ($best['score'] - $second['score']) >= 5.0)) {
                return $best['program'];
            }
        }

        return null;
    }

    /**
     * Resolve a Department when the whitelist program names a department or general degree without major
     * (e.g., "Bachelor of Science in Industrial Technology" or "Bachelor of Secondary Education").
     */
    public function resolveDepartment(?string $rawProgram): ?Department
    {
        $needle = trim((string) $rawProgram);
        if ($needle === '') {
            return null;
        }

        $lower = mb_strtolower(preg_replace('/\s+/u', ' ', $needle) ?? $needle, 'UTF-8');
        $cleanNeedle = preg_replace('/\s*\([^)]+\)\s*/u', ' ', $lower) ?? $lower;
        $cleanNeedle = $this->stripDegreeBoilerplate(
            preg_replace('/\b(?:department|dept)\b/iu', ' ', $cleanNeedle) ?? $cleanNeedle
        );

        $departments = Department::query()->get();

        // 1. Exact code or full name
        if ($exact = $departments->first(fn (Department $d) => strtolower($d->code) === $lower || mb_strtolower($d->name, 'UTF-8') === $lower)) {
            return $exact;
        }

        if ($cleanNeedle === '' || mb_strlen($cleanNeedle, 'UTF-8') < 4) {
            return null;
        }

        // 2. If all programs sharing a code prefix or core discipline phrase belong to one department, return it
        $matchingPrograms = Program::query()->get()->filter(function (Program $p) use ($lower, $cleanNeedle) {
            $codePrefix = strtolower(explode('-', $p->code)[0]);
            if ($codePrefix !== '' && preg_match('/(?<![A-Za-z0-9])' . preg_quote($codePrefix, '/') . '(?![A-Za-z0-9])/i', $lower)) {
                return true;
            }
            $progClean = mb_strtolower(trim((string) preg_replace('/\s*\([^)]+\)\s*/u', ' ', $p->name)), 'UTF-8');
            $progCore = $this->stripDegreeBoilerplate(preg_replace('/\s+/u', ' ', $progClean) ?? $progClean);
            return $progCore !== '' && (str_contains($progCore, $cleanNeedle) || str_contains($cleanNeedle, $progCore));
        });
        $uniqueDeptIds = $matchingPrograms->pluck('department_id')->unique()->values();
        if ($uniqueDeptIds->count() === 1) {
            return $departments->firstWhere('id', $uniqueDeptIds->first());
        }

        // 3. Compare stripped discipline words against department names
        $best = null;
        $bestScore = 0.0;
        foreach ($departments as $department) {
            $deptClean = mb_strtolower(preg_replace('/\s*\([^)]+\)\s*/u', ' ', $department->name) ?? $department->name, 'UTF-8');
            $deptClean = preg_replace('/\b(?:department|dept|of|the)\b/iu', ' ', $deptClean) ?? $deptClean;
            $deptClean = trim(preg_replace('/\s+/u', ' ', $deptClean) ?? $deptClean);

            if ($deptClean === '') {
                continue;
            }

            if ($cleanNeedle === $deptClean || str_contains($cleanNeedle, $deptClean) || str_contains($deptClean, $cleanNeedle)) {
                return $department;
            }

            $pct = 0.0;
            similar_text($cleanNeedle, $deptClean, $pct);
            if ($pct > $bestScore) {
                $bestScore = $pct;
                $best = $department;
            }
        }

        return $bestScore >= 80.0 ? $best : null;
    }

    private function stripDegreeBoilerplate(string $text): string
    {
        $cleaned = preg_replace('/\b(?:bachelor|bachloer|bachelors|bsc|bs|of|in|the|major|science|scient|scince|sciences)\b/iu', ' ', $text) ?? $text;
        $cleaned = preg_replace('/\s+/u', ' ', $cleaned) ?? $cleaned;

        return trim($cleaned);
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
        if (isset($map['first_name'], $map['last_name'])) {
            return [
                'first_name' => $this->cell($row, $map['first_name']),
                'middle_name' => isset($map['middle_name']) ? $this->cell($row, $map['middle_name']) : '',
                'last_name' => $this->cell($row, $map['last_name']),
            ];
        }

        $full = isset($map['name']) ? $this->cell($row, $map['name']) : '';

        return PersonName::split($full);
    }

    /**
     * Locate the header row anywhere in the first 30 rows of the spreadsheet,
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

        $searchLimit = min(count($rows), 30);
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
        $header = mb_strtolower($this->cleanUtf8($header), 'UTF-8');
        $header = str_replace(['_', '-', '/', '.', ',', ':', ';', '(', ')'], ' ', $header);
        $header = preg_replace('/\s+/u', ' ', $header) ?? $header;

        return trim($header);
    }

    /** @param  list<string|null>  $row */
    private function rowIsBlank(array $row): bool
    {
        foreach ($row as $cell) {
            if ($this->cleanUtf8((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /** @param  list<string|null>  $row */
    private function cell(array $row, int $index): string
    {
        return isset($row[$index]) ? $this->cleanUtf8((string) $row[$index]) : '';
    }
}
