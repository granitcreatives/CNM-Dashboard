<?php
declare(strict_types=1);

/**
 * REWIRE Programme Routes
 * Isolated route registry for @cell-rewire (Slices 6-7).
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\App\Controllers\Rewire\RewireWorkspaceController;
use CNM\Dashboard\App\Controllers\Rewire\RewireContractsController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;

if (isset($router)) {
    // =========================================================================
    // SLICE 6: Mindset Home, Private Reflection Workspace & Dedicated Logs
    // =========================================================================

    // Web Views
    $router->web('/dashboard/rewire', RewireWorkspaceController::class . '@showWorkspaceWeb', [
        LoginMiddleware::class,
    ]);

    $router->web('/dashboard/rewire/logs', RewireWorkspaceController::class . '@showLogsWeb', [
        LoginMiddleware::class,
    ]);

    // REST API Endpoints under /wp-json/cnm-dashboard/v1/rewire/*
    $router->get('/rewire/workspace', RewireWorkspaceController::class . '@getWorkspace');
    $router->post('/rewire/workspace/save', RewireWorkspaceController::class . '@saveWorkspace');
    $router->post('/rewire/script-reflection', RewireWorkspaceController::class . '@saveScriptReflection');
    $router->post('/rewire/self-definition', RewireWorkspaceController::class . '@saveSelfDefinition');
    $router->post('/rewire/mvd-settings', RewireWorkspaceController::class . '@saveMvdSettings');
    $router->get('/rewire/logs', RewireWorkspaceController::class . '@getLogs');
    $router->post('/rewire/critic-log', RewireWorkspaceController::class . '@saveCriticLog');
    $router->post('/rewire/learning-ledger', RewireWorkspaceController::class . '@saveLearningLedger');
    $router->post('/rewire/learning-ledger/status', RewireWorkspaceController::class . '@updateLearningLedgerStatus');
    $router->post('/rewire/win-log', RewireWorkspaceController::class . '@saveWinLog');

    // =========================================================================
    // SLICE 7: Circle of Control, Reset Routine, Study-pattern Bugs, Mentor Share
    // =========================================================================
    $router->web('/dashboard/rewire/contracts', RewireContractsController::class . '@showContractsWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rewire/reset', RewireContractsController::class . '@showResetWeb', [
        LoginMiddleware::class,
    ]);

    $router->get('/rewire/contracts', RewireContractsController::class . '@getContracts');
    $router->post('/rewire/circle-of-control', RewireContractsController::class . '@saveCircleOfControl');
    $router->post('/rewire/study-bugs', RewireContractsController::class . '@addStudyBug');
    $router->post('/rewire/study-bugs/status', RewireContractsController::class . '@updateStudyBugStatus');
    $router->post('/rewire/reset-session', RewireContractsController::class . '@saveResetSession');
    $router->post('/rewire/mentor-share', RewireContractsController::class . '@shareWithMentor');
    $router->post('/rewire/mentor-share/revoke', RewireContractsController::class . '@revokeMentorShare');
    $router->get('/rewire/mentor-shares', RewireContractsController::class . '@getMentorShares');
}
