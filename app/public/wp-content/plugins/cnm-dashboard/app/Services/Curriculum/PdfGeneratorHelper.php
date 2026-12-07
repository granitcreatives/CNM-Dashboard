<?php
declare(strict_types=1);

namespace CNM\Dashboard\Services\Curriculum;

/**
 * Pure-PHP Valid PDF-1.4 Document Generator (Zero External Dependencies).
 *
 * Generates clean, multi-page, downloadable `%PDF-1.4` study notes PDFs with:
 *  - Proper PDF-1.4 header, Info dictionary, Catalog, Pages tree, Type1 standard fonts
 *    (Helvetica, Helvetica-Bold, Courier), accurate byte-offset `xref` table & `%%EOF`
 *  - Branded dark-navy & gold header banner with Subject, Exam Stream, Weightage & Yield Tier
 *  - Styled formula boxes (expression, SI units, validity conditions)
 *  - Key Concepts & Derivations handbook sections
 *  - Amber-accented JEE/NEET Exam Traps callout box
 *  - Pre-Exam Quick Revision Checklist
 *  - Vetted PYQ Worked Examples with step-by-step solutions
 *  - Running headers and Page X of Y footers across automatic page breaks
 */
class PdfGeneratorHelper
{
    private const PAGE_WIDTH  = 595.28; // A4 width in pt
    private const PAGE_HEIGHT = 841.89; // A4 height in pt
    private const MARGIN_X    = 46.0;
    private const MARGIN_TOP  = 52.0;
    private const MARGIN_BOT  = 54.0;

    /** @var array<int, string> */
    private array $pages = [];
    private string $currentStream = '';
    private float $cursorY = 0.0;
    private string $runningHeader = '';
    private string $footerLabel = '';

    /**
     * Build a complete multi-page `%PDF-1.4` study notes document from structured chapter data.
     *
     * @param array<string, mixed> $doc {
     *   @type string $chapter_title
     *   @type string $subject
     *   @type string $class_level
     *   @type string $exam_stream
     *   @type string $weightage_label
     *   @type string $yield_label
     *   @type string $overview
     *   @type array<int, array<string, mixed>> $formula_cards
     *   @type array<int, array<string, mixed>> $handbook_sections
     *   @type array<int, string>               $exam_traps
     *   @type array<int, string>               $revision_checklist
     *   @type array<int, array<string, mixed>> $worked_examples
     * }
     * @return string Raw binary PDF-1.4 bytes
     */
    public static function generateStudyNotesPdf(array $doc): string
    {
        $builder = new self();
        return $builder->renderStudyNotes($doc);
    }

    /**
     * Validate generated PDF bytes (header, xref, EOF, minimum size).
     *
     * @return array{valid: bool, bytes: int, has_header: bool, has_xref: bool, has_eof: bool, page_count: int}
     */
    public static function validatePdfBytes(string $bytes): array
    {
        $len       = strlen($bytes);
        $hasHeader = str_starts_with($bytes, '%PDF-1.4');
        $hasXref   = str_contains($bytes, "\nxref\n");
        $hasEof    = str_contains($bytes, '%%EOF');
        $pageCount = preg_match_all('/\/Type\s*\/Page\b(?!s)/', $bytes);

        return [
            'valid'      => $hasHeader && $hasXref && $hasEof && $len >= 2048 && $pageCount >= 1,
            'bytes'      => $len,
            'has_header' => $hasHeader,
            'has_xref'   => $hasXref,
            'has_eof'    => $hasEof,
            'page_count' => (int) $pageCount,
        ];
    }

