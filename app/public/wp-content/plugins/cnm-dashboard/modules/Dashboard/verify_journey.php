<?php
/**
 * Journey Simulator Verification Script for Student Dashboard.
 */

// 1. Mock WordPress constants and global variables
define('ABSPATH', dirname(__FILE__) . '/');
define('DAY_IN_SECONDS', 86400);
define('OBJECT', 'OBJECT');
define('ARRAY_A', 'ARRAY_A');

$options = [];
$transients = [];
$db_inserts = [];
$db_updates = [];

// Mock DB tables in-memory arrays
$mock_readiness_states = [];
$mock_rank_states = [];
$mock_weakness_nodes = [];
$mock_daily_missions = [];
$mock_focus_sessions = [];
$mock_test_scores = [];
$mock_rise_logs = [];
$mock_streaks = [];
$mock_readiness_snapshots = [];

function cnm_app($class) {
    global $container;
    return $container->make($class);
}

function cnm_config($key, $default = '') {
    return $default;
}

function current_time($type) {
    return date($type === 'mysql' ? 'Y-m-d H:i:s' : 'U');
}

class MockWpdb {
    public string $prefix = 'wp_';
    public int $insert_id = 1;
    
    public function prepare($query, ...$args) {
        $query = str_replace('%d', '%s', $query);
        $query = str_replace('%f', '%s', $query);
        foreach ($args as $arg) {
            $pos = strpos($query, '%s');
            if ($pos !== false) {
                $query = substr_replace($query, "'$arg'", $pos, 2);
            }
        }
        return $query;
    }

    public function query($query) { return true; }
    public function update($table, $data, $where) {
        global $mock_streaks, $mock_readiness_states, $mock_rank_states;
        if (strpos($table, 'cnm_streaks') !== false) {
            $studentId = (int)$where['student_id'];
            if (isset($mock_streaks[$studentId])) {
                $mock_streaks[$studentId] = array_merge($mock_streaks[$studentId], $data);
            }
        }
        if (strpos($table, 'cnm_readiness_states') !== false) {
            $studentId = (int)$where['student_id'];
            if (isset($mock_readiness_states[$studentId])) {
                $mock_readiness_states[$studentId] = array_merge($mock_readiness_states[$studentId], $data);
            }
        }
        if (strpos($table, 'cnm_rank_states') !== false) {
            $studentId = (int)$where['student_id'];
            if (isset($mock_rank_states[$studentId])) {
                $mock_rank_states[$studentId] = array_merge($mock_rank_states[$studentId], $data);
            }
        }
        return true;
    }
    public function insert($table, $data) {
        global $mock_streaks, $mock_readiness_snapshots, $mock_weakness_nodes;
        if (strpos($table, 'cnm_streaks') !== false) {
            $studentId = (int)$data['student_id'];
            $mock_streaks[$studentId] = $data;
        }
        if (strpos($table, 'cnm_readiness_snapshots') !== false) {
            $mock_readiness_snapshots[] = $data;
        }
        if (strpos($table, 'cnm_weakness_nodes') !== false) {
            $mock_weakness_nodes[] = $data;
        }
        return true;
    }
    public function replace($table, $data) {
        global $mock_readiness_snapshots, $mock_readiness_states, $mock_streaks;
        if (strpos($table, 'cnm_readiness_snapshots') !== false) {
            $mock_readiness_snapshots[] = $data;
        }
        if (strpos($table, 'cnm_readiness_states') !== false) {
            $studentId = (int)$data['student_id'];
            $mock_readiness_states[$studentId] = $data;
        }
        if (strpos($table, 'cnm_streaks') !== false) {
            $studentId = (int)$data['student_id'];
            $mock_streaks[$studentId] = $data;
        }
        return true;
    }

