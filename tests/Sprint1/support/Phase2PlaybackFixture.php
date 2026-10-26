<?php
declare(strict_types=1);

/**
 * Disposable fixture for the Phase 2 playback-coverage checks.
 *
 * Creates a clearly labelled "[TEST FIXTURE]" RECONNECT course with one lesson that plays
 * app/protected_fixtures/cnm_playback_test_clip_20s.mp4 (measured 20.003 s; metadata 20 s),
 * a two-question checkpoint, and disposable students. Founder course content is never touched.
 *
 * cleanup() removes ONLY rows created for this run: the fixture course tree, its checkpoint,
 * and every wp_cnm_* row whose student_id belongs to a disposable student, then the users.
 */
final class Phase2PlaybackFixture {
    public const CLIP_FILE = 'cnm_playback_test_clip_20s.mp4';
    public const CLIP_DURATION_SECONDS = 20;
    public const THRESHOLD_PCT = 80;

    public string $suffix;
    public int $courseId = 0;
    public int $sectionId = 0;
    public int $lessonId = 0;
    public int $checkpointId = 0;
    /** @var array<string,int> role => user id */
    public array $students = [];
    private bool $cleaned = false;

    public function __construct() {
        $this->suffix = substr(md5(uniqid('p2pb', true)), 0, 8);
    }

    public function clipPath(): string {
        return dirname(untrailingslashit(ABSPATH)) . '/protected_fixtures/' . self::CLIP_FILE;
    }

    public function createStudent(string $role, ?array $entitlement = ['is_unlimited' => true]): int {
        $uname = "p2pb_{$role}_{$this->suffix}";
        $id = wp_create_user($uname, 'StudentPass123!', $uname . '@test.local');
        if (is_wp_error($id)) {
            throw new RuntimeException('Could not create disposable student: ' . $id->get_error_message());
        }
        $u = new WP_User($id);
        $u->set_role('student');
        update_user_meta($id, 'cnm_onboarding_completed', 1);
        update_user_meta($id, 'first_name', ucfirst($role));
        $this->students[$role] = (int) $id;
        if ($entitlement !== null) {
            cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->grantEntitlement((int) $id, 'reconnect', array_merge([
                'source'   => 'phase2_playback_fixture',
                'actor_id' => 1,
                'reason'   => 'Disposable Phase 2 playback test student',
            ], $entitlement));
        }
        return (int) $id;
    }

    public function createCourseTree(): void {
        $repo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
        $this->courseId = $repo->createCourse([
            'title'                    => "[TEST FIXTURE] Playback Coverage Clip {$this->suffix}",
            'slug'                     => "test-fixture-playback-{$this->suffix}",
            'product_code'             => 'reconnect',
            'status'                   => 'published',
            'completion_threshold_pct' => self::THRESHOLD_PCT,
            'created_by'               => 1,
        ]);
        $this->sectionId = $repo->createSection([
            'course_id'  => $this->courseId,
            'title'      => 'Test fixture section (not course content)',
            'sort_order' => 1,
        ]);
        $this->lessonId = $repo->createLesson([
            'course_id'                => $this->courseId,
            'section_id'               => $this->sectionId,
            'title'                    => "[TEST FIXTURE] 20-second playback clip {$this->suffix}",
            'slug'                     => "test-fixture-clip-{$this->suffix}",
            'media_reference'          => self::CLIP_FILE,
            'duration_seconds'         => self::CLIP_DURATION_SECONDS,
            'completion_threshold_pct' => self::THRESHOLD_PCT,
            'status'                   => 'published',
            'sort_order'               => 1,
        ]);
        $chkRepo = cnm_app(\CNM\Dashboard\Database\CheckpointRepository::class);
        $chk = $chkRepo->createOrUpdateCheckpoint($this->lessonId, [
            'title'              => "[TEST FIXTURE] Checkpoint {$this->suffix}",
            'passing_percentage' => 80,
            'questions'          => [
                [
                    'question_text'     => 'Test fixture Q1: which option is correct?',
                    'choices'           => [['id' => 'A', 'text' => 'Option A'], ['id' => 'B', 'text' => 'Option B'], ['id' => 'C', 'text' => 'Option C']],
                    'correct_choice_id' => 'B',
                    'explanation'       => 'Fixture answer key: B.',
                ],
                [
                    'question_text'     => 'Test fixture Q2: which option is correct?',
                    'choices'           => [['id' => 'A', 'text' => 'Option A'], ['id' => 'B', 'text' => 'Option B'], ['id' => 'C', 'text' => 'Option C']],
                    'correct_choice_id' => 'C',
                    'explanation'       => 'Fixture answer key: C.',
                ],
            ],
        ], 1);
        $this->checkpointId = (int) $chk['id'];
        $chkRepo->publishCheckpoint($this->checkpointId);
    }

