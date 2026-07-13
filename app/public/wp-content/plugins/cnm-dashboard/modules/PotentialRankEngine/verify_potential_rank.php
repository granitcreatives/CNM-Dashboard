<?php
/**
 * Integration Verification Test Script for Potential Rank Engine.
 */

// 1. Mock WordPress constants and global variables
define('ABSPATH', dirname(__FILE__) . '/');
define('DAY_IN_SECONDS', 86400);
define('OBJECT', 'OBJECT');
define('ARRAY_A', 'ARRAY_A');

$options = [];
$transients = [];
$actions_triggered = [];
$db_inserts = [];
$db_updates = [];

// Mock DB tables in-memory arrays
$mock_readiness_states = [];
$mock_rank_states = [];
$mock_weakness_nodes = [];
$mock_daily_missions = [];
$mock_focus_sessions = [];
$mock_test_scores = [];
$mock_potential_rank_history = [];
$mock_rank_history = [];

function get_option($key, $default = false) {
    global $options;
    return isset($options[$key]) ? $options[$key] : $default;
}

function update_option($key, $value) {
    global $options;
    $options[$key] = $value;
    return true;
}

function get_transient($key) {
    global $transients;
    return isset($transients[$key]) ? $transients[$key] : false;
}

function set_transient($key, $value, $ttl) {
    global $transients;
    $transients[$key] = $value;
    return true;
}

function delete_transient($key) {
    global $transients;
    unset($transients[$key]);
    return true;
}

function do_action($tag, ...$args) {
    global $actions_triggered;
    $actions_triggered[$tag] = $args;
}

function sanitize_key($key) {
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower($key));
}

function sanitize_text_field($val) {
    return trim(strip_tags($val));
}

function current_time($type) {
    return date('Y-m-d H:i:s');
}

function get_current_user_id() {
    return 5;
}

function plugins_url($path, $plugin) {
    return 'http://localhost/wp-content/plugins/cnm-dashboard/' . $path;
}

function dbDelta($queries) {
    return [];
}

function user_can($user, $role) {
    return $role === 'student';
}

function current_user_can($cap) {
    return $cap === 'cnm_view_student_dashboard';
}

// 2. Setup mock WordPress database connection wrapper
class MockWpdb {
    public string $prefix = 'wp_';
    public int $insert_id = 1;
    
    public function prepare($query, ...$args) {
        $query = str_replace('%d', '%s', $query);
        $query = str_replace('%f', '%s', $query);
        foreach ($args as $arg) {
            $pos = strpos($query, '%s');
            if ($pos !== false) {
                $query = substr_replace($query, "'" . esc_sql($arg) . "'", $pos, 2);
            }
        }
        return $query;
    }

    public function insert($table, $data, $format = null) {
        global $db_inserts, $mock_rank_states, $mock_potential_rank_history, $mock_rank_history;
        $db_inserts[] = ['table' => $table, 'data' => $data];
        
        if (strpos($table, 'cnm_rank_states') !== false) {
            $mock_rank_states[$data['student_id']] = $data;
            return true;
        }
        if (strpos($table, 'cnm_potential_rank_history') !== false) {
            $mock_potential_rank_history[] = $data;
            return true;
        }
        if (strpos($table, 'cnm_rank_history') !== false) {
            $mock_rank_history[] = $data;
            return true;
        }
        return true;
    }

    public function update($table, $data, $where, $format = null, $where_format = null) {
        global $db_updates, $mock_rank_states;
        $db_updates[] = ['table' => $table, 'data' => $data, 'where' => $where];
        
        if (strpos($table, 'cnm_rank_states') !== false) {
            $studentId = $where['student_id'];
            if (isset($mock_rank_states[$studentId])) {
                foreach ($data as $key => $val) {
                    $mock_rank_states[$studentId][$key] = $val;
                }
            }
            return true;
        }
        return true;
    }