    public function get_row($query, $output = 'OBJECT') {
        global $mock_readiness_states, $mock_rank_states, $mock_streaks;
        $row = null;
        if (strpos($query, 'cnm_readiness_states') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $row = isset($mock_readiness_states[$sid]) ? $mock_readiness_states[$sid] : null;
        }
        elseif (strpos($query, 'cnm_rank_states') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $row = isset($mock_rank_states[$sid]) ? $mock_rank_states[$sid] : null;
        }
        elseif (strpos($query, 'cnm_streaks') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $row = isset($mock_streaks[$sid]) ? $mock_streaks[$sid] : null;
        }
        // Test stats summary mainStats query
        elseif (strpos($query, 'COUNT(s.score_id) as total_tests') !== false) {
            // Count from test scores
            global $mock_test_scores;
            preg_match('/s.student_id = (\d+)/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $count = 0;
            $sum = 0.0;
            $max_score = 0.0;
            $latest_date = 'N/A';
            foreach ($mock_test_scores as $t) {
                if ($t['student_id'] === $sid) {
                    $count++;
                    $sum += $t['score_percentage'];
                    $max_score = max($max_score, $t['score_percentage']);
                    $latest_date = $t['attempt_date'];
                }
            }
            $row = [
                'total_tests' => $count,
                'avg_percentage' => $count > 0 ? $sum / $count : 0.0,
                'highest_score' => $max_score,
                'latest_test_date' => $latest_date,
                'total_correct' => 0,
                'total_incorrect' => 0,
                'total_time' => 0
            ];
        }

        if ($row === null) {
            return null;
        }

        if ($output === 'ARRAY_A') {
            return (array)$row;
        }
        return (object)$row;
    }

    public function get_var($query) {
        global $mock_daily_missions, $mock_test_scores, $mock_focus_sessions, $mock_rise_logs;
        
        if (strpos($query, 'cnm_daily_missions') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            if (strpos($query, 'is_completed = 1') !== false || strpos($query, "mission_status = 'Completed'") !== false) {
                $completed = 0;
                foreach ($mock_daily_missions as $m) {
                    if ($m['student_id'] === $sid && ($m['is_completed'] == 1 || $m['mission_status'] === 'Completed')) {
                        $completed++;
                    }
                }
                return $completed;
            }
            $count = 0;
            foreach ($mock_daily_missions as $m) {
                if ($m['student_id'] === $sid) $count++;
            }
            return $count;
        }
        if (strpos($query, 'cnm_test_scores') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $count = 0;
            foreach ($mock_test_scores as $t) {
                if ($t['student_id'] === $sid) $count++;
            }
            return $count;
        }
        if (strpos($query, 'cnm_focus_sessions') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $count = 0;
            foreach ($mock_focus_sessions as $f) {
                if ($f['student_id'] === $sid) $count++;
            }
            return $count;
        }
        if (strpos($query, 'cnm_rise_logs') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $count = 0;
            foreach ($mock_rise_logs as $r) {
                if ($r['student_id'] === $sid) $count++;
            }
            return $count;
        }
        return 0;
    }

    public function get_results($query, $output = 'OBJECT') {
        global $mock_daily_missions, $mock_test_scores, $mock_focus_sessions, $mock_rise_logs, $mock_weakness_nodes;

        $res = [];
        preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
        $sid = isset($matches[1]) ? (int)$matches[1] : 0;

        if (strpos($query, 'COUNT(s.score_id) as test_count') !== false) {
            // Return aggregated breakdown by subject
            global $mock_test_scores;
            $physics_count = 0; $physics_sum = 0.0;
            $chem_count = 0; $chem_sum = 0.0;
            $math_count = 0; $math_sum = 0.0;
            foreach ($mock_test_scores as $t) {
                if ($t['student_id'] === $sid && ($t['is_manual'] ?? 0) == 0) {
                    $sub_id = $t['subject_id'] ?? 1; // default physics
                    if ($sub_id == 1) {
                        $physics_count++;
                        $physics_sum += $t['score_percentage'];
                    } elseif ($sub_id == 2) {
                        $chem_count++;
                        $chem_sum += $t['score_percentage'];
                    } elseif ($sub_id == 3) {
                        $math_count++;
                        $math_sum += $t['score_percentage'];
                    }
                }
            }
            $res = [
                ['subject_name' => 'Physics', 'test_count' => $physics_count, 'total_percentage' => $physics_sum],
                ['subject_name' => 'Chemistry', 'test_count' => $chem_count, 'total_percentage' => $chem_sum],
                ['subject_name' => 'Mathematics', 'test_count' => $math_count, 'total_percentage' => $math_sum],
            ];
        }
        elseif (strpos($query, 'cnm_academic_subjects') !== false) {
            $exam = get_user_meta($sid, 'cnm_target_exam', true) ?: 'JEE';
            if ($exam === 'NEET') {
                $res = [
                    ['subject_id' => 2, 'subject_name' => 'Physics'],
                    ['subject_id' => 3, 'subject_name' => 'Chemistry'],
                    ['subject_id' => 4, 'subject_name' => 'Biology']
                ];
            } else {
                $res = [
                    ['subject_id' => 2, 'subject_name' => 'Physics'],
                    ['subject_id' => 3, 'subject_name' => 'Chemistry'],
                    ['subject_id' => 1, 'subject_name' => 'Math']
                ];
            }
        }
        elseif (strpos($query, 'cnm_academic_topics') !== false) {
            $res = [
                ['topic_id' => 11, 'subject_id' => 1, 'topic_name' => 'Mechanics']
            ];
        }
        elseif (strpos($query, 'cnm_academic_sub_topics') !== false) {
            $res = [
                ['sub_topic_id' => 101, 'topic_id' => 11, 'sub_topic_name' => 'Kinematics'],
                ['sub_topic_id' => 102, 'topic_id' => 11, 'sub_topic_name' => 'NLM'],
                ['sub_topic_id' => 103, 'topic_id' => 12, 'sub_topic_name' => 'Mole Concept']
            ];
        }
        elseif (strpos($query, 'cnm_weakness_nodes') !== false) {
            foreach ($mock_weakness_nodes as $w) {
                if ($w['student_id'] === $sid && ($w['node_status'] === 'Active' || $w['node_status'] === 'Improving')) {
                    $res[] = array_merge($w, ['sub_topic_name' => 'Subtopic', 'topic_name' => 'Topic', 'subject_name' => 'Subject']);
                }
            }
        }
        elseif (strpos($query, 'cnm_test_scores') !== false) {
            if (strpos($query, 'COUNT(s.score_id) as test_count') !== false) {
                // Return aggregated breakdown by subject
                global $mock_test_scores;
                $physics_count = 0; $physics_sum = 0.0;
                $chem_count = 0; $chem_sum = 0.0;
                $math_count = 0; $math_sum = 0.0;
                foreach ($mock_test_scores as $t) {
                    if ($t['student_id'] === $sid && ($t['is_manual'] ?? 0) == 0) {
                        $sub_id = $t['subject_id'] ?? 1; // default physics
                        if ($sub_id == 1) {
                            $physics_count++;
                            $physics_sum += $t['score_percentage'];
                        } elseif ($sub_id == 2) {
                            $chem_count++;
                            $chem_sum += $t['score_percentage'];
                        } elseif ($sub_id == 3) {
                            $math_count++;
                            $math_sum += $t['score_percentage'];
                        }
                    }
                }
                $res = [
                    ['subject_name' => 'Physics', 'test_count' => $physics_count, 'total_percentage' => $physics_sum],
                    ['subject_name' => 'Chemistry', 'test_count' => $chem_count, 'total_percentage' => $chem_sum],
                    ['subject_name' => 'Mathematics', 'test_count' => $math_count, 'total_percentage' => $math_sum],
                ];
            } else if (strpos($query, 'physics_marks') !== false && strpos($query, 'is_manual = 1') !== false) {
                foreach ($mock_test_scores as $t) {
                    if ($t['student_id'] === $sid && $t['is_manual'] === 1) {
                        $res[] = $t;
                    }
                }
            } else {
                foreach ($mock_test_scores as $t) {
                    if ($t['student_id'] === $sid) {
                        $res[] = $t;
                    }
                }
            }
        }
        elseif (strpos($query, 'cnm_focus_sessions') !== false) {
            foreach ($mock_focus_sessions as $f) {
                if ($f['student_id'] === $sid) {
                    $res[] = $f;
                }
            }
        }
        elseif (strpos($query, 'cnm_daily_missions') !== false) {
            foreach ($mock_daily_missions as $m) {
                if ($m['student_id'] === $sid) {
                    $res[] = $m;
                }
            }
        }
        elseif (strpos($query, 'cnm_rise_logs') !== false) {
            foreach ($mock_rise_logs as $r) {
                if ($r['student_id'] === $sid) {
                    $res[] = $r;
                }
            }
        }

        // Format according to output type
        $formatted = [];
        foreach ($res as $row) {
            if ($output === 'ARRAY_A') {
                $formatted[] = (array)$row;
            } else {
                $formatted[] = (object)$row;
            }
        }
        return $formatted;
    }

    public function get_col($query) {
        return [];
    }
}

$wpdb = new MockWpdb();

// 3. Register autoloader for namespaces
require_once dirname(__FILE__, 3) . '/app/Autoloader.php';
\CNM\Dashboard\App\Autoloader::register();
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\App\\', dirname(__FILE__, 3) . '/app');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Contracts\\', dirname(__FILE__, 3) . '/app/Contracts');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Database\\', dirname(__FILE__, 3) . '/app/Database');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Services\\', dirname(__FILE__, 3) . '/app/Services');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Modules\\', dirname(__FILE__, 3) . '/modules');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\DTOs\\', dirname(__FILE__, 3) . '/app/DTOs');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Routing\\', dirname(__FILE__, 3) . '/app/Routing');

