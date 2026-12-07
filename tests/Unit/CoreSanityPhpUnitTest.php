<?php
declare(strict_types=1);

namespace CNM\Dashboard\Tests\Unit;

use CNM\Dashboard\Commerce\GstInvoiceService;
use CNM\Dashboard\Database\Encryption;
use CNM\Dashboard\Services\ChapterWeightageData;
use CNM\Dashboard\Services\Ops\ProductionPreflightService;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Pure PHP Unit Sanity Test Suite (Zero live WordPress or MySQL dependency).
 *
 * Verifies core domain invariants:
 * 1. ChapterWeightageData exact 100.0% sums across JEE_MAIN, JEE_ADVANCED, NEET & 90 NEET Biology Qs.
 * 2. Zero deleted NTA/NMC syllabus chapters present in the active weightage datasets.
 * 3. AES-256-GCM authenticated encryption round-trip, IV uniqueness, fail-closed key derivation, and tamper rejection.
 * 4. Indian 18% GST (SAC 999293) intra-state (CGST+SGST) vs inter-state (IGST) paise math, GSTIN regex, and FY boundaries.
 * 5. ProductionPreflightService scorecard schema, status transitions (`ready`/`degraded`/`local_dev_incomplete`), and zero secret leakage.
 */
final class CoreSanityPhpUnitTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        $pluginDir = dirname(__DIR__, 2) . '/app/public/wp-content/plugins/cnm-dashboard/';
        if (!class_exists(ChapterWeightageData::class)) {
            require_once $pluginDir . 'app/Autoloader.php';
            \CNM\Dashboard\App\Autoloader::register();
            \CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\App\\', $pluginDir . 'app');
            \CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Services\\', $pluginDir . 'app/Services');
            \CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Database\\', $pluginDir . 'app/Database');
            \CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Commerce\\', $pluginDir . 'app/Commerce');
        }
    }

    public function testChapterWeightageSumsToExactlyOneHundredPercentAcrossAllExams(): void
    {
        $matrix = [
            'JEE_MAIN'     => ['Physics', 'Chemistry', 'Mathematics'],
            'JEE_ADVANCED' => ['Physics', 'Chemistry', 'Mathematics'],
            'NEET'         => ['Physics', 'Chemistry', 'Biology'],
        ];

        foreach ($matrix as $exam => $subjects) {
            foreach ($subjects as $subject) {
                $totals = ChapterWeightageData::getSubjectTotals($exam, $subject);
                $this->assertGreaterThan(0, $totals['chapter_count'], "{$exam} {$subject} must have chapters.");
                $this->assertEqualsWithDelta(
                    100.0,
                    (float) $totals['total_weightage_pct'],
                    0.05,
                    "{$exam} {$subject} must normalize to 100.0%."
                );

                if ($exam === 'NEET' && $subject === 'Biology') {
                    $this->assertSame(90, $totals['total_questions'], 'NEET Biology must sum to exactly 90 questions.');
                }
            }
        }
    }

    public function testDeletedNtaNmcChaptersArePurgedFromWeightageDataset(): void
    {
        $deletedLower = array_map(
            static fn(string $ch): string => strtolower(trim($ch)),
            ChapterWeightageData::DELETED_CHAPTERS
        );
        $this->assertNotEmpty($deletedLower);

        $matrix = [
            'JEE_MAIN'     => ['Physics', 'Chemistry', 'Mathematics'],
            'JEE_ADVANCED' => ['Physics', 'Chemistry', 'Mathematics'],
            'NEET'         => ['Physics', 'Chemistry', 'Biology'],
        ];

        foreach ($matrix as $exam => $subjects) {
            foreach ($subjects as $subject) {
                foreach (['Class 11', 'Class 12'] as $classKey) {
                    $chapters = ChapterWeightageData::getSubjectDataset($exam, $classKey, $subject);
                    foreach (array_keys($chapters) as $chapterName) {
                        $this->assertNotContains(
                            strtolower(trim((string) $chapterName)),
                            $deletedLower,
                            "Deleted NTA/NMC chapter '{$chapterName}' must not exist in {$exam}/{$classKey}/{$subject}."
                        );
                    }
                }
            }
        }
    }

    public function testAes256GcmEncryptionRoundTripAndTamperRejection(): void
    {
        // Fail-closed key derivation when no key material is present
        $failedClosed = false;
        try {
            Encryption::deriveKey('', '', '');
        } catch (RuntimeException $e) {
            $failedClosed = true;
        }
        $this->assertTrue($failedClosed, 'Encryption::deriveKey must fail closed when all key inputs are empty.');

        $derived = Encryption::deriveKey('unit-test-key-material-32-bytes-minimum-len', '', '');
        $this->assertSame(32, strlen($derived), 'Derived AES-256 key must be exactly 32 raw bytes.');

        $prevEnv = getenv('CNM_ENCRYPTION_KEY');
        if (!defined('CNM_ENCRYPTION_KEY')) {
            putenv('CNM_ENCRYPTION_KEY=unit-test-encryption-key-0123456789abcdef0123456789abcdef');
        }

        try {
            $plaintext = 'Unit test student mindset note: calm breath before Physics section.';
            $ct1 = Encryption::encrypt($plaintext);
            $ct2 = Encryption::encrypt($plaintext);

            $this->assertStringStartsWith(Encryption::GCM_PREFIX, $ct1);
            $this->assertNotSame($ct1, $ct2, 'Random 12-byte GCM IV must produce distinct ciphertexts.');
            $this->assertTrue(Encryption::isEncrypted($ct1));
            $this->assertSame($plaintext, Encryption::decrypt($ct1));
            $this->assertSame($plaintext, Encryption::decrypt($ct2));

            // Flip last byte of ciphertext/tag and confirm fail-closed tamper rejection
            $raw = base64_decode(substr($ct1, strlen(Encryption::GCM_PREFIX)), true);
            $this->assertIsString($raw);
            $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 0xFF);
            $tampered = Encryption::GCM_PREFIX . base64_encode($raw);

            $tamperRejected = false;
            try {
                Encryption::decrypt($tampered);
            } catch (RuntimeException $e) {
                $tamperRejected = true;
            }
            $this->assertTrue($tamperRejected, 'Tampered AES-256-GCM ciphertext must throw RuntimeException.');
        } finally {
            if (!defined('CNM_ENCRYPTION_KEY')) {
                if ($prevEnv === false) {
                    putenv('CNM_ENCRYPTION_KEY');
                } else {
                    putenv('CNM_ENCRYPTION_KEY=' . $prevEnv);
                }
            }
        }
    }

    public function testGstBreakdownIntraStateAndInterStateMath(): void
    {
        // 1. Intra-state (Maharashtra -> Maharashtra), tax-inclusive Rs 14,999.00 (1,499,900 paise)
        $intra = GstInvoiceService::calculateGstBreakdown(1499900, 'Maharashtra', true, 1800, 'Maharashtra');
        $this->assertTrue($intra['is_intra_state']);
        $this->assertSame('999293', $intra['sac_code']);
        $this->assertSame(0, $intra['igst_paise']);
        $this->assertGreaterThan(0, $intra['cgst_paise']);
        $this->assertGreaterThan(0, $intra['sgst_paise']);
        $this->assertSame(
            $intra['total_paise'],
            $intra['taxable_paise'] + $intra['cgst_paise'] + $intra['sgst_paise'] + $intra['igst_paise'],
            'Intra-state paise components must sum exactly to total_paise.'
        );

        // 2. Inter-state (Maharashtra -> Karnataka), tax-exclusive Rs 10,000.00 (1,000,000 paise)
        $inter = GstInvoiceService::calculateGstBreakdown(1000000, 'Karnataka', false, 1800, 'Maharashtra');
        $this->assertFalse($inter['is_intra_state']);
        $this->assertSame(0, $inter['cgst_paise']);
        $this->assertSame(0, $inter['sgst_paise']);
        $this->assertSame(180000, $inter['igst_paise']);
        $this->assertSame(1180000, $inter['total_paise']);

        // 3. GSTIN validation and Indian Financial Year boundary (Mar 31 vs Apr 1)
        $this->assertTrue(GstInvoiceService::isValidGstin('27AABCC1234D1Z5'));
        $this->assertFalse(GstInvoiceService::isValidGstin('INVALID-GSTIN'));
        $this->assertSame(
            'FY25-26',
            GstInvoiceService::getIndianFinancialYearLabel(new DateTimeImmutable('2026-03-31 12:00:00', new DateTimeZone('Asia/Kolkata')))
        );
        $this->assertSame(
            'FY26-27',
            GstInvoiceService::getIndianFinancialYearLabel(new DateTimeImmutable('2026-04-01 12:00:00', new DateTimeZone('Asia/Kolkata')))
        );
    }

    public function testProductionPreflightScorecardSchemaWithoutLiveDb(): void
    {
        $sentinelSecret = 'UNIT_TEST_TOP_SECRET_DO_NOT_LEAK_948271';

        $fullProdConfig = [
            'CNM_COMMERCE_GATEWAY_MODE'          => 'live',
            'CNM_COMMERCE_KEY_ID'                => 'rzp_live_unitcheck001',
            'CNM_COMMERCE_KEY_SECRET'            => $sentinelSecret,
            'CNM_COMMERCE_WEBHOOK_SECRET'        => $sentinelSecret . '_wh',
            'CNM_SUPPLIER_STATE'                 => 'Maharashtra',
            'CNM_SUPPLIER_GSTIN'                 => '27AABCC1234D1Z5',
            'CNM_SUPPLIER_LEGAL_NAME'            => 'CNM Learning Solutions Private Limited',
            'CNM_MEDIA_PROVIDER'                 => 'cloudflare_stream',
            'CNM_CLOUDFLARE_CUSTOMER_SUBDOMAIN'  => 'customer-unit.cloudflarestream.com',
            'CNM_CLOUDFLARE_SIGNING_KEY'         => $sentinelSecret . '_cf',
            'CNM_WHATSAPP_PROVIDER'              => 'meta_cloud',
            'CNM_WHATSAPP_API_KEY'               => $sentinelSecret . '_wa',
            'CNM_WHATSAPP_PHONE_ID'              => '1000999888777',
            'CNM_OTP_PROVIDER'                   => 'msg91',
            'CNM_OTP_API_KEY'                    => $sentinelSecret . '_otp',
            'CNM_ENCRYPTION_KEY'                 => $sentinelSecret . '_aes256gcm_padding_32b',
            'CNM_GOOGLE_OAUTH_CLIENT_ID'         => 'unit-client-id.apps.googleusercontent.com',
            'CNM_GOOGLE_OAUTH_CLIENT_SECRET'     => $sentinelSecret . '_oauth',
        ];

        $healthyProdRuntime = [
            'wp_environment_type'           => 'production',
            'target_schema_version'         => '8.30.0',
            'db_connected'                  => true,
            'schema_version'                => '8.30.0',
            'failed_outbox_count'           => 0,
            'reconciliation_required_count' => 0,
            'extensions'                    => ['openssl' => true, 'curl' => true, 'zip' => true, 'mbstring' => true],
            'wp_debug_display'              => false,
            'disable_wp_cron'               => true,
            'is_ssl'                        => true,
        ];

        // 1. Fully configured production -> status === 'ready' and ZERO leaked secrets
        $readySvc = new ProductionPreflightService($fullProdConfig, $healthyProdRuntime);
        $readyReport = $readySvc->evaluatePreflight();
        $this->assertSame(ProductionPreflightService::STATUS_READY, $readyReport['status']);
        $this->assertSame(0, $readyReport['summary']['failed_critical']);
        $this->assertSame(0, $readyReport['summary']['failed_warning']);
        $this->assertNotEmpty($readyReport['checks']);
        foreach ($readyReport['checks'] as $check) {
            $this->assertArrayHasKey('severity', $check);
            $this->assertArrayHasKey('passed', $check);
            $this->assertArrayHasKey('action', $check);
        }
        $encoded = json_encode($readyReport);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString($sentinelSecret, $encoded, 'Preflight output must NEVER leak raw secret values.');

        // 2. Local dev missing prod credentials but healthy DB+schema+extensions -> 'local_dev_incomplete'
        $localSvc = new ProductionPreflightService([], array_merge($healthyProdRuntime, [
            'wp_environment_type' => 'local',
            'is_ssl'              => false,
            'disable_wp_cron'     => false,
        ]));
        $localReport = $localSvc->evaluatePreflight();
        $this->assertSame(ProductionPreflightService::STATUS_LOCAL_DEV_INCOMPLETE, $localReport['status']);

        // 3. Disconnected DB -> 'degraded' and readiness probe returns ready=false
        $brokenSvc = new ProductionPreflightService($fullProdConfig, array_merge($healthyProdRuntime, [
            'db_connected' => false,
        ]));
        $brokenReport = $brokenSvc->evaluatePreflight();
        $this->assertSame(ProductionPreflightService::STATUS_DEGRADED, $brokenReport['status']);
        $probe = $brokenSvc->checkReadinessProbe();
        $this->assertFalse($probe['ready']);
        $this->assertSame('unhealthy', $probe['status']);
    }
}