    /**
     * Render structured chapter study notes into PDF-1.4 binary string.
     *
     * @param array<string, mixed> $doc
     */
    protected function renderStudyNotes(array $doc): string
    {
        $chapterTitle = self::cleanText((string) ($doc['chapter_title'] ?? 'Chapter Study Notes'));
        $subject      = self::cleanText((string) ($doc['subject'] ?? 'Science'));
        $classLevel   = self::cleanText((string) ($doc['class_level'] ?? 'Class 11-12'));
        $examStream   = self::cleanText((string) ($doc['exam_stream'] ?? 'JEE / NEET'));
        $weightage    = self::cleanText((string) ($doc['weightage_label'] ?? 'High-Yield'));
        $yieldLabel   = self::cleanText((string) ($doc['yield_label'] ?? 'High-Yield Core'));
        $overview     = self::cleanText((string) ($doc['overview'] ?? ''));

        $this->runningHeader = "CNM Student OS | RECONNECT Study Notes | {$subject}: {$chapterTitle}";
        $this->footerLabel   = "CNM Student OS (RECONNECT Pilot) | {$subject} - {$chapterTitle}";

        $this->pages = [];
        $this->startNewPage(true);

        // ---------------------------------------------------------------------
        // Page 1 Header Banner (Dark Navy + Gold Accent)
        // ---------------------------------------------------------------------
        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $bannerHeight = 92.0;
        $bannerTop    = self::PAGE_HEIGHT - 36.0;
        $bannerBottom = $bannerTop - $bannerHeight;

        $this->appendRectFill(self::MARGIN_X, $bannerBottom, $contentWidth, $bannerHeight, 0.055, 0.106, 0.212);
        $this->appendRectFill(self::MARGIN_X, $bannerBottom, $contentWidth, 3.5, 0.949, 0.722, 0.294);

        $this->drawTextLine('CNM STUDENT OS  |  RECONNECT THEORY & FORMULA STUDY PACK', self::MARGIN_X + 16.0, $bannerTop - 21.0, 'F2', 8.5, 0.949, 0.722, 0.294);

        $titleLines = self::wrapText($chapterTitle, 46);
        $titleY = $bannerTop - 42.0;
        foreach (array_slice($titleLines, 0, 2) as $tLine) {
            $this->drawTextLine($tLine, self::MARGIN_X + 16.0, $titleY, 'F2', 15.0, 0.976, 0.984, 0.996);
            $titleY -= 18.0;
        }

        $metaStrip = sprintf(
            'Subject: %s   |   Level: %s   |   Exam: %s   |   Weightage: %s (%s)',
            $subject,
            $classLevel,
            $examStream,
            $weightage,
            $yieldLabel
        );
        $metaLines = self::wrapText($metaStrip, 84);
        $this->drawTextLine($metaLines[0] ?? $metaStrip, self::MARGIN_X + 16.0, $bannerBottom + 13.0, 'F1', 8.5, 0.780, 0.840, 0.920);

        $this->cursorY = $bannerBottom - 20.0;

        // ---------------------------------------------------------------------
        // Section 1: Chapter Overview & Exam Strategy
        // ---------------------------------------------------------------------
        if ($overview !== '') {
            $this->drawSectionHeading('1. Chapter Scope & Exam Weightage Strategy');
            $this->drawParagraph($overview, 'F1', 10.0, 14.5, 0.14, 0.18, 0.25);
            $this->cursorY -= 6.0;
        }

        // ---------------------------------------------------------------------
        // Section 2: Core Formula & Law Reference Sheet
        // ---------------------------------------------------------------------
        $formulaCards = is_array($doc['formula_cards'] ?? null) ? $doc['formula_cards'] : [];
        if (!empty($formulaCards)) {
            $this->drawSectionHeading('2. Core Formula & Law Sheet (Must-Memorize Relations)');
            foreach ($formulaCards as $idx => $card) {
                if (!is_array($card)) {
                    continue;
                }
                $this->drawFormulaBox($idx + 1, $card);
            }
            $this->cursorY -= 4.0;
        }

        // ---------------------------------------------------------------------
        // Section 3: Structured Concept Handbook Notes
        // ---------------------------------------------------------------------
        $sections = is_array($doc['handbook_sections'] ?? null) ? $doc['handbook_sections'] : [];
        if (!empty($sections)) {
            $this->drawSectionHeading('3. Structured Concept Handbook & Derivations');
            foreach ($sections as $secIdx => $sec) {
                if (!is_array($sec)) {
                    continue;
                }
                $heading  = self::cleanText((string) ($sec['heading'] ?? $sec['title'] ?? ('Concept ' . ($secIdx + 1))));
                $bodyRaw  = (string) ($sec['plain_text'] ?? $sec['body'] ?? $sec['content'] ?? '');
                $body     = self::cleanText(strip_tags(str_replace(['<li>', '</li>', '</p>', '<br>', '<br/>'], ["\n- ", '', "\n", "\n", "\n"], $bodyRaw)));
                $takeaway = self::cleanText((string) ($sec['key_takeaway'] ?? ''));
                $fNote    = self::cleanText((string) ($sec['formula_note'] ?? ''));

                $this->ensureSpace(58.0);
                $this->drawTextLine(($secIdx + 1) . '. ' . $heading, self::MARGIN_X, $this->cursorY, 'F2', 11.0, 0.08, 0.22, 0.44);
                $this->cursorY -= 15.0;

                foreach (preg_split('/\r?\n+/', $body) ?: [] as $para) {
                    $para = trim($para);
                    if ($para === '') {
                        continue;
                    }
                    $isBullet = str_starts_with($para, '- ');
                    $this->drawParagraph($para, 'F1', 9.6, 13.8, 0.16, 0.20, 0.26, $isBullet ? 10.0 : 0.0);
                }

                if ($fNote !== '') {
                    $this->ensureSpace(18.0);
                    $this->drawParagraph('Key Equation: ' . $fNote, 'F3', 9.0, 13.0, 0.08, 0.28, 0.52, 8.0);
                }
                if ($takeaway !== '') {
                    $this->ensureSpace(20.0);
                    $this->drawParagraph('Exam Takeaway: ' . $takeaway, 'F2', 9.2, 13.2, 0.09, 0.38, 0.26, 8.0);
                }
                $this->cursorY -= 7.0;
            }
        }

        // ---------------------------------------------------------------------
        // Section 4: High-Yield JEE / NEET Exam Traps (Amber Callout Box)
        // ---------------------------------------------------------------------
        $traps = is_array($doc['exam_traps'] ?? null) ? $doc['exam_traps'] : [];
        if (!empty($traps)) {
            $this->drawSectionHeading('4. High-Yield JEE / NEET Exam Traps & Error Prevention');
            $this->drawCalloutList($traps, 'TRAP', [0.992, 0.965, 0.898], [0.820, 0.480, 0.080]);
            $this->cursorY -= 6.0;
        }

        // ---------------------------------------------------------------------
        // Section 5: Pre-Test Quick Revision Checklist
        // ---------------------------------------------------------------------
        $checklist = is_array($doc['revision_checklist'] ?? null) ? $doc['revision_checklist'] : [];
        if (!empty($checklist)) {
            $this->drawSectionHeading('5. 10-Minute Pre-Exam Quick Revision Checklist');
            foreach ($checklist as $item) {
                $cleanItem = self::cleanText((string) $item);
                if ($cleanItem === '') {
                    continue;
                }
                $this->drawParagraph('[ ]  ' . $cleanItem, 'F1', 9.6, 13.8, 0.14, 0.18, 0.25, 6.0);
            }
            $this->cursorY -= 6.0;
        }

        // ---------------------------------------------------------------------
        // Section 6: Vetted PYQ Worked Examples & Solutions
        // ---------------------------------------------------------------------
        $examples = is_array($doc['worked_examples'] ?? null) ? $doc['worked_examples'] : [];
        if (!empty($examples)) {
            $this->drawSectionHeading('6. Vetted High-Yield PYQ Worked Examples');
            foreach ($examples as $eIdx => $ex) {
                if (!is_array($ex)) {
                    continue;
                }
                $this->drawWorkedExampleBox($eIdx + 1, $ex);
            }
        }

        // Close last page
        $this->pages[] = $this->currentStream;

        // Add Page X of Y footers to every page
        $totalPages = count($this->pages);
        for ($i = 0; $i < $totalPages; $i++) {
            $pageNum = $i + 1;
            $footerStream = $this->buildFooterStream($pageNum, $totalPages);
            $this->pages[$i] .= $footerStream;
        }

        return $this->compilePdfDocument($chapterTitle, $subject);
    }