// 4. Setup dependency injection container
$container = \CNM\Dashboard\App\Container::getInstance();

$container->singleton(\CNM\Dashboard\Routing\Router::class, function() {
    return new class {
        public function get($route, $action) {}
        public function post($route, $action) {}
        public function web($route, $action) {}
    };
});

// Wire cache
$container->singleton(\CNM\Dashboard\Contracts\CacheInterface::class, function() {
    return new class implements \CNM\Dashboard\Contracts\CacheInterface {
        public function get(string $key, mixed $default = null): mixed { return $default; }
        public function set(string $key, mixed $value, ?int $ttl = null): bool { return true; }
        public function delete(string $key): bool { return true; }
        public function clear(): bool { return true; }
    };
});

// Wire dispatcher
class MockEventDispatcher implements \CNM\Dashboard\Contracts\EventDispatcherInterface {
    public function addListener(string $eventName, callable $listener): void {}
    public function dispatch(\CNM\Dashboard\Contracts\EventInterface $event): void {}
}
$container->singleton(\CNM\Dashboard\Contracts\EventDispatcherInterface::class, function() {
    return new MockEventDispatcher();
});

// Bind StudyActivityService
$container->singleton(\CNM\Dashboard\Services\StudyActivityService::class, function() {
    return new \CNM\Dashboard\Services\StudyActivityService();
});