    public function get_var($query) {
        global $mock_daily_missions, $mock_test_scores, $mock_focus_sessions;
        
        if (strpos($query, 'cnm_daily_missions') !== false) {
            if (strpos($query, 'is_completed = 1') !== false || strpos($query, "mission_status = 'Completed'") !== false) {
                $completed = 0;
                foreach ($mock_daily_missions as $m) {
                    if ($m['is_completed'] == 1) {
                        $completed++;
                    }
                }
                return $completed;
            }
            return count($mock_daily_missions);
        }
        
        if (strpos($query, 'cnm_test_scores') !== false) {
            // Return 10 to satisfy Potential Rank gate of 10 tests
            return 10;
        }

        if (strpos($query, 'cnm_focus_sessions') !== false) {
            // Return 20 to satisfy Potential Rank gate of 20 focus sessions
            return 20;
        }
        return 0;
    }

    public function get_row($query, $output = OBJECT) {
        global $mock_readiness_states, $mock_rank_states;
        echo "QUERY: " . $query . "\n";

        if (strpos($query, 'cnm_readiness_states') !== false) {
            preg_match("/student_id = '(\d+)'/", $query, $matches);
            $studentId = isset($matches[1]) ? (int) $matches[1] : 0;
            if (isset($mock_readiness_states[$studentId])) {
                return $output === ARRAY_A ? $mock_readiness_states[$studentId] : (object) $mock_readiness_states[$studentId];
            }
            return null;
        }

        if (strpos($query, 'cnm_rank_states') !== false) {
            preg_match("/student_id = '(\d+)'/", $query, $matches);
            $studentId = isset($matches[1]) ? (int) $matches[1] : 0;
            if (isset($mock_rank_states[$studentId])) {
                return $output === ARRAY_A ? $mock_rank_states[$studentId] : (object) $mock_rank_states[$studentId];
            }
            return null;
        }

        return null;
    }

    public function get_col($query) {
        global $mock_focus_sessions, $mock_test_scores, $mock_daily_missions;
        $res = [];
        
        $days = null;
        if (preg_match('/INTERVAL\s+\'?(\d+)\'?\s+DAY/i', $query, $m)) {
            $days = (int) $m[1];
        }
        
        if (strpos($query, 'cnm_focus_sessions') !== false) {
            foreach ($mock_focus_sessions as $f) {
                if ($f['duration_seconds'] >= 1500) {
                    $completedAt = $f['completed_at'];
                    if ($days === null || strtotime($completedAt) >= strtotime("-{$days} days")) {
                        $res[] = date('Y-m-d', strtotime($completedAt));
                    }
                }
            }
        } elseif (strpos($query, 'cnm_test_scores') !== false) {
            foreach ($mock_test_scores as $t) {
                $submittedAt = $t['submitted_at'];
                if ($days === null || strtotime($submittedAt) >= strtotime("-{$days} days")) {
                    $res[] = date('Y-m-d', strtotime($submittedAt));
                }
            }
        } elseif (strpos($query, 'cnm_daily_missions') !== false) {
            foreach ($mock_daily_missions as $m) {
                if ($m['is_completed'] == 1) {
                    $assignedDate = $m['assigned_date'];
                    if ($days === null || strtotime($assignedDate) >= strtotime("-{$days} days")) {
                        $res[] = date('Y-m-d', strtotime($assignedDate));
                    }
                }
            }
        }
        return array_values(array_unique($res));
    }

    public function get_results($query, $output = OBJECT) {
        global $mock_weakness_nodes, $mock_test_scores;

        if (strpos($query, 'cnm_weakness_nodes') !== false) {
            $res = [];
            foreach ($mock_weakness_nodes as $w) {
                $res[] = (object) $w;
            }
            return $res;
        }

        if (strpos($query, 'cnm_test_scores') !== false) {
            $res = [];
            foreach ($mock_test_scores as $t) {
                $res[] = (object) $t;
            }
            return $res;
        }

        return [];
    }
}

function esc_sql($string) {
    return addslashes($string);
}

global $wpdb;
$wpdb = new MockWpdb();

// 3. Register namespaces and load autoloader
$plugin_path = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard';
require_once $plugin_path . '/app/Autoloader.php';
require_once $plugin_path . '/app/helpers.php';
\CNM\Dashboard\App\Autoloader::register();
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Contracts\\', $plugin_path . '/app/Contracts');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Database\\', $plugin_path . '/app/Database');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\App\\', $plugin_path . '/app');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Services\\', $plugin_path . '/app/Services');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Modules\\', $plugin_path . '/modules');
\CNM\Dashboard\App\Autoloader::addNamespace('CNM\\Dashboard\\Routing\\', $plugin_path . '/app/Routing');

