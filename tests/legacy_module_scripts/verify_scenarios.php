<?php
/**
 * Verification script covering User Scenario A, B, C, and D.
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
    public function update($table, $data, $where) { return true; }
    public function insert($table, $data) { return true; }

    public function get_row($query, $output = 'OBJECT') {
        global $mock_readiness_states, $mock_rank_states;
        if (strpos($query, 'cnm_readiness_states') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            return isset($mock_readiness_states[$sid]) ? (object)$mock_readiness_states[$sid] : null;
        }
        if (strpos($query, 'cnm_rank_states') !== false) {
            preg_match('/student_id = \'?(\d+)\'?/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            return isset($mock_rank_states[$sid]) ? (object)$mock_rank_states[$sid] : null;
        }
        return null;
    }

    public function get_var($query) {
        global $mock_daily_missions, $mock_test_scores, $mock_focus_sessions, $mock_rise_logs;
        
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
            return count($mock_test_scores);
        }
        if (strpos($query, 'cnm_focus_sessions') !== false) {
            return count($mock_focus_sessions);
        }
        if (strpos($query, 'cnm_rise_logs') !== false) {
            return count($mock_rise_logs);
        }
        return 0;
    }

    public function get_results($query, $output = 'OBJECT') {
        global $mock_daily_missions, $mock_test_scores, $mock_focus_sessions, $mock_rise_logs, $mock_weakness_nodes;

        $res = [];
        $days = null;
        if (preg_match('/INTERVAL\s+\'?(\d+)\'?\s+DAY/i', $query, $m)) {
            $days = (int) $m[1];
        }

        if (strpos($query, 'cnm_weakness_nodes') !== false) {
            foreach ($mock_weakness_nodes as $w) {
                $res[] = (object) $w;
            }
            return $res;
        }

        if (strpos($query, 'cnm_test_scores') !== false) {
            foreach ($mock_test_scores as $t) {
                $submittedAt = $t['submitted_at'];
                if ($days === null || strtotime($submittedAt) >= strtotime("-{$days} days")) {
                    $res[] = (object) $t;
                }
            }
            return $res;
        }

        if (strpos($query, 'cnm_focus_sessions') !== false) {
            foreach ($mock_focus_sessions as $f) {
                $completedAt = $f['completed_at'];
                if ($days === null || strtotime($completedAt) >= strtotime("-{$days} days")) {
                    $res[] = (object) $f;
                }
            }
            return $res;
        }

        if (strpos($query, 'cnm_daily_missions') !== false) {
            foreach ($mock_daily_missions as $m) {
                $assignedDate = $m['assigned_date'];
                if ($days === null || strtotime($assignedDate) >= strtotime("-{$days} days")) {
                    $res[] = (object) $m;
                }
            }
            return $res;
        }

        if (strpos($query, 'cnm_rise_logs') !== false) {
            foreach ($mock_rise_logs as $r) {
                $loggedDate = $r['logged_date'];
                if ($days === null || strtotime($loggedDate) >= strtotime("-{$days} days")) {
                    $res[] = (object) $r;
                }
            }
            return $res;
        }

        return [];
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

$readinessCalculator = $container->make(\CNM\Dashboard\Modules\ReadinessEngine\Services\ReadinessCalculator::class);
$predictedRankCalculator = $container->make(\CNM\Dashboard\Modules\PredictedRankEngine\Services\PredictedRankCalculator::class);
$potentialRankCalculator = $container->make(\CNM\Dashboard\Modules\PotentialRankEngine\Services\PotentialRankCalculator::class);

echo "==================================================\n";
echo "    VERIFYING USER SCENARIOS A, B, C, AND D       \n";
echo "==================================================\n\n";

// --- Scenario A: Brand New Student ---
echo "Running Scenario A (Brand New Student)...\n";
// No data
$mock_daily_missions = [];
$mock_focus_sessions = [];
$mock_test_scores = [];
$mock_rise_logs = [];

$resReadiness = $readinessCalculator->calculate(12);
$resPredicted = $predictedRankCalculator->calculate(12);
$resPotential = $potentialRankCalculator->calculate(12);

assert($resReadiness['confidence_score'] === 0);
assert($resReadiness['confidence_status'] === 'Collecting Data');
assert($resReadiness['is_unlocked'] === 0);
assert($resReadiness['readiness_score'] === 0);
assert($resPredicted['predicted_rank_unlocked'] === 0);
assert($resPotential['potential_rank_unlocked'] === 0);
echo "✔ Scenario A Passed: New student metrics are fully locked and show 0/Collecting Data!\n\n";


// --- Scenario B: Student with 5 Tests, 5 Focus Sessions, 7 Active Study Days ---
echo "Running Scenario B (Readiness Unlock Gates)...\n";
// Setup tests
$mock_test_scores = [];
for ($i = 1; $i <= 5; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
// Setup focus sessions
$mock_focus_sessions = [];
for ($i = 1; $i <= 5; $i++) {
    $mock_focus_sessions[] = [
        'student_id' => 12,
        'duration_seconds' => 1800,
        'focus_ratio' => 80,
        'completed_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
// Study days is 7
for ($i = 6; $i <= 7; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}

// Seed the readiness state for student 12
$mock_readiness_states[12] = [
    'student_id' => 12,
    'readiness_score' => 75,
    'readiness_state' => 'Optimal',
    'is_unlocked' => 1
];

$resReadiness = $readinessCalculator->calculate(12);
$resPredicted = $predictedRankCalculator->calculate(12);
$resPotential = $potentialRankCalculator->calculate(12);

assert($resReadiness['is_unlocked'] === 1);
assert($resPredicted['predicted_rank_unlocked'] === 0);
assert($resPotential['potential_rank_unlocked'] === 0);
echo "✔ Scenario B Passed: Readiness Unlocked, but Predicted/Potential Rank Locked!\n\n";


// --- Scenario C: Student with 7 Tests, 10 Focus Sessions, 14 Active Study Days ---
echo "Running Scenario C (Predicted Rank Unlock Gates)...\n";
$mock_test_scores = [];
for ($i = 1; $i <= 7; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
$mock_focus_sessions = [];
for ($i = 1; $i <= 10; $i++) {
    $mock_focus_sessions[] = [
        'student_id' => 12,
        'duration_seconds' => 1800,
        'focus_ratio' => 80,
        'completed_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
for ($i = 8; $i <= 14; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}

$resReadiness = $readinessCalculator->calculate(12);
$resPredicted = $predictedRankCalculator->calculate(12);
$resPotential = $potentialRankCalculator->calculate(12);

assert($resReadiness['is_unlocked'] === 1);
assert($resPredicted['predicted_rank_unlocked'] === 1);
assert($resPotential['potential_rank_unlocked'] === 0);
echo "✔ Scenario C Passed: Predicted Rank Unlocked, but Potential Rank Locked!\n\n";


// --- Scenario D: Student with 10 Tests, 20 Focus Sessions, 21 Active Study Days ---
echo "Running Scenario D (Potential Rank Unlock Gates)...\n";
$mock_test_scores = [];
for ($i = 1; $i <= 10; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
$mock_focus_sessions = [];
for ($i = 1; $i <= 20; $i++) {
    $mock_focus_sessions[] = [
        'student_id' => 12,
        'duration_seconds' => 1800,
        'focus_ratio' => 80,
        'completed_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}
for ($i = 11; $i <= 21; $i++) {
    $mock_test_scores[] = [
        'student_id' => 12,
        'score_percentage' => 75,
        'submitted_at' => date('Y-m-d H:i:s', strtotime("-{$i} days"))
    ];
}

$resReadiness = $readinessCalculator->calculate(12);
$resPredicted = $predictedRankCalculator->calculate(12);
$resPotential = $potentialRankCalculator->calculate(12);

assert($resReadiness['is_unlocked'] === 1);
assert($resPredicted['predicted_rank_unlocked'] === 1);
assert($resPotential['potential_rank_unlocked'] === 1);
echo "✔ Scenario D Passed: Potential Rank Unlocked!\n\n";

echo "==================================================\n";
echo "   ALL SCENARIOS VERIFIED SUCCESSFULLY!           \n";
echo "==================================================\n";
