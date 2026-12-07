<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

use CNM\Dashboard\Database\CheckpointRepository;
use CNM\Dashboard\Database\CourseRepository;
use CNM\Dashboard\Services\Media\MediaProviderFactory;
use InvalidArgumentException;
use wpdb;

/**
 * Bulk CSV/JSON/LaTeX Curriculum Importer Service
 *
 * Supports two validated, idempotent import pipelines:
 * 1. `mcq`: Bulk MCQs & Numerical/Multi-Correct/Assertion-Reason questions with balanced LaTeX validation,
 *    bilingual EN/HI stems, PYQ year & difficulty metadata, dry-run preview, and idempotent commit into
 *    `wp_cnm_checkpoint_questions` (plus `wp_cnm_cbt_questions` when present).
 * 2. `lectures`: Bulk multi-lecture chapter playlists adding/updating sequenced lectures, media references,
 *    and PDF/caption attachments per chapter.
 */
class BulkCurriculumImporterService
{
    public const SUPPORTED_QUESTION_TYPES = [
        'mcq_single',
        'numerical',
        'multi_correct',
        'assertion_reason',
    ];

    public const SUPPORTED_DIFFICULTIES = [
        'easy',
        'medium',
        'hard',
    ];

    protected wpdb $wpdb;
    protected ?CourseRepository $courseRepo;
    protected ?CheckpointRepository $checkpointRepo;

    public function __construct(
        ?CourseRepository $courseRepo = null,
        ?CheckpointRepository $checkpointRepo = null,
        ?wpdb $wpdb = null
    ) {
        $this->wpdb = $wpdb ?? $GLOBALS['wpdb'];
        $this->courseRepo = $courseRepo ?? (function_exists('cnm_app') ? cnm_app(CourseRepository::class) : null);
        $this->checkpointRepo = $checkpointRepo ?? (function_exists('cnm_app') ? cnm_app(CheckpointRepository::class) : null);
    }

    /**
     * Validate balanced LaTeX delimiters (`$...$`, `$$...$$`, `\(...\)`, `\[...\]`, and `{...}` inside math spans).
     *
     * @param string $text
     * @return array{valid: bool, errors: array<string>}
     */
    public function validateLatexDelimiters(string $text): array
    {
        $errors = [];
        if ($text === '') {
            return ['valid' => true, 'errors' => []];
        }

        // Remove escaped dollar signs (\$) so currency literals do not trigger false positives
        $sanitized = (string) preg_replace('/\\\\\$/', '', $text);

        // 1. Check display math `$$...$$` count (must be even)
        $displayMatches = [];
        $displayCount = preg_match_all('/\$\$/', $sanitized, $displayMatches);
        if ($displayCount % 2 !== 0) {
            $errors[] = 'Unbalanced display LaTeX delimiter ($$).';
        }

        // Remove display math pairs and inspect remaining inline `$` delimiters
        $withoutDisplay = (string) preg_replace('/\$\$.*?\$\$/s', '', $sanitized);
        $withoutDisplay = str_replace('$$', '', $withoutDisplay);
        $inlineCount = substr_count($withoutDisplay, '$');
        if ($inlineCount % 2 !== 0) {
            $errors[] = 'Unbalanced inline LaTeX delimiter ($).';
        }

        // 2. Check `\(...\)` and `\[...\]` balance
        $openParen  = substr_count($text, '\\(');
        $closeParen = substr_count($text, '\\)');
        if ($openParen !== $closeParen) {
            $errors[] = 'Unbalanced LaTeX inline delimiter (\\( ... \\)).';
        }

        $openBracket  = substr_count($text, '\\[');
        $closeBracket = substr_count($text, '\\]');
        if ($openBracket !== $closeBracket) {
            $errors[] = 'Unbalanced LaTeX display delimiter (\\[ ... \\]).';
        }

        // 3. Check `{...}` balance inside valid `$...$` and `$$...$$` spans
        if (empty($errors)) {
            $mathSpans = [];
            if (preg_match_all('/\$\$(.+?)\$\$|\$([^$]+?)\$/s', $sanitized, $mathSpans)) {
                foreach ($mathSpans[0] as $span) {
                    $cleanSpan = str_replace(['\\{', '\\}'], '', $span);
                    $depth = 0;
                    $len = strlen($cleanSpan);
                    for ($i = 0; $i < $len; $i++) {
                        if ($cleanSpan[$i] === '{') {
                            $depth++;
                        } elseif ($cleanSpan[$i] === '}') {
                            $depth--;
                            if ($depth < 0) {
                                $errors[] = 'Unexpected closing brace } inside LaTeX expression.';
                                break 2;
                            }
                        }
                    }
                    if ($depth !== 0) {
                        $errors[] = 'Unclosed brace { inside LaTeX expression.';
                        break;
                    }
                }
            }
        }

        return [
            'valid'  => empty($errors),
            'errors' => $errors,
        ];
    }