    protected function startNewPage(bool $isFirstPage = false): void
    {
        if (!$isFirstPage && $this->currentStream !== '') {
            $this->pages[] = $this->currentStream;
        }
        $this->currentStream = '';
        $this->cursorY = self::PAGE_HEIGHT - self::MARGIN_TOP;

        if (!$isFirstPage) {
            $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
            $headerY = self::PAGE_HEIGHT - 30.0;
            $this->drawTextLine(self::truncate($this->runningHeader, 92), self::MARGIN_X, $headerY, 'F1', 8.0, 0.42, 0.48, 0.56);
            $this->appendLine(self::MARGIN_X, $headerY - 6.0, self::MARGIN_X + $contentWidth, $headerY - 6.0, 0.5, 0.82, 0.85, 0.90);
            $this->cursorY = $headerY - 22.0;
        }
    }

    protected function ensureSpace(float $requiredHeight): void
    {
        if (($this->cursorY - $requiredHeight) < self::MARGIN_BOT) {
            $this->startNewPage(false);
        }
    }

    protected function drawSectionHeading(string $title): void
    {
        $this->ensureSpace(34.0);
        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $this->drawTextLine(self::cleanText($title), self::MARGIN_X, $this->cursorY, 'F2', 12.2, 0.055, 0.145, 0.305);
        $this->appendLine(self::MARGIN_X, $this->cursorY - 5.0, self::MARGIN_X + $contentWidth, $this->cursorY - 5.0, 1.0, 0.18, 0.42, 0.72);
        $this->cursorY -= 20.0;
    }

