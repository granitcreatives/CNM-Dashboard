<?php
declare(strict_types=1);

namespace CNM\Dashboard\App\Services\CRM;

use CNM\Dashboard\App\Database\IdentityRepository;

/**
 * Matcher classifying incoming CRM import rows against the existing database.
 * Strictly enforces:
 * - Never merge people automatically using phone numbers or names alone.
 * - Conflicting repeated Lead IDs within the workbook are flagged as conflicts.
 * - Parents are never reused solely by phone, name, or first student relationship.
 */
class CrmImportMatcher {
    protected IdentityRepository $identityRepo;

    public function __construct(IdentityRepository $identityRepo) {
        $this->identityRepo = $identityRepo;
    }

    /**
     * Classify an import student row.
     *
     * @param array $row Normalized row from CrmWorkbookParser.
     * @param array $seenInBatch Array of seen keys within the current batch to detect internal duplicates and conflicts.
     * @return array Classification result ['classification' => string, 'reason' => ?string, 'candidates' => array]
     */
    public function classifyRow(array $row, array &$seenInBatch = []): array {
        // 1. Ignored Blank Row
        if (!empty($row['is_blank'])) {
            return [
                'classification' => 'ignored_blank',
                'reason'         => 'Empty template row with no student or contact information.',
                'candidates'     => [],
            ];
        }

        // 2. Ignored Sample Row
        if (!empty($row['is_sample'])) {
            return [
                'classification' => 'ignored_sample',
                'reason'         => 'Sample or demonstration row marked for deletion.',
                'candidates'     => [],
            ];
        }

        $leadId = trim((string)($row['lead_id'] ?? ''));
        $studentName = trim((string)($row['student_name'] ?? ''));
        $studentPhone = $this->identityRepo->normalizePhone((string)($row['student_phone'] ?? ''));
        $studentEmail = sanitize_email((string)($row['student_email'] ?? ''));
        $parentName = trim((string)($row['parent_name'] ?? ''));
        $parentPhone = $this->identityRepo->normalizePhone((string)($row['parent_phone'] ?? ''));

        // 3. Detect conflicting or duplicate repeated Lead IDs within workbook
        if (!empty($leadId)) {
            if (isset($seenInBatch['lead_id'][$leadId])) {
                $prev = $seenInBatch['lead_id'][$leadId];
                $prevName = strtolower(trim((string)$prev['student_name']));
                $currName = strtolower(trim($studentName));
                $prevPhone = (string)$prev['student_phone'];
                $currPhone = $studentPhone;
                $prevParentName = strtolower(trim((string)($prev['parent_name'] ?? '')));
                $currParentName = strtolower(trim($parentName));
                $prevParentPhone = (string)($prev['parent_phone'] ?? '');
                $currParentPhone = $parentPhone;

                // If name or phone differs, this is a conflicting repeated Lead ID!
                if ($prevName !== $currName || (!empty($prevPhone) && !empty($currPhone) && $prevPhone !== $currPhone)) {
                    return [
                        'classification' => 'conflict',
                        'reason'         => "Conflicting repeated Lead ID '{$leadId}' in row {$row['row_index']} differs from row {$prev['row_index']} ('{$prev['student_name']}' vs '{$studentName}').",
                        'candidates'     => [$prev],
                    ];
                }

                // If parent details differ for same student lead, require explicit resolution
                if (
                    (!empty($prevParentName) && !empty($currParentName) && $prevParentName !== $currParentName) ||
                    (!empty($prevParentPhone) && !empty($currParentPhone) && $prevParentPhone !== $currParentPhone)
                ) {
                    return [
                        'classification' => 'conflict',
                        'reason'         => "Conflicting parent information for repeated Lead ID '{$leadId}' in row {$row['row_index']} differs from row {$prev['row_index']}.",
                        'candidates'     => [$prev],
                    ];
                }

                // Identical repetition is marked duplicate with reference to authoritative source row
                return [
                    'classification'          => 'duplicate',
                    'reason'                  => "Duplicate entry in current import batch (same Lead ID: {$leadId}).",
                    'candidates'              => [],
                    'authoritative_row_index' => (int)$prev['row_index'],
                ];
            }
            $seenInBatch['lead_id'][$leadId] = [
                'row_index'     => $row['row_index'],
                'lead_id'       => $leadId,
                'student_name'  => $studentName,
                'student_phone' => $studentPhone,
                'student_email' => $studentEmail,
                'parent_name'   => $parentName,
                'parent_phone'  => $parentPhone,
            ];
        }

        // Check fallback batch keys (email / phone+name)
        $batchKey = $studentEmail ?: ($studentPhone . '::' . strtolower($studentName));
        if (!empty($batchKey)) {
            if (isset($seenInBatch['other'][$batchKey])) {
                $prev = $seenInBatch['other'][$batchKey];
                $prevParentName = strtolower(trim((string)($prev['parent_name'] ?? '')));
                $currParentName = strtolower(trim($parentName));
                $prevParentPhone = (string)($prev['parent_phone'] ?? '');
                $currParentPhone = $parentPhone;

                if (
                    (!empty($prevParentName) && !empty($currParentName) && $prevParentName !== $currParentName) ||
                    (!empty($prevParentPhone) && !empty($currParentPhone) && $prevParentPhone !== $currParentPhone)
                ) {
                    return [
                        'classification' => 'conflict',
                        'reason'         => "Conflicting parent information for repeated student in row {$row['row_index']} differs from row {$prev['row_index']}.",
                        'candidates'     => [$prev],
                    ];
                }

                return [
                    'classification'          => 'duplicate',
                    'reason'                  => "Duplicate entry in current import batch (same key: {$batchKey}).",
                    'candidates'              => [],
                    'authoritative_row_index' => (int)$prev['row_index'],
                ];
            }
            $seenInBatch['other'][$batchKey] = [
                'row_index'     => $row['row_index'],
                'student_name'  => $studentName,
                'student_phone' => $studentPhone,
                'student_email' => $studentEmail,
                'parent_name'   => $parentName,
                'parent_phone'  => $parentPhone,
            ];
        }

        // 4. Exact Lead ID match against previously imported identity
        if (!empty($leadId)) {
            $existingLead = $this->identityRepo->getIdentityByLeadId($leadId);
            if ($existingLead) {
                // If lead exists and details are consistent -> Confirmed match / Duplicate
                $existingName = strtolower(trim($existingLead['display_name']));
                $incomingName = strtolower($studentName);
                if (empty($incomingName) || $existingName === $incomingName || strpos($existingName, $incomingName) !== false || strpos($incomingName, $existingName) !== false) {
                    return [
                        'classification' => 'confirmed_match',
                        'reason'         => "Matched previously imported Lead ID: {$leadId}",
                        'candidates'     => [$existingLead],
                    ];
                } else {
                    // Same lead ID but completely different name -> Conflict!
                    return [
                        'classification' => 'conflict',
                        'reason'         => "Lead ID '{$leadId}' already assigned to '{$existingLead['display_name']}', but row specifies '{$studentName}'.",
                        'candidates'     => [$existingLead],
                    ];
                }
            }
        }

        // 5. Lookups by Email and Phone
        $emailMatches = !empty($studentEmail) ? $this->identityRepo->findIdentitiesByEmail($studentEmail) : [];
        $phoneMatches = !empty($studentPhone) ? $this->identityRepo->findIdentitiesByPhone($studentPhone) : [];

        // Check WordPress user table as well
        $wpUserByEmail = !empty($studentEmail) ? get_user_by('email', $studentEmail) : null;
        if ($wpUserByEmail && empty($emailMatches)) {
            $idObj = $this->identityRepo->getIdentityByWpUserId((int)$wpUserByEmail->ID);
            if ($idObj) {
                $emailMatches[] = $idObj;
            } else {
                $emailMatches[] = [
                    'id'           => 0,
                    'wp_user_id'   => (int)$wpUserByEmail->ID,
                    'display_name' => $wpUserByEmail->display_name,
                    'email'        => $wpUserByEmail->user_email,
                    'phone'        => get_user_meta((int)$wpUserByEmail->ID, 'phone', true) ?: '',
                    'source'       => 'wp_user',
                ];
            }
        }

        // 6. Evaluate Email Matches
        if (count($emailMatches) === 1) {
            $target = $emailMatches[0];
            $targetName = strtolower(trim($target['display_name']));
            $incomingName = strtolower($studentName);

            // If name is consistent or incoming name empty -> confirmed match
            if (empty($incomingName) || $targetName === $incomingName || soundex($targetName) === soundex($incomingName) || levenshtein($targetName, $incomingName) <= 3) {
                // If phone also matches or either is empty -> confirmed match
                $targetPhone = $this->identityRepo->normalizePhone($target['phone'] ?? '');
                if (empty($targetPhone) || empty($studentPhone) || $targetPhone === $studentPhone) {
                    return [
                        'classification' => 'confirmed_match',
                        'reason'         => "Exact email match with {$target['display_name']} ({$studentEmail}).",
                        'candidates'     => [$target],
                    ];
                } else {
                    // Same email but different phone -> Conflict
                    return [
                        'classification' => 'conflict',
                        'reason'         => "Email matches '{$target['display_name']}', but phone numbers conflict ({$targetPhone} vs {$studentPhone}).",
                        'candidates'     => [$target],
                    ];
                }
            } else {
                // Same email but different name -> Conflict!
                return [
                    'classification' => 'conflict',
                    'reason'         => "Email '{$studentEmail}' belongs to '{$target['display_name']}', but row specifies student '{$studentName}'.",
                    'candidates'     => [$target],
                ];
            }
        } elseif (count($emailMatches) > 1) {
            return [
                'classification' => 'conflict',
                'reason'         => "Email '{$studentEmail}' matches multiple existing identities.",
                'candidates'     => $emailMatches,
            ];
        }

        // 7. Evaluate Phone Matches
        // CRITICAL RULE: Never merge people automatically using phone numbers or names alone.
        if (!empty($phoneMatches)) {
            // Even if single phone match exists, phone numbers alone cannot automatically merge!
            // It MUST be flagged as an ambiguous match / conflict requiring human review!
            $candidateNames = array_map(fn($c) => $c['display_name'], $phoneMatches);
            return [
                'classification' => 'conflict',
                'reason'         => "Phone '{$studentPhone}' matches existing record(s) (" . implode(', ', $candidateNames) . "). Automatic merge prohibited by policy; human verification required.",
                'candidates'     => $phoneMatches,
            ];
        }

        // 8. Evaluate Name Matches when phone and email are not available or different
        if (!empty($studentName)) {
            $nameMatches = $this->identityRepo->searchIdentities($studentName, ['identity_type' => 'student'], 5);
            if (!empty($nameMatches)) {
                // Name matches an existing student, but contact details differ or are missing -> Conflict!
                return [
                    'classification' => 'conflict',
                    'reason'         => "Student name '{$studentName}' matches existing record(s), but contact details do not establish identity. Human confirmation required.",
                    'candidates'     => $nameMatches,
                ];
            }
        }

        // 9. Clean New Lead
        return [
            'classification' => 'new_lead',
            'reason'         => 'No prior matching identity or WordPress user found.',
            'candidates'     => [],
        ];
    }