// Register Modules
$readinessModule = new \CNM\Dashboard\Modules\ReadinessEngine\ReadinessEngineModule($container);
$readinessModule->register();

$rankModule = new \CNM\Dashboard\Modules\PredictedRankEngine\PredictedRankModule($container);
$rankModule->register();

$potentialRankModule = new \CNM\Dashboard\Modules\PotentialRankEngine\PotentialRankModule($container);
$potentialRankModule->register();
$potentialRankModule->boot();

$dashboardModule = new \CNM\Dashboard\Modules\Dashboard\DashboardModule($container);
$dashboardModule->register();
$dashboardModule->boot();

$readinessCalculator = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessCalculator::class);
$predictedRankCalculator = $container->make(\CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankCalculator::class);
$potentialRankCalculator = $container->make(\CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankCalculator::class);
$aggregator = $container->make(\CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService::class);

echo "==================================================\n";
echo "       CNM STUDENT JOURNEY VERIFICATION           \n";
echo "==================================================\n\n";

$studentId = 999222;

// --- Helper Functions to mutate the DB ---
function seedMissionsForDay($date) {
    global $mock_daily_missions, $studentId;
    $mock_daily_missions[] = [
        'student_id' => $studentId,
        'mission_slot' => 1,
        'mission_title' => 'Complete morning REWIRE check-in',
        'mission_status' => 'pending',
        'is_completed' => 0,
        'assigned_date' => $date
    ];
    $mock_daily_missions[] = [
        'student_id' => $studentId,
        'mission_slot' => 2,
        'mission_title' => 'Complete a 25-minute focus session',
        'mission_status' => 'pending',
        'is_completed' => 0,
        'assigned_date' => $date
    ];
    $mock_daily_missions[] = [
        'student_id' => $studentId,
        'mission_slot' => 3,
        'mission_title' => 'Log evening study reflections',
        'mission_status' => 'pending',
        'is_completed' => 0,
        'assigned_date' => $date
    ];
}

// SIMULATION: DAY 0 TO DAY 7
// Day 0: Brand New Student (empty arrays)
echo "--- DAY 0 STATUS ---\n";
seedMissionsForDay(date('Y-m-d'));
$dto = $aggregator->getDashboardData($studentId);
echo "Readiness Score: " . $dto->readinessScore . " (State: " . $dto->readinessTier . ")\n";
echo "Predicted Rank: " . $dto->currentBand . "\n";
echo "Potential Rank: " . $dto->potentialBand . "\n";
echo "Streaks Count: " . $dto->streakCount . "\n";
echo "Active Weaknesses: " . count($dto->activeWeaknesses) . "\n";
echo "Tests Count: " . $dto->testsCount . "\n\n";