    /**
     * Parse raw CSV or JSON payload into an indexed array of associative rows.
     *
     * @param string|array<int, array<string, mixed>> $payload
     * @param string                                  $format  'auto' | 'csv' | 'json'
     * @return array{format: string, rows: array<int, array<string, mixed>>, parse_error: ?string}
     */
    public function parsePayload($payload, string $format = 'auto'): array
    {
        if (is_array($payload)) {
            // Support either direct list of rows or wrapped ['rows' => [...]] / ['questions' => [...]] / ['lectures' => [...]]
            if (isset($payload['rows']) && is_array($payload['rows'])) {
                $rows = array_values($payload['rows']);
            } elseif (isset($payload['questions']) && is_array($payload['questions'])) {
                $rows = array_values($payload['questions']);
            } elseif (isset($payload['lectures']) && is_array($payload['lectures'])) {
                $rows = array_values($payload['lectures']);
            } else {
                $rows = array_values($payload);
            }
            return ['format' => 'json', 'rows' => $rows, 'parse_error' => null];
        }

        $raw = trim((string) $payload);
        // Strip UTF-8 BOM if present
        $raw = (string) preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        if ($raw === '') {
            return ['format' => $format, 'rows' => [], 'parse_error' => 'Payload is empty.'];
        }

        $detected = strtolower(trim($format));
        if ($detected === '' || $detected === 'auto') {
            $firstChar = $raw[0];
            $detected = ($firstChar === '[' || $firstChar === '{') ? 'json' : 'csv';
        }

        if ($detected === 'json') {
            $decoded = json_decode($raw, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                return [
                    'format'      => 'json',
                    'rows'        => [],
                    'parse_error' => 'Invalid JSON payload: ' . json_last_error_msg(),
                ];
            }
            if (isset($decoded['rows']) && is_array($decoded['rows'])) {
                $rows = array_values($decoded['rows']);
            } elseif (isset($decoded['questions']) && is_array($decoded['questions'])) {
                $rows = array_values($decoded['questions']);
            } elseif (isset($decoded['lectures']) && is_array($decoded['lectures'])) {
                $rows = array_values($decoded['lectures']);
            } elseif (array_is_list($decoded)) {
                $rows = $decoded;
            } else {
                $rows = [$decoded];
            }
            return ['format' => 'json', 'rows' => $rows, 'parse_error' => null];
        }

        // CSV parsing with proper multiline quoted field handling via php://temp
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return ['format' => 'csv', 'rows' => [], 'parse_error' => 'Unable to open memory stream for CSV parsing.'];
        }
        fwrite($stream, $raw);
        rewind($stream);

        $headers = fgetcsv($stream, 0, ',', '"', '\\');
        if (!is_array($headers) || empty($headers)) {
            fclose($stream);
            return ['format' => 'csv', 'rows' => [], 'parse_error' => 'CSV header row is missing or invalid.'];
        }

