<?php
declare(strict_types=1);

/**
 * RISE Programme Routes
 * Isolated route registry for @cell-rise (Slice 8: Timed Rehearsal Engine)
 */

if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\App\Controllers\Rise\RiseExamPlanController;
use CNM\Dashboard\App\Controllers\Rise\RiseRehearsalController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;

if (isset($router)) {
    // =========================================================================
    // SLICE 8: Timed Rehearsal Engine, Setup, Cockpit, Results & Debrief
    // =========================================================================

    // Web Views
    $router->web('/dashboard/rise', RiseRehearsalController::class . '@showHomeWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rise/rehearsal/{uid}', RiseRehearsalController::class . '@showCockpitWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rise/rehearsal/{uid}/results', RiseRehearsalController::class . '@showResultsWeb', [
        LoginMiddleware::class,
    ]);

    // REST API Endpoints under /wp-json/cnm-dashboard/v1/rise/*
    $router->get('/rise/home', RiseRehearsalController::class . '@getHomeData');
    $router->post('/rise/rehearsal/start', RiseRehearsalController::class . '@startRehearsal');
    $router->get('/rise/rehearsal/{uid}', RiseRehearsalController::class . '@getRehearsalState');
    $router->post('/rise/rehearsal/{uid}/answer', RiseRehearsalController::class . '@recordAnswer');
    $router->post('/rise/rehearsal/{uid}/flag', RiseRehearsalController::class . '@toggleFlag');
    $router->post('/rise/rehearsal/{uid}/submit', RiseRehearsalController::class . '@submitRehearsal');
    $router->post('/rise/rehearsal/{uid}/debrief', RiseRehearsalController::class . '@saveDebrief');
    $router->get('/rise/history', RiseRehearsalController::class . '@getHistory');

    // =========================================================================
    // SLICE 9: Performance Debrief Analytics, Pacing Strategy, Calm & Tactical Exam Plan
    // =========================================================================

    // Web Views
    $router->web('/dashboard/rise/analytics', RiseExamPlanController::class . '@showAnalyticsWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rise/exam-plan', RiseExamPlanController::class . '@showExamPlanWeb', [
        LoginMiddleware::class,
    ]);
    $router->web('/dashboard/rise/autopsy', RiseExamPlanController::class . '@showAutopsyWeb', [
        LoginMiddleware::class,
    ]);

    // REST API Endpoints
    $router->get('/rise/analytics', RiseExamPlanController::class . '@getAnalytics');
    $router->get('/rise/exam-plan', RiseExamPlanController::class . '@getExamPlan');
    $router->post('/rise/exam-plan/logistics', RiseExamPlanController::class . '@saveLogistics');
    $router->post('/rise/exam-plan/tactical-state', RiseExamPlanController::class . '@saveTacticalState');
    $router->post('/rise/exam-plan/strategy', RiseExamPlanController::class . '@saveSectionStrategy');
    $router->post('/rise/exam-plan/calm', RiseExamPlanController::class . '@saveCalmProtocol');
    $router->post('/rise/exam-plan/recall', RiseExamPlanController::class . '@saveRecallExercises');
    $router->post('/rise/exam-plan/planner-handoff', RiseExamPlanController::class . '@handoffToPlanner');
}
