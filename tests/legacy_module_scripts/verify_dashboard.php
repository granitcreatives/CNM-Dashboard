<?php
/**
 * Integration Verification Test Script for Dashboard Module.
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
$mock_parent_student_mappings = [];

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

function set_transient($key, $value, $ttl = null) {
    global $transients;
    $transients[$key] = $value;
    return true;
}

function delete_transient($key) {
    global $transients;
    unset($transients[$key]);
    return true;
}

function cnm_app($class) {
    global $container;
    return $container->make($class);
}

function cnm_config($key, $default = '') {
    return $default;
}

class MockWpdb {
    public string $prefix = 'wp_';
    public int $insert_id = 1;
    
    public function prepare($query, ...$args) {
        // Simple mock replacement
        foreach ($args as $arg) {
            $pos = strpos($query, '%d');
            if ($pos !== false) {
                $query = substr_replace($query, $arg, $pos, 2);
                continue;
            }
            $pos = strpos($query, '%s');
            if ($pos !== false) {
                $query = substr_replace($query, "'$arg'", $pos, 2);
                continue;
            }
        }
        return $query;
    }

    public function get_row($query, $output = 'OBJECT') {
        global $mock_readiness_states, $mock_rank_states, $mock_parent_student_mappings;
        
        // Simple query mapping
        if (strpos($query, 'cnm_readiness_states') !== false) {
            preg_match('/student_id = (\d+)/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            return isset($mock_readiness_states[$sid]) ? (object)$mock_readiness_states[$sid] : null;
        }

        if (strpos($query, 'cnm_rank_states') !== false) {
            preg_match('/student_id = (\d+)/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            return isset($mock_rank_states[$sid]) ? (object)$mock_rank_states[$sid] : null;
        }

        if (strpos($query, 'cnm_parent_student_mappings') !== false) {
            preg_match('/parent_id = (\d+) AND student_id = (\d+)/', $query, $matches);
            $pid = isset($matches[1]) ? (int)$matches[1] : 0;
            $sid = isset($matches[2]) ? (int)$matches[2] : 0;
            foreach ($mock_parent_student_mappings as $mapping) {
                if ($mapping['parent_id'] === $pid && $mapping['student_id'] === $sid) {
                    return (object)$mapping;
                }
            }
            return null;
        }

        return null;
    }

    public function get_var($query) {
        global $mock_daily_missions;
        
        if (strpos($query, 'cnm_daily_missions') !== false) {
            return count($mock_daily_missions);
        }
        if (strpos($query, 'cnm_test_scores') !== false) {
            return 10;
        }
        if (strpos($query, 'cnm_focus_sessions') !== false) {
            return 20;
        }
        return 0;
    }

    public function get_col($query) {
        return [];
    }

    public function get_results($query, $output = 'OBJECT') {
        global $mock_daily_missions, $mock_weakness_nodes;

        if (strpos($query, 'cnm_daily_missions') !== false) {
            preg_match('/student_id = (\d+)/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $results = [];
            foreach ($mock_daily_missions as $m) {
                if ($m['student_id'] === $sid) {
                    $results[] = $output === 'ARRAY_A' ? $m : (object)$m;
                }
            }
            return $results;
        }

        if (strpos($query, 'cnm_weakness_nodes') !== false) {
            preg_match('/student_id = (\d+)/', $query, $matches);
            $sid = isset($matches[1]) ? (int)$matches[1] : 0;
            $results = [];
            foreach ($mock_weakness_nodes as $w) {
                if ($w['student_id'] === $sid) {
                    $results[] = $output === 'ARRAY_A' ? $w : (object)$w;
                }
            }
            return $results;
        }

        if (strpos($query, 'cnm_test_scores') !== false) {
            return [];
        }

        if (strpos($query, 'cnm_focus_sessions') !== false) {
            return [];
        }

        if (strpos($query, 'cnm_rise_logs') !== false) {
            return [];
        }

        return [];
    }

    public function query($query) {
        return true;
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
    return new \CNM\Dashboard\App\Cache\TransientCache();
});

// Wire dispatcher
class MockEventDispatcher implements \CNM\Dashboard\Contracts\EventDispatcherInterface {
    protected array $listeners = [];
    public function addListener(string $eventName, callable $listener): void {
        $this->listeners[$eventName][] = $listener;
    }
    public function dispatch(\CNM\Dashboard\Contracts\EventInterface $event): void {
        $eventName = (new \ReflectionClass($event))->getShortName();
        if (isset($this->listeners[$eventName])) {
            foreach ($this->listeners[$eventName] as $listener) {
                $listener($event);
            }
        }
    }
}
$container->singleton(\CNM\Dashboard\Contracts\EventDispatcherInterface::class, function() {
    return new MockEventDispatcher();
});

// Load DashboardModule
$dashboardModule = new \CNM\Dashboard\Modules\Dashboard\DashboardModule($container);
$dashboardModule->register();
$dashboardModule->boot();

// Grab services
$aggregator = $container->make(\CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService::class);
$dispatcher = $container->make(\CNM\Dashboard\Contracts\EventDispatcherInterface::class);
$cache = $container->make(\CNM\Dashboard\Contracts\CacheInterface::class);

echo "==================================================\n";
echo "    INTEGRATION VERIFICATION: DASHBOARD MODULE    \n";
echo "==================================================\n\n";

// --- Seed Test Data ---
$mock_readiness_states[10] = [
    'student_id' => 10,
    'readiness_score' => 88,
    'readiness_state' => 'Optimal',
    'stress_level' => 'Low',
    'is_unlocked' => 1,
    'confidence_score' => 85,
    'confidence_status' => 'High Confidence',
];

$mock_rank_states[10] = [
    'student_id' => 10,
    'predicted_rank' => 'Developing Band (Top 35%)',
    'potential_rank' => 'Competitive Band (Top 10%)',
    'prediction_confidence' => 'High',
    'trajectory' => 'Upward',
    'biggest_unlock_factor' => 'Sleep Quality Improvement',
    'predicted_rank_unlocked' => 1,
    'potential_rank_unlocked' => 1,
];

$mock_daily_missions = [
    [
        'student_id' => 10,
        'mission_slot' => 1,
        'mission_title' => 'Sleep 8 Hours',
        'description' => 'Target high readiness.',
        'mission_status' => 'Completed',
        'is_completed' => 1,
    ],
    [
        'student_id' => 10,
        'mission_slot' => 2,
        'mission_title' => 'Focus Session 30m',
        'description' => 'Target deep consistency.',
        'mission_status' => 'Started',
        'is_completed' => 0,
    ],
];

$mock_weakness_nodes = [
    [
        'student_id' => 10,
        'sub_topic_name' => 'Quadratic Equations',
        'topic_name' => 'Algebra',
        'subject_name' => 'Math',
        'severity' => 'Critical',
        'confidence_score' => 45,
    ]
];

// --- Test Case 1: DTO Field Extraction and Band Upgrade Math ---
echo "Test Case 1: Fetching Dashboard Data (Upgrade Translation)...\n";
$dto = $aggregator->getDashboardData(10);

assert($dto->readinessScore === 88);
assert($dto->readinessTier === 'Optimal');
assert($dto->stressLevel === 'Low');
assert($dto->currentBand === 'Developing Band (Top 35%)');
assert($dto->potentialBand === 'Competitive Band (Top 10%)');
assert($dto->potentialUpgrade === '2 Bands Higher'); // index difference: 4 (Competitive) - 2 (Developing) = 2
assert(count($dto->dailyMissions) === 2);
assert(count($dto->activeWeaknesses) === 1);
echo "✔ Test Case 1 Passed: Upgrade correctly calculated to '2 Bands Higher'. DTO attributes verified.\n\n";

// --- Test Case 2: Transient Caching ---
echo "Test Case 2: DTO Caching (Transient Cache Hits)...\n";
// DTO should be in cache now
$cachedDTO = $cache->get("dashboard:10");
assert($cachedDTO instanceof \CNM\Dashboard\Modules\Dashboard\DTOs\DashboardDTO);
assert($cachedDTO->readinessScore === 88);
echo "✔ Test Case 2 Passed: DTO caching confirmed.\n\n";

// --- Test Case 3: Event-driven Invalidation ---
echo "Test Case 3: Cache Invalidation Listeners...\n";
// Create dummy event class matching listeners
class MissionCompleted implements \CNM\Dashboard\Contracts\EventInterface {
    protected int $studentId;
    public function __construct(int $studentId) { $this->studentId = $studentId; }
    public function getStudentId(): int { return $this->studentId; }
    public function getName(): string { return 'MissionCompleted'; }
    public function getPayload(): array { return []; }
    public function getTimestamp(): int { return time(); }
}

$dispatcher->dispatch(new MissionCompleted(10));

// Transient should now be gone
$afterEvent = $cache->get("dashboard:10");
assert($afterEvent === null);
echo "✔ Test Case 3 Passed: Cache successfully deleted after MissionCompleted event.\n\n";

echo "==================================================\n";
echo "    ALL DASHBOARD TESTS PASSED SUCCESSFULLY!       \n";
echo "==================================================\n";
