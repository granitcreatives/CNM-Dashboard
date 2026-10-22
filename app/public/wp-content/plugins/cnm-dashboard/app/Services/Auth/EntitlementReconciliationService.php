<?php
namespace CNM\Dashboard\Services\Auth;

use CNM\Dashboard\Database\EntitlementRepository;

/**
 * Entitlement Reconciliation Service
 *
 * Inventories legacy usermeta permission shapes and produces dry-run reports
 * without mutating database records.
 * Supports repeatable, idempotent migration of defensible explicit grants with documented provenance.
 * Preserves privacy: zero PII exposed in generated reports.
 */
class EntitlementReconciliationService {
    protected EntitlementRepository $repository;

    public function __construct(EntitlementRepository $repository) {
        $this->repository = $repository;
    }

    /**
     * Generate a dry-run reconciliation inventory without modifying any student records.
     *
     * @return array
     */
    public function generateDryRunReport(): array {
        global $wpdb;

        // Query all students
        $students = $wpdb->get_results("
            SELECT u.ID, u.user_registered
            FROM {$wpdb->users} u
            INNER JOIN {$wpdb->usermeta} m ON u.ID = m.user_id AND m.meta_key = '{$wpdb->prefix}capabilities'
            WHERE m.meta_value LIKE '%\"student\"%'
            ORDER BY u.ID ASC
        ");

        $products = [
            'rise'     => 'cnm_access_rise',
            'rewire'   => 'cnm_access_rewire',
            'refocus'  => 'cnm_access_refocus',
            'full_cnm' => 'cnm_access_full_cnm',
        ];

        $summary = [
            'total_students_inspected' => count($students),
            'explicit_grants'          => [],
            'explicit_denials'         => [],
            'ambiguous_or_missing'     => [],
            'proposed_migrations'      => [],
            'already_migrated'         => [],
            'revoked_skipped'          => [],
            'suspended_skipped'        => [],
        ];

        foreach ($products as $code => $metaKey) {
            $summary['explicit_grants'][$code] = 0;
            $summary['explicit_denials'][$code] = 0;
            $summary['ambiguous_or_missing'][$code] = 0;
        }

        foreach ($students as $student) {
            $studentId = (int)$student->ID;
            $registeredAt = $student->user_registered ?: current_time('mysql', 1);

            // Fetch existing entitlements for this student
            $existing = $this->repository->getStudentEntitlements($studentId);
            $existingProducts = [];
            foreach ($existing as $e) {
                $existingProducts[$e['product_code']] = $e['status'];
            }

            foreach ($products as $productCode => $metaKey) {
                $metaVal = get_user_meta($studentId, $metaKey, true);

                if ($metaVal === '1' || $metaVal === 1) {
                    $summary['explicit_grants'][$productCode]++;

                    if (isset($existingProducts[$productCode])) {
                        $currentStatus = $existingProducts[$productCode];
                        if ($currentStatus === 'active') {
                            $summary['already_migrated'][] = [
                                'student_id'   => $studentId,
                                'product_code' => $productCode,
                                'status'       => 'already_entitled',
                            ];
                        } elseif ($currentStatus === 'revoked') {
                            // Intentionally revoked: MUST NOT silently reactivate via migration or retry
                            $summary['revoked_skipped'][] = [
                                'student_id'   => $studentId,
                                'product_code' => $productCode,
                                'status'       => 'revoked_skipped',
                                'reason'       => 'Entitlement is explicitly revoked; repeat migration will not reactivate.',
                            ];
                        } else {
                            $summary['suspended_skipped'][] = [
                                'student_id'   => $studentId,
                                'product_code' => $productCode,
                                'status'       => 'suspended_skipped',
                            ];
                        }
                    } else {
                        // Propose additive migration with provenance
                        $summary['proposed_migrations'][] = [
                            'student_id'   => $studentId,
                            'product_code' => $productCode,
                            'source'       => 'legacy_migration',
                            'reference_id' => 'legacy_usermeta',
                            'starts_at'    => $registeredAt,
                            'is_unlimited' => 1,
                            'notes'        => "Migrated from explicit legacy {$metaKey} = 1",
                        ];
                    }
                } elseif ($metaVal === '0' || $metaVal === 0) {
                    $summary['explicit_denials'][$productCode]++;
                } else {
                    // Empty string, null, or missing
                    $summary['ambiguous_or_missing'][$productCode]++;
                }
            }
        }

        $summary['totals'] = [
            'explicit_grants_count'      => array_sum($summary['explicit_grants']),
            'explicit_denials_count'     => array_sum($summary['explicit_denials']),
            'ambiguous_missing_count'    => array_sum($summary['ambiguous_or_missing']),
            'proposed_migrations_count'  => count($summary['proposed_migrations']),
            'already_migrated_count'     => count($summary['already_migrated']),
            'revoked_skipped_count'      => count($summary['revoked_skipped']),
            'suspended_skipped_count'    => count($summary['suspended_skipped']),
        ];

        return $summary;
    }

    /**
     * Perform the actual repeatable migration for defensible explicit grants only.
     *
     * @param int $actorId The administrator ID performing the migration (default: current user)
     * @return array Migration results summary
     */
    public function migrateExplicitGrants(int $actorId = 0): array {
        $report = $this->generateDryRunReport();
        $proposed = $report['proposed_migrations'];

        $migrated = [];
        $actor = $actorId ?: get_current_user_id();

        foreach ($proposed as $item) {
            $record = $this->repository->grantEntitlement(
                (int)$item['student_id'],
                $item['product_code'],
                [
                    'source'       => 'legacy_migration',
                    'reference_id' => 'legacy_usermeta',
                    'starts_at'    => $item['starts_at'],
                    'is_unlimited' => 1,
                    'actor_id'     => $actor,
                    'notes'        => $item['notes'],
                    'reason'       => 'Migrated from explicit legacy usermeta grant',
                ]
            );
            $migrated[] = [
                'entitlement_id' => $record['id'],
                'student_id'     => $item['student_id'],
                'product_code'   => $item['product_code'],
            ];
        }

        return [
            'success'               => true,
            'migrated_count'        => count($migrated),
            'already_active_count'  => count($report['already_migrated']),
            'migrated'              => $migrated,
        ];
    }
}
