<?php
declare(strict_types=1);

/**
 * REINFORCE Programme Routes
 * Isolated route registry for @cell-reinforce (Slices 2-5)
 */

use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\StudentRoleMiddleware;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceHomeController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceMapController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceWorkspaceController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceDrillController;
use CNM\Dashboard\App\Controllers\Reinforce\ReinforceResourceController;
use CNM\Dashboard\App\Controllers\StudentPulseController;

if (!defined('ABSPATH')) {
    exit;
}

// -----------------------------------------------------------------------------
// Slice 2: Web Routes (Practice Home & Topic Map)
// -----------------------------------------------------------------------------
$router->web('/dashboard/reinforce', ReinforceHomeController::class . '@showHomeWeb', [
    LoginMiddleware::class,
]);

$router->web('/dashboard/reinforce/map', ReinforceMapController::class . '@showMapWeb', [
    LoginMiddleware::class,
]);

// -----------------------------------------------------------------------------
// Slice 3: Web Routes (Problem-Solving & DPP Workspace)
// -----------------------------------------------------------------------------
$router->web('/dashboard/reinforce/workspace/{id}', ReinforceWorkspaceController::class . '@showWorkspaceWeb', [
    LoginMiddleware::class,
]);

// -----------------------------------------------------------------------------
// Slice 2: REST Endpoints (/wp-json/cnm-dashboard/v1/reinforce/*)
// -----------------------------------------------------------------------------
$router->get('/reinforce/home', ReinforceHomeController::class . '@getHomeData');
$router->get('/reinforce/map', ReinforceMapController::class . '@getMapData');
$router->get('/reinforce/filters', ReinforceMapController::class . '@getFiltersData');
$router->get('/reinforce/sets', ReinforceMapController::class . '@listSets');

// -----------------------------------------------------------------------------
// Slice 3: REST Endpoints (/wp-json/cnm-dashboard/v1/reinforce/workspace/*)
// -----------------------------------------------------------------------------
$router->get('/reinforce/workspace/{id}', ReinforceWorkspaceController::class . '@getWorkspaceData');
$router->post('/reinforce/workspace/{id}/hint', ReinforceWorkspaceController::class . '@revealHint');
$router->post('/reinforce/workspace/{id}/solution', ReinforceWorkspaceController::class . '@revealSolution');
$router->post('/reinforce/workspace/{id}/answer', ReinforceWorkspaceController::class . '@recordAnswer');
$router->post('/reinforce/workspace/{id}/submit', ReinforceWorkspaceController::class . '@submitPracticeSet');
$router->get('/reinforce/workspace/{id}/rough-pad', ReinforceWorkspaceController::class . '@getRoughPad');
$router->post('/reinforce/workspace/{id}/rough-pad', ReinforceWorkspaceController::class . '@saveRoughPad');
$router->delete('/reinforce/workspace/{id}/rough-pad', ReinforceWorkspaceController::class . '@clearRoughPad');


// -----------------------------------------------------------------------------
// Slice 4: Web Routes (Drills & Mistake/Reassessment Queue)
// -----------------------------------------------------------------------------
$router->web('/dashboard/reinforce/drills', ReinforceDrillController::class . '@showDrillsWeb', [
    LoginMiddleware::class,
]);

$router->web('/dashboard/reinforce/reassessments', ReinforceDrillController::class . '@showReassessmentsWeb', [
    LoginMiddleware::class,
]);

// -----------------------------------------------------------------------------
// Slice 4: REST Endpoints (/wp-json/cnm-dashboard/v1/reinforce/drills/* and /reassessments/*)
// -----------------------------------------------------------------------------
$router->get('/reinforce/drills', ReinforceDrillController::class . '@listDrills');
$router->post('/reinforce/drills/start', ReinforceDrillController::class . '@startDrill');
$router->get('/reinforce/drills/{uid}', ReinforceDrillController::class . '@getDrillState');
$router->post('/reinforce/drills/{uid}/answer', ReinforceDrillController::class . '@answerDrill');
$router->post('/reinforce/drills/{uid}/submit', ReinforceDrillController::class . '@submitDrill');
$router->get('/reinforce/drills/{uid}/review', ReinforceDrillController::class . '@reviewDrill');
$router->get('/reinforce/reassessments', ReinforceDrillController::class . '@getQueue');
$router->post('/reinforce/reassessments/{id}/answer', ReinforceDrillController::class . '@answerReassessment');

// -----------------------------------------------------------------------------
// Slice 5: Web Routes (Resources, Cheat Sheets & Contextual Doubts)
// -----------------------------------------------------------------------------
$router->web('/dashboard/reinforce/resources', ReinforceResourceController::class . '@showResourcesWeb', [
    LoginMiddleware::class,
]);

$router->web('/dashboard/reinforce/doubts', ReinforceResourceController::class . '@showDoubtsWeb', [
    LoginMiddleware::class,
]);

// -----------------------------------------------------------------------------
// Slice 5: REST Endpoints (/wp-json/cnm-dashboard/v1/reinforce/resources/* and /doubts/*)
// -----------------------------------------------------------------------------
$router->get('/reinforce/resources', ReinforceResourceController::class . '@listResources');
$router->get('/reinforce/resources/{uid}', ReinforceResourceController::class . '@getResource');
$router->post('/reinforce/resources/{uid}/bookmark', ReinforceResourceController::class . '@bookmarkResource');
$router->delete('/reinforce/resources/{uid}/bookmark', ReinforceResourceController::class . '@unbookmarkResource');
$router->delete('/reinforce/resources/bookmarks/{id}', ReinforceResourceController::class . '@removeBookmark');
$router->get('/reinforce/doubts', ReinforceResourceController::class . '@listDoubts');
$router->post('/reinforce/doubts', ReinforceResourceController::class . '@submitDoubt');
$router->get('/reinforce/doubts/drafts', ReinforceResourceController::class . '@getDrafts');
$router->post('/reinforce/doubts/drafts', ReinforceResourceController::class . '@saveDraft');
$router->delete('/reinforce/doubts/drafts/{draftUid}', ReinforceResourceController::class . '@deleteDraft');

// -----------------------------------------------------------------------------
// Cross-Program Real Intelligence Spine & REINFORCE Speed-Lab (/wp-json/cnm-dashboard/v1)
// -----------------------------------------------------------------------------
$router->get('/pulse/telemetry', StudentPulseController::class . '@getTelemetry');
$router->get('/pulse/tactical-briefing', StudentPulseController::class . '@getTacticalBriefing');
$router->post('/pulse/vibe-mode', StudentPulseController::class . '@setVibeMode');
$router->post('/pulse/dream-target', StudentPulseController::class . '@setDreamTarget');
$router->post('/reinforce/quick-dna-tag', StudentPulseController::class . '@recordQuickDnaTag');