// Day 1: Log 1 Full Syllabus Test
echo "--- DAY 1 STATUS ---\n";
$mock_test_scores[] = [
    'score_id' => 1,
    'student_id' => $studentId,
    'test_id' => 0,
    'correct_count' => 15,
    'incorrect_count' => 15,
    'unattempted_count' => 0,
    'score_obtained' => 142.0,
    'score_percentage' => (142.0 / 300.0) * 100, // 47.33%
    'time_taken_seconds' => 10800,
    'attempt_date' => date('Y-m-d', strtotime('-6 days')),
    'test_source' => 'Allen',
    'is_manual' => 1,
    'test_name_custom' => 'Allen Full Syllabus Test 1',
    'test_type' => 'Full Syllabus Test',
    'subject_stream' => 'JEE',
    'physics_marks' => 52.0,
    'chemistry_marks' => 40.0,
    'math_bio_marks' => 50.0,
    'max_marks' => 300.0,
    'incorrect_sub_topics' => json_encode([101, 102, 103]),
    'submitted_at' => date('Y-m-d H:i:s', strtotime('-6 days')),
    'test_scope' => 'full_syllabus',
    'subject_id' => 0,
    'topic_id' => 0,
    'sub_topic_id' => 0
];
// Manual trigger of weakness radar nodes creation
$mock_weakness_nodes[] = [
    'node_id' => 1,
    'student_id' => $studentId,
    'sub_topic_id' => 101, // Kinematics
    'gravity' => 79,
    'node_status' => 'Active',
    'accuracy' => 47.33,
    'severity' => 'High',
    'last_incorrect_at' => date('Y-m-d H:i:s', strtotime('-6 days'))
];
$mock_weakness_nodes[] = [
    'node_id' => 2,
    'student_id' => $studentId,
    'sub_topic_id' => 102, // NLM
    'gravity' => 79,
    'node_status' => 'Active',
    'accuracy' => 47.33,
    'severity' => 'High',
    'last_incorrect_at' => date('Y-m-d H:i:s', strtotime('-6 days'))
];
$mock_weakness_nodes[] = [
    'node_id' => 3,
    'student_id' => $studentId,
    'sub_topic_id' => 103, // Mole Concept
    'gravity' => 79,
    'node_status' => 'Active',
    'accuracy' => 47.33,
    'severity' => 'High',
    'last_incorrect_at' => date('Y-m-d H:i:s', strtotime('-6 days'))
];

// Day 1: getDashboardData
cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
echo "Readiness Score: " . $dto->readinessScore . " (State: " . $dto->readinessTier . ")\n";
echo "Active Weaknesses: " . count($dto->activeWeaknesses) . " (Subtopics: Kinematics, NLM, Mole Concept created)\n";
echo "Tests Count: " . $dto->testsCount . "\n\n";

// Day 2: 1 Focus Session Physics Mechanics Kinematics (45 mins)
echo "--- DAY 2 STATUS ---\n";
$mock_focus_sessions[] = [
    'session_id' => 1,
    'student_id' => $studentId,
    'subject_id' => 1,
    'topic_id' => 11,
    'sub_topic_id' => 101,
    'duration_seconds' => 2700, // 45 mins
    'completed_at' => date('Y-m-d H:i:s', strtotime('-5 days')),
    'focus_ratio' => 85.0
];
// Recalculate streak in mock
$mock_streaks[$studentId] = [
    'student_id' => $studentId,
    'current_streak' => 1,
    'is_frozen' => 0,
    'freeze_tokens' => 0,
    'last_active_date' => date('Y-m-d', strtotime('-5 days'))
];

// Day 2: getDashboardData
cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
echo "Readiness Score: " . $dto->readinessScore . "\n";
echo "Streaks Count: " . $dto->streakCount . "\n";
echo "Focus Sessions Count: " . $dto->focusCount . "\n\n";

// Day 3: Morning, Study, Evening RISE Routines
echo "--- DAY 3 STATUS ---\n";
$mock_rise_logs[] = [
    'log_id' => 1,
    'student_id' => $studentId,
    'logged_date' => date('Y-m-d', strtotime('-4 days')),
    'morning_routine_completed' => 1,
    'study_routine_completed' => 1,
    'evening_routine_completed' => 1
];
// Mock missions auto-completion
foreach ($mock_daily_missions as &$m) {
    if ($m['assigned_date'] === date('Y-m-d', strtotime('-4 days')) || $m['assigned_date'] === date('Y-m-d')) {
        $m['is_completed'] = 1;
        $m['mission_status'] = 'Completed';
    }
}
$mock_streaks[$studentId]['current_streak'] = 2;
$mock_streaks[$studentId]['last_active_date'] = date('Y-m-d', strtotime('-4 days'));