    protected function drawParagraph(
        string $text,
        string $font = 'F1',
        float $fontSize = 9.8,
        float $lineHeight = 14.0,
        float $r = 0.15,
        float $g = 0.19,
        float $b = 0.25,
        float $indent = 0.0
    ): void {
        $usableWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X) - $indent;
        $charFactor  = ($font === 'F3') ? 0.61 : (($font === 'F2') ? 0.54 : 0.51);
        $maxChars    = max(28, (int) floor($usableWidth / ($fontSize * $charFactor)));
        $lines       = self::wrapText($text, $maxChars);

        foreach ($lines as $line) {
            $this->ensureSpace($lineHeight + 4.0);
            $this->drawTextLine($line, self::MARGIN_X + $indent, $this->cursorY, $font, $fontSize, $r, $g, $b);
            $this->cursorY -= $lineHeight;
        }
    }

    /**
     * Render a tinted formula card box with left accent rule.
     *
     * @param array<string, mixed> $card
     */
    protected function drawFormulaBox(int $num, array $card): void
    {
        $name = self::cleanText((string) ($card['name'] ?? $card['label'] ?? "Formula {$num}"));
        $expr = self::cleanText((string) ($card['expression'] ?? ''));
        $unit = self::cleanText((string) ($card['units'] ?? ''));
        $cond = self::cleanText((string) ($card['conditions'] ?? ''));

        $nameLines = self::wrapText("{$num}. {$name}" . ($unit !== '' ? "  [SI: {$unit}]" : ''), 76);
        $exprLines = self::wrapText($expr, 68);
        $condLines = $cond !== '' ? self::wrapText('Validity: ' . $cond, 84) : [];

        $boxHeight = 16.0
            + (count($nameLines) * 13.0)
            + (count($exprLines) * 14.0)
            + (count($condLines) * 12.0)
            + 8.0;

        $this->ensureSpace($boxHeight + 10.0);

        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $boxTop       = $this->cursorY + 4.0;
        $boxBottom    = $boxTop - $boxHeight;

        $this->appendRectFill(self::MARGIN_X, $boxBottom, $contentWidth, $boxHeight, 0.945, 0.968, 0.992);
        $this->appendRectFill(self::MARGIN_X, $boxBottom, 3.5, $boxHeight, 0.145, 0.388, 0.722);

        $y = $boxTop - 15.0;
        foreach ($nameLines as $nl) {
            $this->drawTextLine($nl, self::MARGIN_X + 12.0, $y, 'F2', 9.8, 0.06, 0.16, 0.34);
            $y -= 13.0;
        }
        foreach ($exprLines as $el) {
            $this->drawTextLine($el, self::MARGIN_X + 14.0, $y, 'F3', 9.6, 0.05, 0.12, 0.22);
            $y -= 14.0;
        }
        foreach ($condLines as $cl) {
            $this->drawTextLine($cl, self::MARGIN_X + 12.0, $y, 'F1', 8.7, 0.28, 0.34, 0.42);
            $y -= 12.0;
        }

        $this->cursorY = $boxBottom - 10.0;
    }

    /**
     * Render a tinted callout list box (e.g. Exam Traps).
     *
     * @param array<int, string> $items
     * @param array{0:float,1:float,2:float} $bgRgb
     * @param array{0:float,1:float,2:float} $accentRgb
     */
    protected function drawCalloutList(array $items, string $tag, array $bgRgb, array $accentRgb): void
    {
        foreach ($items as $idx => $rawItem) {
            $text = self::cleanText((string) $rawItem);
            if ($text === '') {
                continue;
            }
            $lines     = self::wrapText("{$tag} #" . ($idx + 1) . ": {$text}", 80);
            $boxHeight = 12.0 + (count($lines) * 13.2) + 6.0;
            $this->ensureSpace($boxHeight + 8.0);

            $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
            $boxTop       = $this->cursorY + 3.0;
            $boxBottom    = $boxTop - $boxHeight;

            $this->appendRectFill(self::MARGIN_X, $boxBottom, $contentWidth, $boxHeight, $bgRgb[0], $bgRgb[1], $bgRgb[2]);
            $this->appendRectFill(self::MARGIN_X, $boxBottom, 3.5, $boxHeight, $accentRgb[0], $accentRgb[1], $accentRgb[2]);

            $y = $boxTop - 14.0;
            foreach ($lines as $lIdx => $ln) {
                $this->drawTextLine($ln, self::MARGIN_X + 12.0, $y, $lIdx === 0 ? 'F2' : 'F1', 9.2, 0.22, 0.16, 0.08);
                $y -= 13.2;
            }
            $this->cursorY = $boxBottom - 8.0;
        }
    }

    /**
     * Render a vetted PYQ worked example block.
     *
     * @param array<string, mixed> $ex
     */
    protected function drawWorkedExampleBox(int $num, array $ex): void
    {
        $year     = !empty($ex['pyq_year']) ? ('PYQ ' . (int) $ex['pyq_year']) : 'Vetted PYQ';
        $stream   = self::cleanText((string) ($ex['exam_stream'] ?? 'JEE / NEET'));
        $diff     = self::cleanText(ucfirst((string) ($ex['difficulty'] ?? 'Medium')));
        $stem     = self::cleanText((string) ($ex['stem'] ?? ''));
        $options  = is_array($ex['options'] ?? null) ? $ex['options'] : [];
        $answer   = self::cleanText((string) ($ex['answer'] ?? ''));
        $solution = self::cleanText((string) ($ex['solution'] ?? ''));

        $this->ensureSpace(72.0);
        $header = "Example {$num}  [{$stream} | {$year} | {$diff}]";
        $this->drawTextLine($header, self::MARGIN_X, $this->cursorY, 'F2', 10.2, 0.06, 0.20, 0.42);
        $this->cursorY -= 14.5;

        if ($stem !== '') {
            $this->drawParagraph('Q: ' . $stem, 'F1', 9.5, 13.6, 0.12, 0.16, 0.22, 4.0);
        }
        if (!empty($options)) {
            $optLabels = ['A', 'B', 'C', 'D'];
            foreach ($options as $oKey => $oVal) {
                $label = is_string($oKey) ? strtoupper($oKey) : ($optLabels[(int) $oKey] ?? (string) $oKey);
                if (is_array($oVal)) {
                    $oText = (string) ($oVal['en'] ?? $oVal['text'] ?? $oVal['label'] ?? '');
                } else {
                    $oText = (string) $oVal;
                }
                if (trim($oText) !== '') {
                    $this->drawParagraph("({$label}) " . self::cleanText($oText), 'F1', 9.2, 13.0, 0.22, 0.26, 0.34, 14.0);
                }
            }
        }
        if ($answer !== '') {
            $this->drawParagraph('Verified Answer: ' . $answer, 'F2', 9.4, 13.4, 0.08, 0.40, 0.24, 4.0);
        }
        if ($solution !== '') {
            $this->drawParagraph('Step-by-Step Solution: ' . $solution, 'F1', 9.2, 13.4, 0.18, 0.22, 0.29, 4.0);
        }

        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $this->appendLine(self::MARGIN_X, $this->cursorY + 2.0, self::MARGIN_X + $contentWidth, $this->cursorY + 2.0, 0.4, 0.84, 0.87, 0.91);
        $this->cursorY -= 12.0;
    }

    protected function buildFooterStream(int $pageNum, int $totalPages): string
    {
        $contentWidth = self::PAGE_WIDTH - (2 * self::MARGIN_X);
        $lineY        = 38.0;
        $textY        = 25.0;
        $leftText     = self::truncate($this->footerLabel, 78);
        $rightText    = "Page {$pageNum} of {$totalPages}";

        $s  = "q\n";
        $s .= "0.82 0.85 0.90 RG 0.5 w\n";
        $s .= sprintf("%.2f %.2f m %.2f %.2f l S\n", self::MARGIN_X, $lineY, self::MARGIN_X + $contentWidth, $lineY);
        $s .= "0.42 0.48 0.56 rg\n";
        $s .= sprintf("BT /F1 8.0 Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", self::MARGIN_X, $textY, self::pdfEscape($leftText));
        $s .= sprintf("BT /F2 8.0 Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n", self::PAGE_WIDTH - self::MARGIN_X - 54.0, $textY, self::pdfEscape($rightText));
        $s .= "Q\n";
        return $s;
    }

    protected function drawTextLine(string $text, float $x, float $y, string $font, float $size, float $r, float $g, float $b): void
    {
        $this->currentStream .= sprintf(
            "%.3f %.3f %.3f rg\nBT /%s %.2f Tf 1 0 0 1 %.2f %.2f Tm (%s) Tj ET\n",
            $r,
            $g,
            $b,
            $font,
            $size,
            $x,
            $y,
            self::pdfEscape($text)
        );
    }

    protected function appendRectFill(float $x, float $y, float $w, float $h, float $r, float $g, float $b): void
    {
        $this->currentStream .= sprintf(
            "q %.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f Q\n",
            $r,
            $g,
            $b,
            $x,
            $y,
            $w,
            $h
        );
    }

    protected function appendLine(float $x1, float $y1, float $x2, float $y2, float $width, float $r, float $g, float $b): void
    {
        $this->currentStream .= sprintf(
            "q %.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S Q\n",
            $r,
            $g,
            $b,
            $width,
            $x1,
            $y1,
            $x2,
            $y2
        );
    }

    /**
     * Compile all PDF objects, accurate byte-offset xref table, trailer, and %%EOF.
     */
    protected function compilePdfDocument(string $title, string $subject): string
    {
        $objects = [];

        // Obj 1: Catalog (placeholder, updated once Info is known)
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";

        // Obj 2: Pages (kids populated below)
        $objects[2] = '';

        // Obj 3, 4, 5: Standard Type1 Fonts
        $objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
        $objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>";

        $nextObjId = 6;
        $kidsRefs  = [];

        foreach ($this->pages as $pageStream) {
            $pageObjId    = $nextObjId++;
            $contentObjId = $nextObjId++;
            $kidsRefs[]   = "{$pageObjId} 0 R";

            $streamLen = strlen($pageStream);
            $objects[$pageObjId] = sprintf(
                "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R /F3 5 0 R >> >> /Contents %d 0 R >>",
                self::PAGE_WIDTH,
                self::PAGE_HEIGHT,
                $contentObjId
            );
            $objects[$contentObjId] = "<< /Length {$streamLen} >>\nstream\n{$pageStream}\nendstream";
        }

        $objects[2] = sprintf(
            "<< /Type /Pages /Kids [ %s ] /Count %d >>",
            implode(' ', $kidsRefs),
            count($kidsRefs)
        );

        // Info dictionary
        $infoObjId = $nextObjId++;
        $createdAt = 'D:' . gmdate('YmdHis') . 'Z';
        $objects[$infoObjId] = sprintf(
            "<< /Title (%s) /Subject (%s) /Author (CNM Student OS Curriculum Team) /Creator (CNM Pure-PHP PDF-1.4 Generator) /CreationDate (%s) >>",
            self::pdfEscape($title . ' — Study Notes & Formula Sheet'),
            self::pdfEscape($subject . ' High-Yield Study Pack'),
            self::pdfEscape($createdAt)
        );

        // Assemble binary PDF with exact byte offsets
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];

        $totalObjects = $infoObjId;
        for ($id = 1; $id <= $totalObjects; $id++) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$objects[$id]}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n";
        $pdf .= sprintf("0 %d\n", $totalObjects + 1);
        $pdf .= "0000000000 65535 f \n";
        for ($id = 1; $id <= $totalObjects; $id++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$id]);
        }

        $pdf .= "trailer\n";
        $pdf .= sprintf("<< /Size %d /Root 1 0 R /Info %d 0 R >>\n", $totalObjects + 1, $infoObjId);
        $pdf .= "startxref\n";
        $pdf .= "{$xrefOffset}\n";
        $pdf .= "%%EOF\n";

        return $pdf;
    }

    /**
     * Normalize Unicode math/typography & LaTeX markup to crisp WinAnsi-safe ASCII text.
     */
    public static function cleanText(string $raw): string
    {
        $text = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Clean simple LaTeX delimiters & common commands into readable linear notation
        $latexMap = [
            '\\frac{'   => '(',
            '\\sqrt{'   => 'sqrt(',
            '\\times'   => ' x ',
            '\\cdot'    => ' . ',
            '\\pm'      => '+/-',
            '\\mp'      => '-/+',
            '\\leq'     => '<=',
            '\\le'      => '<=',
            '\\geq'     => '>=',
            '\\ge'      => '>=',
            '\\neq'     => '!=',
            '\\approx'  => '~=',
            '\\infty'   => 'infinity',
            '\\to'      => '->',
            '\\rightarrow' => '->',
            '\\Rightarrow' => '=>',
            '\\rightleftharpoons' => '<=>',
            '\\alpha'   => 'alpha',
            '\\beta'    => 'beta',
            '\\gamma'   => 'gamma',
            '\\delta'   => 'delta',
            '\\Delta'   => 'Delta',
            '\\epsilon' => 'epsilon',
            '\\varepsilon' => 'epsilon',
            '\\theta'   => 'theta',
            '\\lambda'  => 'lambda',
            '\\mu'      => 'mu',
            '\\nu'      => 'nu',
            '\\pi'      => 'pi',
            '\\rho'     => 'rho',
            '\\sigma'   => 'sigma',
            '\\tau'     => 'tau',
            '\\phi'     => 'phi',
            '\\omega'   => 'omega',
            '\\Omega'   => 'Ohm',
            '\\circ'    => ' deg',
            '\\text{'   => '',
            '\\mathrm{' => '',
            '\\mathbf{' => '',
            '\\left'    => '',
            '\\right'   => '',
            '\\,'       => ' ',
            '\\;'       => ' ',
            '\\!'       => '',
        ];
        $text = str_replace(array_keys($latexMap), array_values($latexMap), $text);
        $text = str_replace('}{', ')/(', $text);
        $text = str_replace(['$', '{', '}'], ['', '', ''], $text);

        $unicodeMap = [
            'α' => 'alpha', 'β' => 'beta', 'γ' => 'gamma', 'δ' => 'delta', 'Δ' => 'Delta',
            'ε' => 'epsilon', 'θ' => 'theta', 'λ' => 'lambda', 'μ' => 'mu', 'ν' => 'nu',
            'π' => 'pi', 'ρ' => 'rho', 'σ' => 'sigma', 'τ' => 'tau', 'φ' => 'phi',
            'ω' => 'omega', 'Ω' => 'Ohm', 'η' => 'eta', 'κ' => 'kappa', 'χ' => 'chi',
            '→' => '->', '←' => '<-', '↔' => '<->', '⇌' => '<=>', '⇒' => '=>',
            '≥' => '>=', '≤' => '<=', '≠' => '!=', '≈' => '~=', '≡' => '=',
            '×' => 'x', '÷' => '/', '±' => '+/-', '·' => '.', '•' => '-', '°' => ' deg',
            '²' => '^2', '³' => '^3', '¹' => '^1', '⁰' => '^0', '⁻' => '-', '⁺' => '+',
            '₀' => '_0', '₁' => '_1', '₂' => '_2', '₃' => '_3', '₄' => '_4', '₅' => '_5',
            '√' => 'sqrt', '∞' => 'infinity', '∫' => 'Integral ', '∑' => 'Sum ',
            '—' => ' - ', '–' => '-', '“' => '"', '”' => '"', '‘' => "'", '’' => "'",
            '…' => '...', '✓' => '[OK]', '✔' => '[OK]', '✗' => '[X]', '★' => '*',
            "\u{00A0}" => ' ',
        ];
        $text = str_replace(array_keys($unicodeMap), array_values($unicodeMap), $text);

        // Strip any remaining non-ASCII bytes cleanly so PDF Type1 Helvetica renders 100% cleanly
        $text = preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '', $text) ?? '';
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? '';

        return trim($text);
    }

    /**
     * Word-wrap text safely into lines of at most `$maxChars` characters.
     *
     * @return array<int, string>
     */
    protected static function wrapText(string $text, int $maxChars): array
    {
        $text = trim($text);
        if ($text === '') {
            return [''];
        }
        $wrapped = wordwrap($text, max(16, $maxChars), "\n", true);
        return explode("\n", $wrapped);
    }

    protected static function truncate(string $text, int $maxLen): string
    {
        if (strlen($text) <= $maxLen) {
            return $text;
        }
        return substr($text, 0, max(1, $maxLen - 3)) . '...';
    }

    protected static function pdfEscape(string $str): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $str);
    }
}