    /**
     * Classify parent for an import row.
     * Enforces: Never reuse a parent solely by phone, name, or the student's first relationship.
     */
    public function classifyParent(array $row, ?array $matchedStudent = null): array {
        $parentName = trim((string)($row['parent_name'] ?? ''));
        $parentPhone = $this->identityRepo->normalizePhone((string)($row['parent_phone'] ?? ''));

        // If no parent details in the row
        if (empty($parentName) && empty($parentPhone)) {
            return [
                'classification' => 'no_parent',
                'reason'         => null,
                'candidates'     => [],
            ];
        }

        // Search for existing parent identities by phone
        $parentCandidates = [];
        if (!empty($parentPhone)) {
            $matches = $this->identityRepo->findIdentitiesByPhone($parentPhone);
            foreach ($matches as $m) {
                if (($m['identity_type'] ?? '') === 'parent') {
                    $parentCandidates[] = $m;
                }
            }
        }

        // If existing parent candidates found by phone
        if (!empty($parentCandidates)) {
            // Check if this student already has a confirmed relationship with one of these parents
            if (!empty($matchedStudent['id'])) {
                $existingRels = $this->identityRepo->getRelationshipsForStudent((int)$matchedStudent['id']);
                foreach ($existingRels as $rel) {
                    foreach ($parentCandidates as $cand) {
                        if ((int)$rel['parent_identity_id'] === (int)$cand['id']) {
                            // Relationship already confirmed in DB!
                            return [
                                'classification' => 'confirmed_match',
                                'reason'         => "Matches student's established parent relationship ({$cand['display_name']}).",
                                'candidates'     => [$cand],
                            ];
                        }
                    }
                }
            }

            // POLICY: Never reuse a parent solely by phone or name!
            // Flag as conflict requiring explicit human resolution!
            $candNames = array_map(fn($c) => $c['display_name'], $parentCandidates);
            return [
                'classification' => 'conflict',
                'reason'         => "Parent phone '{$parentPhone}' matches existing parent(s) (" . implode(', ', $candNames) . "). Automatic reuse prohibited by policy; human resolution required.",
                'candidates'     => $parentCandidates,
            ];
        }

        // Search by parent name if provided
        if (!empty($parentName)) {
            $nameMatches = $this->identityRepo->searchIdentities($parentName, ['identity_type' => 'parent'], 5);
            if (!empty($nameMatches)) {
                return [
                    'classification' => 'conflict',
                    'reason'         => "Parent name '{$parentName}' matches existing parent record(s), but contact details differ. Automatic reuse prohibited by policy; human resolution required.",
                    'candidates'     => $nameMatches,
                ];
            }
        }

        // Clean New Parent
        return [
            'classification' => 'new_parent',
            'reason'         => 'No prior matching parent identity found; will create new parent record.',
            'candidates'     => [],
        ];
    }
}