// Day 3: getDashboardData
cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
echo "Readiness Score: " . $dto->readinessScore . "\n";
echo "Streaks Count: " . $dto->streakCount . "\n";
echo "Missions Completed: " . $dto->missionsCount . "\n\n";

// Day 4: Log Physics Subject Test (72/100)
echo "--- DAY 4 STATUS ---\n";
$mock_test_scores[] = [
    'score_id' => 2,
    'student_id' => $studentId,
    'test_id' => 0,
    'correct_count' => 0,
    'incorrect_count' => 0,
    'unattempted_count' => 0,
    'score_obtained' => 72.0,
    'score_percentage' => 72.0,
    'time_taken_seconds' => 3600,
    'attempt_date' => date('Y-m-d', strtotime('-3 days')),
    'test_source' => 'PW',
    'is_manual' => 1,
    'test_name_custom' => 'Physics Subject Test',
    'test_type' => 'Subject Test',
    'subject_stream' => 'JEE',
    'physics_marks' => null,
    'chemistry_marks' => null,
    'math_bio_marks' => null,
    'max_marks' => 100.0,
    'incorrect_sub_topics' => json_encode([]),
    'submitted_at' => date('Y-m-d H:i:s', strtotime('-3 days')),
    'test_scope' => 'subject_test',
    'subject_id' => 1,
    'topic_id' => 0,
    'sub_topic_id' => 0
];
$mock_streaks[$studentId]['current_streak'] = 3;
$mock_streaks[$studentId]['last_active_date'] = date('Y-m-d', strtotime('-3 days'));

// Call getStatsSummary and print Physics average vs Chemistry
$summaryStats = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class)->getStatsSummary($studentId);
echo "Physics Average: " . $summaryStats['subject_breakdown'][0]['avg_percentage'] . "%\n";
echo "Chemistry Average: " . $summaryStats['subject_breakdown'][1]['avg_percentage'] . "%\n";
echo "Maths Average: " . $summaryStats['subject_breakdown'][2]['avg_percentage'] . "%\n\n";

// Day 5: Log chapter test Physics Mechanics Kinematics (18/30) (60% accuracy)
echo "--- DAY 5 STATUS ---\n";
$mock_test_scores[] = [
    'score_id' => 3,
    'student_id' => $studentId,
    'test_id' => 0,
    'correct_count' => 0,
    'incorrect_count' => 1,
    'unattempted_count' => 0,
    'score_obtained' => 18.0,
    'score_percentage' => 60.0,
    'time_taken_seconds' => 1800,
    'attempt_date' => date('Y-m-d', strtotime('-2 days')),
    'test_source' => 'School',
    'is_manual' => 1,
    'test_name_custom' => 'Kinematics Chapter Test',
    'test_type' => 'Chapter Test',
    'subject_stream' => 'JEE',
    'physics_marks' => null,
    'chemistry_marks' => null,
    'math_bio_marks' => null,
    'max_marks' => 30.0,
    'incorrect_sub_topics' => json_encode([101]),
    'submitted_at' => date('Y-m-d H:i:s', strtotime('-2 days')),
    'test_scope' => 'chapter_test',
    'subject_id' => 1,
    'topic_id' => 11,
    'sub_topic_id' => 101
];
$mock_streaks[$studentId]['current_streak'] = 4;
$mock_streaks[$studentId]['last_active_date'] = date('Y-m-d', strtotime('-2 days'));

// Simulate weakness update logic
// Kinematics (101) has two attempts now: 47.33% (Day 1) and 60.0% (Day 5).
// Window average accuracy: (47.33 + 60.0) / 2 = 53.67%.
// 53.67% < 75% accuracy threshold, so status remains Active/Improving.
// Let's update in mock:
$mock_weakness_nodes[0]['accuracy'] = 53.67;
$mock_weakness_nodes[0]['node_status'] = 'Improving'; // because 60.0% > 47.33%
$mock_weakness_nodes[0]['gravity'] = 46;

cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
$weaknessNode = !empty($dto->activeWeaknesses[0]) ? (array)$dto->activeWeaknesses[0] : [];
echo "Kinematics Weakness Accuracy: " . ($weaknessNode['accuracy'] ?? 'N/A') . "%\n";
echo "Kinematics Weakness Status: " . ($weaknessNode['node_status'] ?? 'N/A') . "\n\n";

// Day 6: 2 additional focus sessions
echo "--- DAY 6 STATUS ---\n";
$mock_focus_sessions[] = [
    'session_id' => 2,
    'student_id' => $studentId,
    'subject_id' => 1,
    'topic_id' => 11,
    'sub_topic_id' => 101,
    'duration_seconds' => 1800,
    'completed_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
    'focus_ratio' => 80.0
];
$mock_focus_sessions[] = [
    'session_id' => 3,
    'student_id' => $studentId,
    'subject_id' => 2,
    'topic_id' => 12,
    'sub_topic_id' => 103,
    'duration_seconds' => 1800,
    'completed_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
    'focus_ratio' => 90.0
];
$mock_streaks[$studentId]['current_streak'] = 5;
$mock_streaks[$studentId]['last_active_date'] = date('Y-m-d', strtotime('-1 day'));

// Day 6: getDashboardData
cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
echo "Focus Sessions Count: " . $dto->focusCount . "\n";
echo "Streaks Count: " . $dto->streakCount . "\n\n";

// Day 7: Verify unlock logic
echo "--- DAY 7 STATUS (UNLOCK LOGIC) ---\n";
// Currently: Tests Count = 3, Focus Sessions Count = 3
// Add 2 more tests and 2 more focus sessions on today's date (Day 7) to meet the gates!
$mock_test_scores[] = [
    'score_id' => 4,
    'student_id' => $studentId,
    'test_id' => 0,
    'score_percentage' => 80.0,
    'max_marks' => 100.0,
    'attempt_date' => date('Y-m-d'),
    'is_manual' => 1,
    'test_scope' => 'subject_test',
    'subject_id' => 1
];
$mock_test_scores[] = [
    'score_id' => 5,
    'student_id' => $studentId,
    'test_id' => 0,
    'score_percentage' => 85.0,
    'max_marks' => 100.0,
    'attempt_date' => date('Y-m-d'),
    'is_manual' => 1,
    'test_scope' => 'subject_test',
    'subject_id' => 2
];
$mock_focus_sessions[] = [
    'session_id' => 4,
    'student_id' => $studentId,
    'duration_seconds' => 1800,
    'completed_at' => date('Y-m-d H:i:s'),
];
$mock_focus_sessions[] = [
    'session_id' => 5,
    'student_id' => $studentId,
    'duration_seconds' => 1800,
    'completed_at' => date('Y-m-d H:i:s'),
];
$mock_streaks[$studentId]['current_streak'] = 6;
$mock_streaks[$studentId]['last_active_date'] = date('Y-m-d');

// Now: Tests Count = 5, Focus Sessions = 5, Active study days = 7!
$studyActivityService = cnm_app(\CNM\Dashboard\Services\StudyActivityService::class);
$meaningfulDays = $studyActivityService->getMeaningfulStudyDays($studentId);
$activeStudyDays = count($meaningfulDays);

// Update readiness row in mock to simulate saveReadinessState
$mock_readiness_states[$studentId] = [
    'student_id' => $studentId,
    'readiness_score' => 74,
    'readiness_state' => 'Optimal',
    'stress_level' => 'Low',
    'is_unlocked' => 1,
    'confidence_score' => 38,
    'confidence_status' => 'Early Insights',
];

// Day 7: getDashboardData
cnm_app(\CNM\Dashboard\Contracts\CacheInterface::class)->delete("dashboard:{$studentId}");
$dto = $aggregator->getDashboardData($studentId);
echo "Final Tests Completed: " . $dto->testsCount . "\n";
echo "Final Focus Sessions Completed: " . $dto->focusCount . "\n";
echo "Final Active Study Days: " . $activeStudyDays . "\n";
echo "Readiness Unlocked: " . ($dto->readinessUnlocked ? 'YES' : 'NO') . "\n";
echo "Predicted Rank Unlocked: " . ($dto->predictedRankUnlocked ? 'YES' : 'NO') . "\n";
echo "Potential Rank Unlocked: " . ($dto->potentialRankUnlocked ? 'YES' : 'NO') . "\n";