        $cleanHeaders = array_map(static function ($h): string {
            return strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h)));
        }, $headers);

        $rows = [];
        while (($csvRow = fgetcsv($stream, 0, ',', '"', '\\')) !== false) {
            if (count($csvRow) === 1 && trim((string) ($csvRow[0] ?? '')) === '') {
                continue;
            }
            $assoc = [];
            foreach ($cleanHeaders as $idx => $key) {
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = isset($csvRow[$idx]) ? trim((string) $csvRow[$idx]) : '';
            }
            $rows[] = $assoc;
        }
        fclose($stream);

        return ['format' => 'csv', 'rows' => $rows, 'parse_error' => null];
    }

    /**
     * Run dry-run preview and row-by-row validation for MCQ or multi-lecture payloads.
     *
     * @param string       $importType 'mcq' | 'lectures'
     * @param string|array $payload
     * @param string       $format     'auto' | 'csv' | 'json'
     * @param array        $context    Optional default targets: ['course_id' => int, 'section_id' => int, 'lesson_id' => int]
     * @return array<string, mixed>
     */
    public function previewImport(string $importType, $payload, string $format = 'auto', array $context = []): array
    {
        $type = strtolower(trim($importType));
        if (!in_array($type, ['mcq', 'lectures'], true)) {
            throw new InvalidArgumentException("Unsupported import_type '{$importType}'. Expected 'mcq' or 'lectures'.");
        }

        $parsed = $this->parsePayload($payload, $format);
        if ($parsed['parse_error'] !== null) {
            return [
                'success'      => false,
                'dry_run'      => true,
                'import_type'  => $type,
                'format'       => $parsed['format'],
                'total_rows'   => 0,
                'valid_rows'   => 0,
                'invalid_rows' => 0,
                'rows'         => [],
                'errors'       => [['row' => 0, 'field' => 'payload', 'message' => $parsed['parse_error']]],
            ];
        }

        $evaluatedRows = [];
        $allErrors = [];
        $validCount = 0;
        $invalidCount = 0;

        foreach ($parsed['rows'] as $index => $rawRow) {
            $rowNum = $index + 1;
            if (!is_array($rawRow)) {
                $invalidCount++;
                $err = ['row' => $rowNum, 'field' => 'row', 'message' => 'Row must be an object/record.'];
                $allErrors[] = $err;
                $evaluatedRows[] = ['row' => $rowNum, 'valid' => false, 'errors' => [$err['message']], 'normalized' => null];
                continue;
            }

            $eval = ($type === 'mcq')
                ? $this->normalizeAndValidateMcqRow($rawRow, $rowNum, $context)
                : $this->normalizeAndValidateLectureRow($rawRow, $rowNum, $context);

            if ($eval['valid']) {
                $validCount++;
            } else {
                $invalidCount++;
                foreach ($eval['field_errors'] as $fe) {
                    $allErrors[] = ['row' => $rowNum, 'field' => $fe['field'], 'message' => $fe['message']];
                }
            }

            $evaluatedRows[] = [
                'row'        => $rowNum,
                'valid'      => $eval['valid'],
                'errors'     => array_map(static fn($e) => $e['field'] . ': ' . $e['message'], $eval['field_errors']),
                'normalized' => $eval['normalized'],
            ];
        }

        return [
            'success'      => ($invalidCount === 0 && $validCount > 0),
            'can_commit'   => ($validCount > 0),
            'dry_run'      => true,
            'import_type'  => $type,
            'format'       => $parsed['format'],
            'total_rows'   => count($parsed['rows']),
            'valid_rows'   => $validCount,
            'invalid_rows' => $invalidCount,
            'rows'         => $evaluatedRows,
            'errors'       => $allErrors,
        ];
    }

    /**
     * Commit a validated bulk import idempotently into the database.
     *
     * @param string       $importType 'mcq' | 'lectures'
     * @param string|array $payload
     * @param string       $format     'auto' | 'csv' | 'json'
     * @param array        $context    Optional defaults: ['course_id' => int, 'section_id' => int, 'lesson_id' => int, 'skip_invalid' => bool, 'user_id' => int]
     * @return array<string, mixed>
     */
    public function commitImport(string $importType, $payload, string $format = 'auto', array $context = []): array
    {
        $preview = $this->previewImport($importType, $payload, $format, $context);
        $skipInvalid = !empty($context['skip_invalid']);

        if ($preview['valid_rows'] === 0) {
            return array_merge($preview, [
                'dry_run'   => false,
                'committed' => false,
                'inserted'  => 0,
                'updated'   => 0,
                'skipped'   => $preview['invalid_rows'],
                'message'   => 'No valid rows to commit.',
            ]);
        }

        if ($preview['invalid_rows'] > 0 && !$skipInvalid) {
            return array_merge($preview, [
                'dry_run'   => false,
                'committed' => false,
                'inserted'  => 0,
                'updated'   => 0,
                'skipped'   => $preview['invalid_rows'],
                'message'   => 'Import blocked due to validation errors. Fix invalid rows or pass skip_invalid=true.',
            ]);
        }

        if ($preview['import_type'] === 'mcq') {
            return $this->commitMcqRows($preview, $context);
        }

        return $this->commitLectureRows($preview, $context);
    }

    /**
     * Generate downloadable CSV or JSON sample templates for admin curriculum studio.
     *
     * @return array{filename: string, mime_type: string, content: string, import_type: string, format: string}
     */
    public function getSampleTemplate(string $importType = 'mcq', string $format = 'csv'): array
    {
        $type = strtolower(trim($importType)) === 'lectures' ? 'lectures' : 'mcq';
        $fmt  = strtolower(trim($format)) === 'json' ? 'json' : 'csv';

        if ($type === 'mcq') {
            $sampleRows = [
                [
                    'question_type'  => 'mcq_single',
                    'stem_en'        => 'A block of mass $m = 2\\,\\text{kg}$ accelerates at $a = 3\\,\\text{m/s}^2$. Find the net force $F$.',
                    'stem_hi'        => 'द्रव्यमान $m = 2\\,\\text{kg}$ का एक ब्लॉक $a = 3\\,\\text{m/s}^2$ से त्वरित होता है। कुल बल $F$ ज्ञात करें।',
                    'options'        => 'A:$4\\,\\text{N}$|B:$6\\,\\text{N}$|C:$8\\,\\text{N}$|D:$12\\,\\text{N}$',
                    'correct_answer' => 'B',
                    'solution_en'    => 'By Newton\'s Second Law, $F = m a = 2 \\times 3 = 6\\,\\text{N}$.',
                    'chapter_key'    => 'laws-of-motion',
                    'pyq_year'       => '2023',
                    'difficulty'     => 'easy',
                ],
                [
                    'question_type'  => 'numerical',
                    'stem_en'        => 'Calculate the kinetic energy (in Joules) of a $4\\,\\text{kg}$ body moving at $v = 5\\,\\text{m/s}$ using $K = \\frac{1}{2}mv^2$.',
                    'stem_hi'        => '$v = 5\\,\\text{m/s}$ से गतिमान $4\\,\\text{kg}$ पिंड की गतिज ऊर्जा (जूल में) ज्ञात करें।',
                    'options'        => '',
                    'correct_answer' => '50',
                    'solution_en'    => '$K = \\frac{1}{2}(4)(5^2) = 50\\,\\text{J}$.',
                    'chapter_key'    => 'work-energy-and-power',
                    'pyq_year'       => '2024',
                    'difficulty'     => 'medium',
                ],
            ];
        } else {
            $sampleRows = [
                [
                    'course_id'        => '1907',
                    'section_id'       => '',
                    'chapter_key'      => 'kinematics',
                    'title'            => 'Lecture 01: Relative Velocity in 1D & 2D',
                    'description'      => 'Frame-of-reference kinematics derivations and river-boat shortcuts.',
                    'video_reference'  => 'kinematics_lec01.mp4',
                    'duration_seconds' => '1800',
                    'pdf_url'          => 'kinematics_lec01_notes.pdf',
                    'pdf_title'        => 'Relative Motion Formula & Notes',
                    'captions_url'     => '',
                    'sort_order'       => '1',
                    'status'           => 'published',
                ],
                [
                    'course_id'        => '1907',
                    'section_id'       => '',
                    'chapter_key'      => 'kinematics',
                    'title'            => 'Lecture 02: Projectile Motion on Inclined Plane',
                    'description'      => 'Time of flight, range maximization, and JEE PYQ patterns.',
                    'video_reference'  => 'kinematics_lec02.mp4',
                    'duration_seconds' => '2100',
                    'pdf_url'          => 'kinematics_lec02_notes.pdf',
                    'pdf_title'        => 'Inclined Projectile Derivation Sheet',
                    'captions_url'     => '',
                    'sort_order'       => '2',
                    'status'           => 'published',
                ],
            ];
        }

        if ($fmt === 'json') {
            return [
                'filename'    => "cnm-bulk-{$type}-template.json",
                'mime_type'   => 'application/json',
                'content'     => (string) wp_json_encode($sampleRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'import_type' => $type,
                'format'      => 'json',
            ];
        }

        $stream = fopen('php://temp', 'r+');
        $headers = array_keys($sampleRows[0]);
        fputcsv($stream, $headers);
        foreach ($sampleRows as $r) {
            fputcsv($stream, array_values($r));
        }
        rewind($stream);
        $csvContent = (string) stream_get_contents($stream);
        fclose($stream);

        return [
            'filename'    => "cnm-bulk-{$type}-template.csv",
            'mime_type'   => 'text/csv',
            'content'     => $csvContent,
            'import_type' => $type,
            'format'      => 'csv',
        ];
    }

    /**
     * Normalize and validate a single MCQ / Question row.
     */
    protected function normalizeAndValidateMcqRow(array $raw, int $rowNum, array $context): array
    {
        $errors = [];

        $qType = strtolower(trim((string) ($raw['question_type'] ?? ($raw['type'] ?? 'mcq_single'))));
        if ($qType === '') {
            $qType = 'mcq_single';
        }
        if (!in_array($qType, self::SUPPORTED_QUESTION_TYPES, true)) {
            $errors[] = ['field' => 'question_type', 'message' => "Unsupported question_type '{$qType}'."];
        }

        $stemEn = trim((string) ($raw['stem_en'] ?? ($raw['question_text'] ?? '')));
        $stemHi = trim((string) ($raw['stem_hi'] ?? ''));
        $solutionEn = trim((string) ($raw['solution_en'] ?? ($raw['explanation'] ?? '')));
        $solutionHi = trim((string) ($raw['solution_hi'] ?? ''));
        $hint = trim((string) ($raw['hint'] ?? ''));
        $correctAnswer = trim((string) ($raw['correct_answer'] ?? ($raw['correct_choice_id'] ?? ($raw['correct_choice'] ?? ''))));
        $chapterKey = sanitize_text_field(trim((string) ($raw['chapter_key'] ?? ($context['chapter_key'] ?? ''))));
        $pyqYear = isset($raw['pyq_year']) && trim((string) $raw['pyq_year']) !== '' ? (int) $raw['pyq_year'] : null;
        $difficulty = strtolower(trim((string) ($raw['difficulty'] ?? 'medium')));
        if ($difficulty === '') {
            $difficulty = 'medium';
        }
        if (!in_array($difficulty, self::SUPPORTED_DIFFICULTIES, true)) {
            $errors[] = ['field' => 'difficulty', 'message' => "Difficulty must be easy, medium, or hard (got '{$difficulty}')."];
        }
        if ($pyqYear !== null && ($pyqYear < 1970 || $pyqYear > 2035)) {
            $errors[] = ['field' => 'pyq_year', 'message' => "PYQ year '{$pyqYear}' is outside valid range (1970-2035)."];
        }

        if ($stemEn === '') {
            $errors[] = ['field' => 'stem_en', 'message' => 'Question stem (stem_en) is required.'];
        }
        if ($correctAnswer === '') {
            $errors[] = ['field' => 'correct_answer', 'message' => 'Correct answer (correct_answer) is required.'];
        }

        // Parse options from array, JSON string, pipe-separated `A:...|B:...`, or option_a..option_d columns
        $options = $this->parseQuestionOptions($raw);
        if ($qType !== 'numerical') {
            if (count($options) < 2) {
                $errors[] = ['field' => 'options', 'message' => "Question type '{$qType}' requires at least 2 options."];
            } else {
                $optionIds = array_map(static fn($o) => strtoupper((string) $o['id']), $options);
                $answerTokens = ($qType === 'multi_correct')
                    ? array_filter(array_map(static fn($t) => strtoupper(trim($t)), preg_split('/[,;|]+/', $correctAnswer) ?: []))
                    : [strtoupper($correctAnswer)];

                foreach ($answerTokens as $tok) {
                    if (!in_array($tok, $optionIds, true)) {
                        $errors[] = ['field' => 'correct_answer', 'message' => "Correct answer '{$tok}' does not match available option IDs (" . implode(', ', $optionIds) . ').'];
                    }
                }
            }
        } else {
            // Numerical answer must contain numeric value (allows exact decimal or range like 4.5-4.7)
            if ($correctAnswer !== '' && !preg_match('/^-?\d+(?:\.\d+)?(?:\s*-\s*-?\d+(?:\.\d+)?)?$/', $correctAnswer)) {
                $errors[] = ['field' => 'correct_answer', 'message' => "Numerical answer '{$correctAnswer}' must be a valid number or range."];
            }
            if (empty($options)) {
                $options = [['id' => 'NUM', 'text' => $correctAnswer]];
            }
        }

        // Validate balanced LaTeX delimiters on all math-capable fields
        $latexFields = [
            'stem_en'     => $stemEn,
            'stem_hi'     => $stemHi,
            'solution_en' => $solutionEn,
            'solution_hi' => $solutionHi,
            'hint'        => $hint,
        ];
        foreach ($latexFields as $field => $val) {
            if ($val === '') {
                continue;
            }
            $check = $this->validateLatexDelimiters($val);
            if (!$check['valid']) {
                foreach ($check['errors'] as $lErr) {
                    $errors[] = ['field' => $field, 'message' => $lErr];
                }
            }
        }
        foreach ($options as $opt) {
            $optCheck = $this->validateLatexDelimiters((string) ($opt['text'] ?? ''));
            if (!$optCheck['valid']) {
                foreach ($optCheck['errors'] as $lErr) {
                    $errors[] = ['field' => 'options.' . ($opt['id'] ?? '?'), 'message' => $lErr];
                }
            }
        }

        $lessonId  = (int) ($raw['lesson_id'] ?? ($context['lesson_id'] ?? 0));
        $sectionId = (int) ($raw['section_id'] ?? ($context['section_id'] ?? 0));
        $courseId  = (int) ($raw['course_id'] ?? ($context['course_id'] ?? 0));

        return [
            'valid'        => empty($errors),
            'field_errors' => $errors,
            'normalized'   => [
                'row'            => $rowNum,
                'question_type'  => $qType,
                'stem_en'        => $stemEn,
                'stem_hi'        => $stemHi,
                'options'        => $options,
                'correct_answer' => ($qType === 'numerical') ? $correctAnswer : strtoupper($correctAnswer),
                'solution_en'    => $solutionEn !== '' ? $solutionEn : 'Verified conceptual solution.',
                'solution_hi'    => $solutionHi,
                'hint'           => $hint,
                'chapter_key'    => $chapterKey,
                'pyq_year'       => $pyqYear,
                'difficulty'     => $difficulty,
                'lesson_id'      => $lessonId,
                'section_id'     => $sectionId,
                'course_id'      => $courseId,
            ],
        ];
    }

    /**
     * Parse options flexibly from structured arrays, JSON strings, pipe strings, or CSV option_a..option_d columns.
     *
     * @return array<int, array{id: string, text: string, text_hi?: string}>
     */
    protected function parseQuestionOptions(array $raw): array
    {
        $options = [];

        if (isset($raw['options'])) {
            $optVal = $raw['options'];
            if (is_string($optVal) && trim($optVal) !== '') {
                $trimmed = trim($optVal);
                if ($trimmed[0] === '[' || $trimmed[0] === '{') {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded)) {
                        $optVal = $decoded;
                    }
                } else {
                    // Pipe-separated format: `A:Text 1|B:Text 2|C:Text 3|D:Text 4`
                    $segments = explode('|', $trimmed);
                    $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
                    foreach ($segments as $idx => $seg) {
                        $seg = trim($seg);
                        if ($seg === '') {
                            continue;
                        }
                        if (preg_match('/^([A-Fa-f])\s*[:\)\.]\s*(.+)$/', $seg, $m)) {
                            $options[] = ['id' => strtoupper($m[1]), 'text' => trim($m[2])];
                        } else {
                            $options[] = ['id' => $letters[$idx] ?? ('OPT' . ($idx + 1)), 'text' => $seg];
                        }
                    }
                }
            }

            if (is_array($optVal)) {
                $letters = ['A', 'B', 'C', 'D', 'E', 'F'];
                $idx = 0;
                foreach ($optVal as $k => $v) {
                    if (is_array($v)) {
                        $id = strtoupper(trim((string) ($v['id'] ?? ($letters[$idx] ?? ('OPT' . ($idx + 1))))));
                        $text = trim((string) ($v['text'] ?? ($v['text_en'] ?? '')));
                        if ($text !== '') {
                            $item = ['id' => $id, 'text' => $text];
                            if (!empty($v['text_hi'])) {
                                $item['text_hi'] = trim((string) $v['text_hi']);
                            }
                            $options[] = $item;
                        }
                    } elseif (is_string($v) && trim($v) !== '') {
                        $id = (is_string($k) && preg_match('/^[A-Fa-f]$/', $k))
                            ? strtoupper($k)
                            : ($letters[$idx] ?? ('OPT' . ($idx + 1)));
                        $options[] = ['id' => $id, 'text' => trim($v)];
                    }
                    $idx++;
                }
            }
        }

        // Fallback to flat CSV columns option_a .. option_d
        if (empty($options)) {
            foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $colSuffix => $id) {
                $text = trim((string) ($raw['option_' . $colSuffix] ?? ($raw['choice_' . $colSuffix] ?? '')));
                if ($text !== '') {
                    $options[] = ['id' => $id, 'text' => $text];
                }
            }
        }

        return $options;
    }

    /**
     * Normalize and validate a single Multi-Lecture Chapter Playlist row.
     */
    protected function normalizeAndValidateLectureRow(array $raw, int $rowNum, array $context): array
    {
        $errors = [];

        $title = sanitize_text_field(trim((string) ($raw['title'] ?? ($raw['lecture_title'] ?? ''))));
        if ($title === '') {
            $errors[] = ['field' => 'title', 'message' => 'Lecture title is required.'];
        }

        $courseId   = (int) ($raw['course_id'] ?? ($context['course_id'] ?? 0));
        $sectionId  = (int) ($raw['section_id'] ?? ($context['section_id'] ?? 0));
        $chapterKey = sanitize_text_field(trim((string) ($raw['chapter_key'] ?? ($raw['chapter_title'] ?? ($context['chapter_key'] ?? '')))));

        if ($courseId <= 0 && $sectionId <= 0) {
            $errors[] = ['field' => 'course_id', 'message' => 'Either course_id or section_id is required.'];
        }

        $videoRef = sanitize_text_field(trim((string) ($raw['video_reference'] ?? ($raw['media_reference'] ?? ''))));
        $pdfUrl   = sanitize_text_field(trim((string) ($raw['pdf_url'] ?? '')));
        $pdfTitle = sanitize_text_field(trim((string) ($raw['pdf_title'] ?? '')));
        $capUrl   = sanitize_text_field(trim((string) ($raw['captions_url'] ?? '')));
        $desc     = sanitize_textarea_field(trim((string) ($raw['description'] ?? '')));
        $duration = max(0, (int) ($raw['duration_seconds'] ?? 900));
        $sortOrder = max(1, (int) ($raw['sort_order'] ?? $rowNum));
        $status   = strtolower(trim((string) ($raw['status'] ?? 'published')));
        if (!in_array($status, ['draft', 'published'], true)) {
            $errors[] = ['field' => 'status', 'message' => "Status must be 'draft' or 'published'."];
            $status = 'draft';
        }
        $provider = strtolower(trim((string) ($raw['media_provider'] ?? MediaProviderFactory::getConfiguredProviderKey())));
        if ($provider === '') {
            $provider = 'local_fixture';
        }

        // Validate LaTeX if description contains math notation
        if ($desc !== '') {
            $lCheck = $this->validateLatexDelimiters($desc);
            if (!$lCheck['valid']) {
                foreach ($lCheck['errors'] as $lErr) {
                    $errors[] = ['field' => 'description', 'message' => $lErr];
                }
            }
        }

        return [
            'valid'        => empty($errors),
            'field_errors' => $errors,
            'normalized'   => [
                'row'              => $rowNum,
                'course_id'        => $courseId,
                'section_id'       => $sectionId,
                'chapter_key'      => $chapterKey,
                'title'            => $title,
                'description'      => $desc,
                'video_reference'  => $videoRef,
                'media_provider'   => $provider,
                'duration_seconds' => $duration > 0 ? $duration : 900,
                'pdf_url'          => $pdfUrl,
                'pdf_title'        => $pdfTitle,
                'captions_url'     => $capUrl,
                'sort_order'       => $sortOrder,
                'status'           => $status,
            ],
        ];
    }

    /**
     * Commit validated MCQ rows idempotently into wp_cnm_checkpoint_questions (and wp_cnm_cbt_questions if present).
     */
    protected function commitMcqRows(array $preview, array $context): array
    {
        $tQuestions = $this->wpdb->prefix . 'cnm_checkpoint_questions';
        $tCbt       = $this->wpdb->prefix . 'cnm_cbt_questions';
        $hasCbtTable = ($this->wpdb->get_var($this->wpdb->prepare('SHOW TABLES LIKE %s', $tCbt)) === $tCbt);
        $cbtColumns = [];
        if ($hasCbtTable) {
            $cols = $this->wpdb->get_col("DESCRIBE `{$tCbt}`", 0);
            $cbtColumns = is_array($cols) ? array_flip($cols) : [];
        }

        $now = current_time('mysql');
        $userId = (int) ($context['user_id'] ?? get_current_user_id());
        $inserted = 0;
        $updated = 0;
        $cbtSynced = 0;
        $committedIds = [];
        $runtimeErrors = [];

        foreach ($preview['rows'] as $rowEntry) {
            if (empty($rowEntry['valid']) || !is_array($rowEntry['normalized'])) {
                continue;
            }
            $n = $rowEntry['normalized'];
            $lessonId = $this->resolveTargetLessonId($n);

            if ($lessonId <= 0) {
                $runtimeErrors[] = [
                    'row'     => $n['row'],
                    'field'   => 'lesson_id',
                    'message' => 'Could not resolve target lesson_id for chapter_key "' . $n['chapter_key'] . '". Pass lesson_id or section_id.',
                ];
                continue;
            }

            // Ensure lesson has a checkpoint record
            $checkpointId = $this->ensureCheckpointForLesson($lessonId, $userId);
            if ($checkpointId <= 0) {
                $runtimeErrors[] = [
                    'row'     => $n['row'],
                    'field'   => 'checkpoint_id',
                    'message' => "Unable to create or load checkpoint for lesson #{$lessonId}.",
                ];
                continue;
            }

            // Normalize choice list and preserve question_type/bilingual metadata
            $choicesJson = (string) wp_json_encode($n['options'], JSON_UNESCAPED_UNICODE);
            $correctId = substr((string) $n['correct_answer'], 0, 32);

            // Idempotent lookup by (checkpoint_id, question_text)
            $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$tQuestions} WHERE checkpoint_id = %d AND question_text = %s LIMIT 1",
                $checkpointId,
                $n['stem_en']
            ));

            if ($existingId > 0) {
                $this->wpdb->update($tQuestions, [
                    'choices'           => $choicesJson,
                    'correct_choice_id' => $correctId,
                    'explanation'       => $n['solution_en'],
                    'hint'              => $n['hint'] !== '' ? $n['hint'] : null,
                    'updated_at'        => $now,
                ], ['id' => $existingId], ['%s', '%s', '%s', '%s', '%s'], ['%d']);
                $questionId = $existingId;
                $updated++;
            } else {
                $nextOrder = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$tQuestions} WHERE checkpoint_id = %d",
                    $checkpointId
                ));
                $this->wpdb->insert($tQuestions, [
                    'checkpoint_id'     => $checkpointId,
                    'question_text'     => $n['stem_en'],
                    'choices'           => $choicesJson,
                    'correct_choice_id' => $correctId,
                    'explanation'       => $n['solution_en'],
                    'hint'              => $n['hint'] !== '' ? $n['hint'] : null,
                    'sort_order'        => $nextOrder,
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ], ['%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s']);
                $questionId = (int) $this->wpdb->insert_id;
                $inserted++;
            }

            if ($questionId > 0) {
                $committedIds[] = $questionId;
                update_option("cnm_checkpoint_question_meta_{$questionId}", [
                    'question_type' => $n['question_type'],
                    'stem_hi'       => $n['stem_hi'],
                    'solution_hi'   => $n['solution_hi'],
                    'chapter_key'   => $n['chapter_key'],
                    'pyq_year'      => $n['pyq_year'],
                    'difficulty'    => $n['difficulty'],
                    'updated_at'    => $now,
                ], false);

                if ($hasCbtTable && !empty($cbtColumns)) {
                    if ($this->syncRowToCbtQuestions($tCbt, $cbtColumns, $n, $choicesJson, $now)) {
                        $cbtSynced++;
                    }
                }
            }
        }

        return [
            'success'       => empty($runtimeErrors) && ($inserted + $updated) > 0,
            'dry_run'       => false,
            'committed'     => ($inserted + $updated) > 0,
            'import_type'   => 'mcq',
            'format'        => $preview['format'],
            'total_rows'    => $preview['total_rows'],
            'valid_rows'    => $preview['valid_rows'],
            'invalid_rows'  => $preview['invalid_rows'],
            'inserted'      => $inserted,
            'updated'       => $updated,
            'cbt_synced'    => $cbtSynced,
            'skipped'       => $preview['invalid_rows'],
            'question_ids'  => $committedIds,
            'errors'        => array_merge($preview['errors'], $runtimeErrors),
            'message'       => sprintf('Bulk MCQ import complete: %d inserted, %d updated.', $inserted, $updated),
        ];
    }

    /**
     * Commit validated Multi-Lecture Chapter Playlist rows idempotently into wp_cnm_course_lessons.
     */
    protected function commitLectureRows(array $preview, array $context): array
    {
        $tLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $tSections = $this->wpdb->prefix . 'cnm_course_sections';
        $now = current_time('mysql');

        $inserted = 0;
        $updated = 0;
        $lessonIds = [];
        $runtimeErrors = [];

        foreach ($preview['rows'] as $rowEntry) {
            if (empty($rowEntry['valid']) || !is_array($rowEntry['normalized'])) {
                continue;
            }
            $n = $rowEntry['normalized'];
            $courseId  = (int) $n['course_id'];
            $sectionId = (int) $n['section_id'];

            // Resolve section from chapter_key if section_id omitted
            if ($sectionId <= 0 && $courseId > 0 && $n['chapter_key'] !== '') {
                $sectionId = $this->findOrCreateSectionForChapter($courseId, $n['chapter_key'], $now);
            }
            // Resolve course_id from section_id if course_id omitted
            if ($courseId <= 0 && $sectionId > 0) {
                $courseId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT course_id FROM {$tSections} WHERE id = %d LIMIT 1",
                    $sectionId
                ));
            }

            if ($courseId <= 0) {
                $runtimeErrors[] = [
                    'row'     => $n['row'],
                    'field'   => 'course_id',
                    'message' => 'Could not resolve valid course_id for lecture "' . $n['title'] . '".',
                ];
                continue;
            }

            $slug = sanitize_title($n['title']);
            if ($slug === '') {
                $slug = 'lecture-' . $n['sort_order'];
            }
            if ($sectionId > 0) {
                $slug = 'sec-' . $sectionId . '-' . $slug;
            }
            $slug = substr($slug, 0, 100);

            // Idempotent lookup by (course_id, section_id, title) or (course_id, slug)
            $existingLesson = $this->wpdb->get_row($this->wpdb->prepare(
                "SELECT * FROM {$tLessons}
                 WHERE course_id = %d AND (slug = %s OR (section_id = %d AND title = %s))
                 LIMIT 1",
                $courseId,
                $slug,
                $sectionId,
                $n['title']
            ));

            if ($existingLesson) {
                $lessonId = (int) $existingLesson->id;
                $existingRef = trim((string) $existingLesson->media_reference);
                // Never overwrite a real existing media reference with empty/placeholder
                $effectiveRef = $n['video_reference'];
                if ($effectiveRef === '' && $existingRef !== '') {
                    $effectiveRef = $existingRef;
                }

                $updateData = [
                    'section_id'       => $sectionId,
                    'title'            => $n['title'],
                    'description'      => $n['description'] !== '' ? wp_kses_post($n['description']) : $existingLesson->description,
                    'media_provider'   => $n['media_provider'],
                    'duration_seconds' => $n['duration_seconds'],
                    'sort_order'       => $n['sort_order'],
                    'status'           => $n['status'],
                    'updated_at'       => $now,
                ];
                $formats = ['%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s'];
                if ($effectiveRef !== '') {
                    $updateData['media_reference'] = $effectiveRef;
                    $formats[] = '%s';
                }
                $this->wpdb->update($tLessons, $updateData, ['id' => $lessonId], $formats, ['%d']);
                $updated++;
            } else {
                $this->wpdb->insert($tLessons, [
                    'course_id'                => $courseId,
                    'section_id'               => $sectionId,
                    'slug'                     => $slug,
                    'title'                    => $n['title'],
                    'description'              => $n['description'] !== '' ? wp_kses_post($n['description']) : null,
                    'media_provider'           => $n['media_provider'],
                    'media_reference'          => $n['video_reference'],
                    'duration_seconds'         => $n['duration_seconds'],
                    'sort_order'               => $n['sort_order'],
                    'status'                   => $n['status'],
                    'completion_threshold_pct' => 85,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ], ['%d', '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s', '%s']);
                $lessonId = (int) $this->wpdb->insert_id;
                $inserted++;
            }

            if ($lessonId > 0) {
                $lessonIds[] = $lessonId;
                if ($this->courseRepo) {
                    $meta = $this->courseRepo->getLessonMeta($lessonId);
                    if ($n['video_reference'] !== '') {
                        $meta['video_url']      = $n['video_reference'];
                        $meta['video_filename'] = basename($n['video_reference']);
                    }
                    if ($n['pdf_url'] !== '') {
                        $meta['pdf_url']                = $n['pdf_url'];
                        $meta['resource_filename']      = basename($n['pdf_url']);
                        $meta['resource_original_name'] = basename($n['pdf_url']);
                        $meta['resource_title']         = $n['pdf_title'] !== '' ? $n['pdf_title'] : ($n['title'] . ' Notes');
                        $meta['resource_mime']          = 'application/pdf';
                    }
                    if ($n['captions_url'] !== '') {
                        $meta['captions_url']      = $n['captions_url'];
                        $meta['captions_filename'] = basename($n['captions_url']);
                    }
                    $this->courseRepo->saveLessonMeta($lessonId, $meta);
                }
            }
        }

        return [
            'success'      => empty($runtimeErrors) && ($inserted + $updated) > 0,
            'dry_run'      => false,
            'committed'    => ($inserted + $updated) > 0,
            'import_type'  => 'lectures',
            'format'       => $preview['format'],
            'total_rows'   => $preview['total_rows'],
            'valid_rows'   => $preview['valid_rows'],
            'invalid_rows' => $preview['invalid_rows'],
            'inserted'     => $inserted,
            'updated'      => $updated,
            'skipped'      => $preview['invalid_rows'],
            'lesson_ids'   => $lessonIds,
            'errors'       => array_merge($preview['errors'], $runtimeErrors),
            'message'      => sprintf('Bulk multi-lecture import complete: %d inserted, %d updated.', $inserted, $updated),
        ];
    }

    /**
     * Resolve target lesson_id from explicit lesson_id, section_id, or chapter_key.
     */
    protected function resolveTargetLessonId(array $normalized): int
    {
        $tLessons  = $this->wpdb->prefix . 'cnm_course_lessons';
        $tSections = $this->wpdb->prefix . 'cnm_course_sections';

        if (!empty($normalized['lesson_id']) && (int) $normalized['lesson_id'] > 0) {
            $exists = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$tLessons} WHERE id = %d LIMIT 1",
                (int) $normalized['lesson_id']
            ));
            if ($exists > 0) {
                return $exists;
            }
        }

        if (!empty($normalized['section_id']) && (int) $normalized['section_id'] > 0) {
            $firstLesson = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM {$tLessons} WHERE section_id = %d ORDER BY sort_order ASC, id ASC LIMIT 1",
                (int) $normalized['section_id']
            ));
            if ($firstLesson > 0) {
                return $firstLesson;
            }
        }

        $chapterKey = trim((string) ($normalized['chapter_key'] ?? ''));
        if ($chapterKey !== '') {
            $like = '%' . $this->wpdb->esc_like(str_replace(['-', '_'], ' ', $chapterKey)) . '%';
            $courseId = (int) ($normalized['course_id'] ?? 0);
            if ($courseId > 0) {
                $lessonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT l.id FROM {$tLessons} l
                     LEFT JOIN {$tSections} s ON s.id = l.section_id
                     WHERE l.course_id = %d AND (l.slug LIKE %s OR l.title LIKE %s OR s.title LIKE %s)
                     ORDER BY l.sort_order ASC, l.id ASC LIMIT 1",
                    $courseId,
                    '%' . $this->wpdb->esc_like($chapterKey) . '%',
                    $like,
                    $like
                ));
            } else {
                $lessonId = (int) $this->wpdb->get_var($this->wpdb->prepare(
                    "SELECT l.id FROM {$tLessons} l
                     LEFT JOIN {$tSections} s ON s.id = l.section_id
                     WHERE l.slug LIKE %s OR l.title LIKE %s OR s.title LIKE %s
                     ORDER BY l.sort_order ASC, l.id ASC LIMIT 1",
                    '%' . $this->wpdb->esc_like($chapterKey) . '%',
                    $like,
                    $like
                ));
            }
            if ($lessonId > 0) {
                return $lessonId;
            }
        }

        return 0;
    }

    /**
     * Find an existing section by chapter title/key within a course or create one cleanly.
     */
    protected function findOrCreateSectionForChapter(int $courseId, string $chapterKey, string $now): int
    {
        $tSections = $this->wpdb->prefix . 'cnm_course_sections';
        $prettyTitle = ucwords(str_replace(['-', '_'], ' ', trim($chapterKey)));
        $like = '%' . $this->wpdb->esc_like($prettyTitle) . '%';

        $existing = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$tSections} WHERE course_id = %d AND title LIKE %s ORDER BY sort_order ASC, id ASC LIMIT 1",
            $courseId,
            $like
        ));
        if ($existing > 0) {
            return $existing;
        }

        $nextOrder = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT COALESCE(MAX(sort_order), 0) + 1 FROM {$tSections} WHERE course_id = %d",
            $courseId
        ));
        $this->wpdb->insert($tSections, [
            'course_id'  => $courseId,
            'title'      => $prettyTitle,
            'sort_order' => $nextOrder,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%d', '%s', '%d', '%s', '%s']);

        return (int) $this->wpdb->insert_id;
    }

    /**
     * Ensure a checkpoint exists for a lesson ID.
     */
    protected function ensureCheckpointForLesson(int $lessonId, int $userId): int
    {
        if ($this->checkpointRepo) {
            $existing = $this->checkpointRepo->getCheckpointByLesson($lessonId, false);
            if ($existing && !empty($existing['id'])) {
                return (int) $existing['id'];
            }
            $created = $this->checkpointRepo->createOrUpdateCheckpoint($lessonId, [
                'status'             => 'published',
                'passing_percentage' => 70.00,
            ], $userId);
            return (int) ($created['id'] ?? 0);
        }

        $tChk = $this->wpdb->prefix . 'cnm_checkpoints';
        $existingId = (int) $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT id FROM {$tChk} WHERE lesson_id = %d ORDER BY id DESC LIMIT 1",
            $lessonId
        ));
        if ($existingId > 0) {
            return $existingId;
        }

        $now = current_time('mysql');
        $this->wpdb->insert($tChk, [
            'lesson_id'          => $lessonId,
            'title'              => 'Checkpoint: Lesson #' . $lessonId,
            'description'        => '',
            'status'             => 'published',
            'passing_percentage' => 70.00,
            'version'            => 1,
            'created_by'         => $userId,
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
        return (int) $this->wpdb->insert_id;
    }

    /**
     * Optionally sync question into wp_cnm_cbt_questions when Track B's CBT question bank table exists.
     */
    protected function syncRowToCbtQuestions(string $table, array $columns, array $n, string $choicesJson, string $now): bool
    {
        $candidate = [
            'question_type'  => $n['question_type'],
            'stem_en'        => $n['stem_en'],
            'stem_hi'        => $n['stem_hi'],
            'question_text'  => $n['stem_en'],
            'options_json'   => $choicesJson,
            'choices'        => $choicesJson,
            'correct_answer' => $n['correct_answer'],
            'solution_en'    => $n['solution_en'],
            'solution_hi'    => $n['solution_hi'],
            'chapter_key'    => $n['chapter_key'],
            'pyq_year'       => $n['pyq_year'],
            'difficulty'     => $n['difficulty'],
            'created_at'     => $now,
            'updated_at'     => $now,
        ];

        $row = [];
        foreach ($candidate as $col => $val) {
            if (isset($columns[$col])) {
                $row[$col] = $val;
            }
        }
        if (empty($row)) {
            return false;
        }

        $stemCol = isset($columns['stem_en']) ? 'stem_en' : (isset($columns['question_text']) ? 'question_text' : null);
        if ($stemCol !== null) {
            $existing = (int) $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT id FROM `{$table}` WHERE `{$stemCol}` = %s LIMIT 1",
                $n['stem_en']
            ));
            if ($existing > 0) {
                unset($row['created_at']);
                $this->wpdb->update($table, $row, ['id' => $existing]);
                return true;
            }
        }

        return (bool) $this->wpdb->insert($table, $row);
    }
}