    /**
     * Remove everything this fixture created. Safe to call more than once.
     *
     * @return array<string,int> rows deleted per table
     */
    public function cleanup(): array {
        if ($this->cleaned) {
            return [];
        }
        $this->cleaned = true;
        global $wpdb;
        $deleted = [];
        $p = $wpdb->prefix;

        if ($this->checkpointId > 0) {
            $deleted['cnm_checkpoint_attempts'] = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_attempts WHERE checkpoint_id = %d", $this->checkpointId));
            $deleted['cnm_checkpoint_questions'] = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoint_questions WHERE checkpoint_id = %d", $this->checkpointId));
            $deleted['cnm_checkpoints'] = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_checkpoints WHERE id = %d", $this->checkpointId));
        }
        if ($this->lessonId > 0) {
            $deleted['cnm_lecture_progress(lesson)'] = (int) $wpdb->query($wpdb->prepare("DELETE FROM {$p}cnm_lecture_progress WHERE lesson_id = %d", $this->lessonId));
        }

        $ids = array_values(array_filter(array_map('intval', $this->students)));
        if (!empty($ids)) {
            $in = implode(',', $ids);
            $tables = $wpdb->get_col($wpdb->prepare(
                "SELECT DISTINCT TABLE_NAME FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'student_id' AND TABLE_NAME LIKE %s",
                $wpdb->esc_like($p . 'cnm_') . '%'
            ));
            foreach ($tables as $t) {
                $n = (int) $wpdb->query("DELETE FROM `{$t}` WHERE student_id IN ({$in})");
                if ($n > 0) {
                    $deleted[$t] = $n;
                }
            }
            foreach ($ids as $id) {
                wp_delete_user($id);
            }
            $deleted['users'] = count($ids);
        }

        $repo = cnm_app(\CNM\Dashboard\Database\CourseRepository::class);
        if ($this->lessonId > 0) { $repo->deleteLesson($this->lessonId); }
        if ($this->sectionId > 0) { $repo->deleteSection($this->sectionId); }
        if ($this->courseId > 0) { $repo->deleteCourse($this->courseId); }
        return $deleted;
    }

    /** Verify nothing from this fixture remains. */
    public function remnants(): array {
        global $wpdb;
        $p = $wpdb->prefix;
        $out = [
            'course'   => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_courses WHERE id = %d", $this->courseId)),
            'lesson'   => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_course_lessons WHERE id = %d", $this->lessonId)),
            'progress' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_lecture_progress WHERE lesson_id = %d", $this->lessonId)),
            'checkpt'  => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$p}cnm_checkpoints WHERE id = %d", $this->checkpointId)),
            'users'    => 0,
        ];
        foreach ($this->students as $id) {
            if (get_userdata($id)) {
                $out['users']++;
            }
        }
        return $out;
    }
}

/**
 * Read-only fingerprint of founder demo content so runs can prove it was not modified.
 */
function phase2_founder_fingerprint(): string {
    global $wpdb;
    $p = $wpdb->prefix;
    $course = $wpdb->get_row("SELECT * FROM {$p}cnm_courses WHERE id = 292", ARRAY_A);
    $lesson = $wpdb->get_row("SELECT * FROM {$p}cnm_course_lessons WHERE id = 436", ARRAY_A);
    $chk = $wpdb->get_row("SELECT * FROM {$p}cnm_checkpoints WHERE id = 99", ARRAY_A);
    return hash('sha256', json_encode([$course, $lesson, $chk]));
}