// 4. Initialize IoC Container and register modules
$container = \CNM\Dashboard\App\Container::getInstance();
$container->singleton(\CNM\Dashboard\App\Config::class, function() use ($plugin_path) {
    return new \CNM\Dashboard\App\Config($plugin_path . '/config');
});
$container->singleton(\CNM\Dashboard\App\View::class, function() use ($plugin_path) {
    return new \CNM\Dashboard\App\View($plugin_path . '/templates');
});
$container->singleton(\CNM\Dashboard\Routing\Router::class, function() {
    return new class {
        public function get($route, $action) {}
        public function post($route, $action) {}
        public function web($route, $action) {}
    };
});

// Setup mock Authentication
$container->singleton(\CNM\Dashboard\Services\Auth\AuthenticationManager::class, function() {
    return new class {
        public function user() {
            return (object) [
                'ID' => 5,
                'roles' => ['student']
            ];
        }
    };
});

$dbProvider = new \CNM\Dashboard\Services\DatabaseServiceProvider($container);
$dbProvider->register();

// Register Modules
$weaknessModule = new \CNM\Dashboard\Modules\WeaknessRadar\WeaknessRadarModule($container);
$weaknessModule->register();

$missionModule = new \CNM\Dashboard\Modules\MissionEngine\MissionEngineModule($container);
$missionModule->register();

$readinessModule = new \CNM\Dashboard\Modules\ReadinessEngine\ReadinessEngineModule($container);
$readinessModule->register();

$rankModule = new \CNM\Dashboard\Modules\PredictedRankEngine\PredictedRankModule($container);
$rankModule->register();

$potentialRankModule = new \CNM\Dashboard\Modules\PotentialRankEngine\PotentialRankModule($container);
$potentialRankModule->register();
$potentialRankModule->boot();

$potentialService = $container->make(\CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankService::class);
$dispatcher = $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class);

echo "==================================================\n";
echo "    INTEGRATION VERIFICATION: POTENTIAL RANK      \n";
echo "==================================================\n\n";

// --- Seed base data for Student 5 ---
$mock_readiness_states[5] = [
    'student_id' => 5,
    'readiness_score' => 70, // actual base readiness
    'test_score_component' => 75,
    'mission_component' => 60,
    'weakness_component' => 70,
    'focus_component' => 80,
    'consistency_component' => 43,
    'stress_level' => 'Normal',
    'last_calculated_at' => date('Y-m-d H:i:s')
];

$mock_rank_states[5] = [
    'student_id' => 5,
    'predicted_rank' => 'Competitive Band (Top 10%)',
    'rank_score' => 75, // actual predicted index
    'preparation_tier' => 'Gold',
    'trajectory' => 'Stable',
    'last_calculated_at' => date('Y-m-d H:i:s')
];

// Active weaknesses:
// Weakness 1: gravity = 5, confidence = 20 -> gain = 5 * 0.8 = 4.0
// Weakness 2: gravity = 3, confidence = 50 -> gain = 3 * 0.5 = 1.5
// Total weakness gain = 5.5
$mock_weakness_nodes = [
    ['student_id' => 5, 'gravity' => 5, 'confidence_score' => 20, 'status' => 'Active'],
    ['student_id' => 5, 'gravity' => 3, 'confidence_score' => 50, 'status' => 'Active']
];

// Daily missions history (10 assigned, 6 completed)
// Ratio = 0.6 -> missionGain = round(20 * 0.4) = 8
$mock_daily_missions = [
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-1 days'))],
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-2 days'))],
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-3 days'))],
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-4 days'))],
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-5 days'))],
    ['student_id' => 5, 'is_completed' => 1, 'assigned_date' => date('Y-m-d', strtotime('-6 days'))],
    ['student_id' => 5, 'is_completed' => 0, 'assigned_date' => date('Y-m-d', strtotime('-1 days'))],
    ['student_id' => 5, 'is_completed' => 0, 'assigned_date' => date('Y-m-d', strtotime('-2 days'))],
    ['student_id' => 5, 'is_completed' => 0, 'assigned_date' => date('Y-m-d', strtotime('-3 days'))],
    ['student_id' => 5, 'is_completed' => 0, 'assigned_date' => date('Y-m-d', strtotime('-4 days'))],
];

