<?php
namespace CNM\Dashboard\Services;

use CNM\Dashboard\Database\UniversalToolRepository;

/**
 * WinVaultService — Server-side Win Vault entry writer.
 *
 * The RuntimeEngine calls this after any qualifying event.
 * The JS layer never writes wins directly; it only renders
 * the win data returned in the server response.
 *
 * Schema (12 fields, future-ready):
 *   id, title, subject, chapter, category, date,
 *   auto, xp, source_tool, reference_id, pinned
 */
class WinVaultService {

    protected UniversalToolRepository $repo;

    public function __construct(UniversalToolRepository $repo) {
        $this->repo = $repo;
    }

    /**
     * Append a single auto-generated win entry to the student's Win Vault.
     *
     * @param int    $studentId
     * @param string $title        Human-readable win title.
     * @param string $subject      Subject (empty string if not applicable).
     * @param string $chapter      Chapter (empty string if not applicable).
     * @param string $category     One of the 10 canonical categories.
     * @param int    $xp           XP earned (from server response; 0 if not applicable).
     * @param string $sourceTool   The tool that generated this win.
     * @param string $referenceId  Block ID / state ID / any opaque reference.
     * @return bool
     */
    public function addEntry(
        int    $studentId,
        string $title,
        string $subject,
        string $chapter,
        string $category,
        int    $xp,
        string $sourceTool  = '',
        string $referenceId = ''
    ): bool {
        // Load current vault state
        $state   = $this->repo->getCurrentState($studentId, 'win_vault', 'default');
        $data    = ($state && isset($state->data_decoded)) ? (array) $state->data_decoded : [];
        $wins    = isset($data['wins']) && is_array($data['wins']) ? $data['wins'] : [];
        $today   = date('Y-m-d');

        // Idempotency guard: skip if same auto win already exists for today
        foreach ($wins as $w) {
            if (
                !empty($w['auto'])
                && ($w['category'] ?? '') === $category
                && ($w['date']     ?? '') === $today
                && ($w['title']    ?? '') === $title
            ) {
                return true; // already logged — not an error
            }
        }

        // Build new entry
        $entry = [
            'id'           => $this->genUUID(),
            'title'        => $title,
            'subject'      => $subject,
            'chapter'      => $chapter,
            'category'     => $category,
            'date'         => $today,
            'auto'         => true,
            'xp'           => $xp,
            'source_tool'  => $sourceTool,
            'reference_id' => $referenceId,
            'pinned'       => false,
        ];

        // Prepend (newest first)
        array_unshift($wins, $entry);
        $data['wins']          = $wins;
        $data['schemaVersion'] = 1;

        // Persist
        $this->repo->saveState($studentId, 'win_vault', 'default', $data, 'active', 0.0);

        return true;
    }

    /**
     * Check if today is the student's longest study day by total planned minutes.
     * Returns true if the current day exceeds any previous single-day total.
     *
     * @param int   $studentId
     * @param int   $todayMinutes   Today's completed minutes.
     * @return bool
     */
    public function isLongestStudyDay(int $studentId, int $todayMinutes): bool {
        $state = $this->repo->getCurrentState($studentId, 'win_vault', 'default');
        $data  = ($state && isset($state->data_decoded)) ? (array) $state->data_decoded : [];
        $wins  = isset($data['wins']) && is_array($data['wins']) ? $data['wins'] : [];
        $today = date('Y-m-d');

        // Find previous longest study day wins
        $prev = array_filter($wins, fn($w) =>
            ($w['category'] ?? '') === 'study_day' && ($w['date'] ?? '') !== $today
        );

        if (empty($prev)) {
            return $todayMinutes > 0;
        }

        $maxPrev = max(array_map(function($w) {
            preg_match('/(\d+)\s*hr/', $w['title'] ?? '', $m);
            return isset($m[1]) ? (int)$m[1] * 60 : 0;
        }, $prev));

        return $todayMinutes > $maxPrev;
    }

    /**
     * Generate a v4 UUID.
     */
    private function genUUID(): string {
        $data    = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40);
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
