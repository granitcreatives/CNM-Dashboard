<?php
declare(strict_types=1);

/**
 * Rank Arena & Weekly Cohort Leaderboards Routes
 */

use CNM\Dashboard\App\Controllers\ArenaController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\StudentRoleMiddleware;

if (!isset($router)) {
    return;
}

// Web Route: Gamified Rank Arena Hub
$router->web('/dashboard/arena', ArenaController::class . '@showArenaWeb', [
    LoginMiddleware::class,
    StudentRoleMiddleware::class,
]);

// REST Routes
$router->get('/arena/summary', ArenaController::class . '@getSummaryRest');
$router->get('/arena/leaderboard', ArenaController::class . '@getLeaderboardRest');
$router->post('/arena/callsign', ArenaController::class . '@updateCallsignRest');
$router->post('/arena/quests/claim', ArenaController::class . '@claimQuestRest');
$router->post('/arena/calibrate', ArenaController::class . '@calibrateCareerXpRest');