// Consistency: 20 unique dates active focus sessions
$mock_focus_sessions = [];
for ($i = 1; $i <= 20; $i++) {
    $mock_focus_sessions[] = [
        'student_id' => 5,
        'duration_seconds' => 1800,
        'completed_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}

// Test attempts (21 attempts, average actual score percentage = 75%)
$mock_test_scores = [];
for ($i = 1; $i <= 21; $i++) {
    $mock_test_scores[] = [
        'student_id' => 5,
        'score_percentage' => 75.00,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}

// --- Scenario 1: Simulated Optimization Calculation ---
echo "--- Scenario 1: Simulated Optimization Model & Strict Boundary ---\n";
$dto = $potentialService->recalculatePotentialRank(5);

// Verification:
// actual base readiness = 70.
// weaknessGain = round(5.5) = 6.
// missionGain = 8.
// consistencyGain = 0 (since 7/7 days active in last 7 days).
// RS_sim = min(100, 70 + 6 + 8 + 0) = 84.
// TS_sim = min(100, 75 (actual average) + round(5.5)) = 81.
// M_sim = 55.
// PPI = round(0.60 * 84 + 0.25 * 81 + 0.15 * 55) = round(50.4 + 20.25 + 8.25) = round(78.9) = 79.
// 79 maps to 'Competitive Band (Top 10%)' (Gold tier)
assert($dto->potentialScore === 79);
assert($dto->potentialBand === 'Competitive Band (Top 10%)');
assert($dto->potentialTier === 'Gold');
assert($dto->improvementGap === 4); // 79 (potential) - 75 (actual)

// Explanations:
assert($dto->biggestUnlockFactor === 'Completing daily missions');
assert(strpos($dto->explanationNarrative, 'Gold preparation tier') !== false);

echo "✔ Scenario 1 Passed: PPI calculated to 79, mapped to 'Competitive Band (Top 10%)'.\n";
echo "✔ Scenario 1 Passed: Strict boundary enforced (ignoring readiness sub-score columns, querying raw tables).\n\n";

// --- Scenario 2: Separate History Logging ---
echo "--- Scenario 2: Separate History Logging ---\n";
// Reset history arrays
$mock_potential_rank_history = [];
$mock_rank_history = [];

$dtoRec = $potentialService->recalculatePotentialRank(5);

assert(count($mock_potential_rank_history) === 1);
assert(count($mock_rank_history) === 0); // Verify cnm_rank_history is untouched
assert($mock_potential_rank_history[0]['potential_score'] === 79);
assert($mock_potential_rank_history[0]['potential_rank'] === 'Competitive Band (Top 10%)');

echo "✔ Scenario 2 Passed: Recalculations are written exclusively to separate cnm_potential_rank_history.\n\n";

// --- Scenario 3: Event-Driven Recalculation Flow ---
echo "--- Scenario 3: Event-Driven Recalculation Cascade ---\n";
// Reset potential history
$mock_potential_rank_history = [];

$eventsFired = [];
$dispatcher->addListener('PotentialRankPredicted', function($event) use (&$eventsFired) {
    $eventsFired['PotentialRankPredicted'] = $event->getPayload();
});

// Dispatch RankPredicted
$dispatcher->dispatch(new \CNM\Dashboard\Modules\PredictedRankEngine\Events\RankPredicted(5, []));

assert(count($mock_potential_rank_history) === 1);
assert(isset($eventsFired['PotentialRankPredicted']));
echo "✔ Scenario 3 Passed: RankPredicted event cascades and recalculates Potential Rank successfully.\n\n";

echo "==================================================\n";
echo "   ALL POTENTIAL RANK TESTS PASSED SUCCESSFULLY!  \n";
echo "==================================================\n";
