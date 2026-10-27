<?php
declare(strict_types=1);

namespace CNM\Dashboard\Database\Migrations;

use CNM\Dashboard\Database\AbstractMigration;

/**
 * Migration upgrading schema to 8.15.0:
 * Adds explicit catalogue provenance flag to wp_cnm_courses:
 * - is_test_fixture tinyint(1) NOT NULL DEFAULT 0
 * - index idx_is_test_fixture (is_test_fixture)
 *
 * Backfills the confirmed 38 automated test fixture courses using
 * corroborated provenance (requiring both ID and verified fixture slug),
 * ensuring numerical IDs alone in another database are never misclassified.
 * Preserves ambiguous records and deliberate Founder Demo courses (292, 293).
 */
class AddCourseTestFixtureColumnMigration extends AbstractMigration {
    public function getVersion(): string {
        return '8.15.0';
    }

    protected array $requiredColumns = [
        'cnm_courses' => [
            'is_test_fixture',
        ],
    ];

    protected array $requiredIndexes = [
        'cnm_courses' => [
            'idx_is_test_fixture',
        ],
    ];

    public function up(): void {
        $fullTable = $this->prefix('cnm_courses');

        // 1. Add column if it does not already exist
        $this->addColumnIfNotExists('cnm_courses', 'is_test_fixture', 'tinyint(1) NOT NULL DEFAULT 0');

        // 2. Add index if it does not already exist
        $this->addIndexIfNotExists('cnm_courses', 'idx_is_test_fixture', 'INDEX', 'is_test_fixture');

        // 3. Backfill confirmed 38 test fixtures with CORROBORATED PROVENANCE.
        // Numerical IDs alone must never cause records in another database to be
        // classified as fixtures. Both ID and exact verified fixture slug are required.
        $confirmedFixtures = [
            1   => 'refocus-physics-1792690010',
            84  => 'thermodynamics-heat-transfer-concept-mastery-1792703538_232',
            85  => 'thermodynamics-problem-solving-advanced-practice-1792703538_232',
            86  => 'thermodynamics-heat-transfer-concept-mastery-1792703561_327',
            87  => 'thermodynamics-problem-solving-advanced-practice-1792703561_327',
            88  => 'thermodynamics-heat-transfer-concept-mastery-1792703571_395',
            89  => 'thermodynamics-problem-solving-advanced-practice-1792703571_395',
            90  => 'thermodynamics-heat-transfer-concept-mastery-1792703585_273',
            91  => 'thermodynamics-problem-solving-advanced-practice-1792703585_273',
            102 => 'thermodynamics-heat-transfer-concept-mastery-1792703732_567',
            103 => 'thermodynamics-problem-solving-advanced-practice-1792703732_567',
            132 => 'thermodynamics-heat-transfer-concept-mastery-b429dfba',
            133 => 'isolated-course-b-b429dfba',
            134 => 'thermodynamics-problem-solving-advanced-practice-b429dfba',
            161 => 'real-gas-masterclass-7c585a2a',
            164 => 'thermodynamics-masterclass-31d9fb4d',
            165 => 'thermodynamics-masterclass-0b0c59d2',
            166 => 'thermodynamics-masterclass-00b99af9',
            167 => 'thermodynamics-masterclass-7944f084',
            168 => 'thermodynamics-masterclass-0d4e4dc9',
            169 => 'thermodynamics-masterclass-871127f2',
            175 => 'real-gas-masterclass-eff3379b',
            178 => 'thermodynamics-masterclass-c63dc26d',
            179 => 'thermodynamics-masterclass-1dca21a9',
            180 => 'thermodynamics-masterclass-526d4daf',
            181 => 'thermodynamics-masterclass-d5d3c578',
            182 => 'thermodynamics-masterclass-52bc7b3d',
            183 => 'thermodynamics-masterclass-d2e1b2fa',
            184 => 'thermodynamics-masterclass-f2e32a11',
            185 => 'thermodynamics-masterclass-93d10ae6',
            186 => 'thermodynamics-masterclass-3e078ce8',
            192 => 'jee-physics-mechanics-55adcca0',
            228 => 'reconnect-mechanics-4ebb6f6b',
            229 => 'reinforce-mechanics-4ebb6f6b',
            246 => 'reconnect-mechanics-072f1189',
            247 => 'reinforce-mechanics-072f1189',
            303 => 'refocus-physics-1793001542',
            304 => 'refocus-physics-1793001657',
        ];

        $clauses = [];
        foreach ($confirmedFixtures as $id => $slug) {
            $safeSlug = esc_sql($slug);
            $clauses[] = "(`id` = {$id} AND `slug` = '{$safeSlug}')";
        }
        $whereSql = implode(' OR ', $clauses);
        $this->executeSql("UPDATE `{$fullTable}` SET `is_test_fixture` = 1 WHERE {$whereSql}");
    }

    public function down(): void {
        $this->dropIndexIfExists('cnm_courses', 'idx_is_test_fixture');
        $this->dropColumnIfExists('cnm_courses', 'is_test_fixture');
    }
}