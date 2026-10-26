<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\CRM;

use ZipArchive;
use SimpleXMLElement;
use RuntimeException;
use InvalidArgumentException;

/**
 * Service to parse CRM workbook files (.xlsx, .csv, or row arrays).
 */
class CrmWorkbookParser {

    /**
     * Parse workbook from file path or array.
     *
     * @param string|array $source File path or parsed rows array.
     * @return array Array of normalized row records.
     */
    public function parse($source): array {
        if (is_array($source)) {
            return $this->normalizeRows($source);
        }

        if (!is_string($source) || !file_exists($source)) {
            throw new InvalidArgumentException("CRM workbook file not found: " . (is_string($source) ? $source : gettype($source)));
        }

        $ext = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            return $this->parseCsv($source);
        }

        if ($ext === 'xlsx') {
            return $this->parseXlsx($source);
        }

        // Try JSON if applicable
        $json = file_get_contents($source);
        $decoded = json_decode((string)$json, true);
        if (is_array($decoded)) {
            return $this->normalizeRows($decoded);
        }

        throw new RuntimeException("Unsupported file format for CRM workbook: .{$ext}");
    }

    /**
     * Parse uploaded file with explicit format validation.
     *
     * @param string $tmpPath Path to uploaded temporary file.
     * @param string $format Explicitly validated format ('xlsx' or 'csv').
     * @param array $options Additional parsing options.
     * @return array Normalized rows array.
     */
    public function parseUploadedFile(string $tmpPath, string $format, array $options = []): array {
        if (!file_exists($tmpPath) || !is_readable($tmpPath)) {
            throw new InvalidArgumentException("Uploaded file cannot be read from path: {$tmpPath}");
        }

        $fmt = strtolower(trim($format));

        if ($fmt === 'xlsx') {
            // Validate XLSX magic bytes: PK\x03\x04
            $fh = fopen($tmpPath, 'rb');
            if (!$fh) {
                throw new RuntimeException("Failed to open uploaded XLSX file for reading.");
            }
            $header = fread($fh, 4);
            fclose($fh);

            if ($header !== "PK\x03\x04") {
                throw new InvalidArgumentException("Invalid XLSX file format: magic bytes mismatch. Uploaded file is not a valid Excel OpenXML document.");
            }

            return $this->parseXlsx($tmpPath);
        }

        if ($fmt === 'csv') {
            // Validate CSV: ensure readable plain text with header
            $fh = fopen($tmpPath, 'r');
            if (!$fh) {
                throw new RuntimeException("Failed to open uploaded CSV file for reading.");
            }
            $firstLine = fgets($fh);
            fclose($fh);

            if ($firstLine === false || trim($firstLine) === '') {
                throw new InvalidArgumentException("Invalid CSV file: file is empty or contains no headers.");
            }

            return $this->parseCsv($tmpPath);
        }

        throw new InvalidArgumentException("Unsupported upload format '{$format}'. Only 'xlsx' and 'csv' are accepted.");
    }

    /**
     * Parse native .xlsx file using ZipArchive and XML parsing.
     */
    public function parseXlsx(string $filePath): array {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException("ZipArchive extension required to parse XLSX workbooks.");
        }

        $zip = new ZipArchive();
        $res = $zip->open($filePath);
        if ($res !== true) {
            throw new RuntimeException("Failed to open XLSX file: code {$res}");
        }

        // 1. Locate workbook.xml to identify sheet names
        $workbookXmlContent = $zip->getFromName('xl/workbook.xml');
        if (!$workbookXmlContent) {
            $zip->close();
            throw new RuntimeException("Corrupt XLSX: xl/workbook.xml not found.");
        }

        $workbookXml = @simplexml_load_string($workbookXmlContent);
        $sheetTargets = []; // sheetName => sheetPath

        // Read relationships to map r:id to target file
        $relsXmlContent = $zip->getFromName('xl/_rels/workbook.xml.rels');
        $relMap = [];
        if ($relsXmlContent) {
            $relsXml = @simplexml_load_string($relsXmlContent);
            if ($relsXml && isset($relsXml->Relationship)) {
                foreach ($relsXml->Relationship as $rel) {
                    $relMap[(string)$rel['Id']] = (string)$rel['Target'];
                }
            }
        }

        if ($workbookXml && isset($workbookXml->sheets->sheet)) {
            foreach ($workbookXml->sheets->sheet as $s) {
                $name = (string)$s['name'];
                $rId = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target = $relMap[$rId] ?? '';
                if ($target) {
                    $target = ltrim($target, '/');
                    if (strpos($target, 'worksheets/') === 0) {
                        $target = 'xl/' . $target;
                    } elseif (strpos($target, 'xl/') !== 0) {
                        $target = 'xl/' . $target;
                    }
                    $sheetTargets[$name] = $target;
                }
            }
        }

        // Choose CRM sheet, falling back to first sheet
        $targetSheetFile = $sheetTargets['CRM'] ?? reset($sheetTargets);
        if (!$targetSheetFile) {
            $targetSheetFile = 'xl/worksheets/sheet4.xml';
        }

        $sheetXmlContent = $zip->getFromName($targetSheetFile);
        if (!$sheetXmlContent) {
            // fallback to sheet1
            $targetSheetFile = 'xl/worksheets/sheet1.xml';
            $sheetXmlContent = $zip->getFromName($targetSheetFile);
        }

        if (!$sheetXmlContent) {
            $zip->close();
            throw new RuntimeException("No valid worksheet found in XLSX file.");
        }

        // Read sharedStrings if present
        $sharedStrings = [];
        $ssContent = $zip->getFromName('xl/sharedStrings.xml');
        if ($ssContent) {
            $ssXml = @simplexml_load_string($ssContent);
            if ($ssXml && isset($ssXml->si)) {
                foreach ($ssXml->si as $si) {
                    $sharedStrings[] = (string)($si->t ?? '');
                }
            }
        }

        $zip->close();

        // 2. Parse sheet XML rows
        return $this->parseSheetXml($sheetXmlContent, $sharedStrings);
    }

    /**
     * Parse worksheet XML content.
     */
    protected function parseSheetXml(string $xmlContent, array $sharedStrings = []): array {
        $sheetXml = @simplexml_load_string($xmlContent);
        if (!$sheetXml || !isset($sheetXml->sheetData->row)) {
            return [];
        }

        $rawRows = [];
        $headerMap = []; // colLetter => Header Name
        $headerFound = false;

        foreach ($sheetXml->sheetData->row as $rowNode) {
            $rowNum = (int)$rowNode['r'];
            $cells = [];

            foreach ($rowNode->c as $cell) {
                $ref = (string)$cell['r'];
                $col = preg_replace('/\d+/', '', $ref);
                $type = (string)($cell['t'] ?? '');

                $val = '';
                if ($type === 'inlineStr' && isset($cell->is->t)) {
                    $val = (string)$cell->is->t;
                } elseif ($type === 's' && isset($cell->v)) {
                    $idx = (int)$cell->v;
                    $val = $sharedStrings[$idx] ?? '';
                } elseif (isset($cell->v)) {
                    $val = (string)$cell->v;
                }

                $cells[$col] = trim($val);
            }

            // Identify header row: contains "Lead ID" or "Student Name"
            if (!$headerFound) {
                $valuesLower = array_map('strtolower', array_values($cells));
                if (in_array('lead id', $valuesLower, true) || in_array('student name', $valuesLower, true)) {
                    $headerMap = $cells;
                    $headerFound = true;
                    continue;
                }
            }

            if ($headerFound && !empty($cells)) {
                $namedRow = [];
                foreach ($cells as $col => $val) {
                    $header = $headerMap[$col] ?? $col;
                    $namedRow[$header] = $val;
                }
                $namedRow['_row_index'] = $rowNum;
                $rawRows[] = $namedRow;
            }
        }

        return $this->normalizeRows($rawRows);
    }

    /**
     * Parse CSV file.
     */
    public function parseCsv(string $filePath): array {
        $handle = fopen($filePath, 'r');
        if (!$handle) {
            throw new RuntimeException("Cannot open CSV file for reading: {$filePath}");
        }

        $rawRows = [];
        $headers = null;
        $rowNum = 1;

        while (($data = fgetcsv($handle, 10000, ',')) !== false) {
            if ($headers === null) {
                $headers = $data;
                $rowNum++;
                continue;
            }

            $namedRow = [];
            foreach ($headers as $idx => $header) {
                $namedRow[trim($header)] = isset($data[$idx]) ? trim($data[$idx]) : '';
            }
            $namedRow['_row_index'] = $rowNum++;
            $rawRows[] = $namedRow;
        }

        fclose($handle);
        return $this->normalizeRows($rawRows);
    }

    /**
     * Normalize rows into canonical CRM import records.
     */
    public function normalizeRows(array $rawRows): array {
        $normalized = [];

        foreach ($rawRows as $idx => $r) {
            $rowNum = (int)($r['_row_index'] ?? ($idx + 1));

            // Extract lead ID (checking various common column names)
            $leadId = trim((string)($r['Lead ID'] ?? $r['lead_id'] ?? $r['Unified ID'] ?? $r['unified_id'] ?? ''));

            // Extract student info
            $studentName = trim((string)($r['Student Name'] ?? $r['student_name'] ?? $r['Name'] ?? ''));
            $studentPhone = trim((string)($r['Student Phone'] ?? $r['student_phone'] ?? $r['Phone'] ?? ''));
            $studentEmail = trim((string)($r['Student Email'] ?? $r['student_email'] ?? $r['Email'] ?? ''));

            // Extract parent info
            $parentName = trim((string)($r['Parent Name'] ?? $r['parent_name'] ?? ''));
            $parentPhone = trim((string)($r['Parent Phone'] ?? $r['parent_phone'] ?? ''));

            // Academic metadata
            $class = trim((string)($r['Class'] ?? $r['class'] ?? ''));
            $exam = trim((string)($r['Exam'] ?? $r['exam'] ?? ''));
            $leadSource = trim((string)($r['Lead Source'] ?? $r['lead_source'] ?? ''));
            $leadState = trim((string)($r['State'] ?? $r['Lifecycle Stage'] ?? $r['state'] ?? ''));
            $notes = trim((string)($r['Notes'] ?? $r['notes'] ?? ''));

            // Informational payment/access notes (NEVER grant entitlements)
            $paymentNotes = [
                'standard_fee'     => $r['Standard Fee'] ?? $r['standard_fee'] ?? '',
                'amount_paid'      => $r['Amount Paid'] ?? $r['amount_paid'] ?? '',
                'payment_status'   => $r['Payment Status'] ?? $r['payment_status'] ?? '',
                'payment_method'   => $r['Payment Method'] ?? $r['payment_method'] ?? '',
                'transaction_utr'  => $r['Transaction / UTR'] ?? $r['transaction_utr'] ?? '',
            ];
            $accessNotes = [
                'access_status'     => $r['Access Status'] ?? $r['access_status'] ?? '',
                'onboarding_status' => $r['Onboarding Status'] ?? $r['onboarding_status'] ?? '',
                'activation_status' => $r['Activation Status'] ?? $r['activation_status'] ?? '',
            ];

            // 1. Detect Ignored Sample Row
            $isSample = false;
            if (
                strpos(strtoupper($leadId), 'SAMPLE') !== false ||
                strpos(strtoupper($studentName), 'EXAMPLE') !== false ||
                strpos(strtoupper($notes), 'SAMPLE ROW') !== false ||
                strpos(strtoupper($notes), 'DELETE BEFORE PRODUCTION') !== false
            ) {
                $isSample = true;
            }

            // 2. Detect Ignored Blank Row (empty name, phone, email)
            $isBlank = false;
            if (empty($studentName) && empty($studentPhone) && empty($studentEmail) && empty($parentName) && empty($parentPhone)) {
                $isBlank = true;
            }

            $normalized[] = [
                'row_index'       => $rowNum,
                'lead_id'         => $leadId,
                'student_name'    => $studentName,
                'student_phone'   => $studentPhone,
                'student_email'   => $studentEmail,
                'parent_name'     => $parentName,
                'parent_phone'    => $parentPhone,
                'class'           => $class,
                'exam'            => $exam,
                'lead_source'     => $leadSource,
                'lead_state'      => $leadState,
                'notes'           => $notes,
                'payment_notes'   => $paymentNotes,
                'access_notes'    => $accessNotes,
                'is_blank'        => $isBlank,
                'is_sample'       => $isSample,
                'raw_data'        => $r,
            ];
        }

        return $normalized;
    }
}
