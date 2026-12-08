<?php
declare(strict_types=1);

/**
 * Student Learning Routes (Wave-2 S04 / S07 / S10)
 * Revision Scheduler, Active-Recall Flashcards, Notes Vault,
 * Offline Study Packs & Student <-> Mentor Chat Thread.
 */

use CNM\Dashboard\App\Controllers\DoubtController;
use CNM\Dashboard\App\Controllers\LearningFlashcardController;
use CNM\Dashboard\Routing\Middleware\LoginMiddleware;
use CNM\Dashboard\Routing\Middleware\StudentRoleMiddleware;

if (isset($router)) {
    // Web Workspace Routes
    $router->web('/dashboard/revision', LearningFlashcardController::class . '@showRevisionWorkspace', [
        LoginMiddleware::class,
        StudentRoleMiddleware::class,
    ]);
    $router->web('/dashboard/flashcards', LearningFlashcardController::class . '@showRevisionWorkspace', [
        LoginMiddleware::class,
        StudentRoleMiddleware::class,
    ]);
    $router->web('/dashboard/learning/offline-pack/{id}', LearningFlashcardController::class . '@serveOfflinePackBundle', [
        LoginMiddleware::class,
        StudentRoleMiddleware::class,
    ]);

    // REST Learning Flashcards, Notes Vault & Offline Pack Routes
    $router->get('/learning/workspace', LearningFlashcardController::class . '@getWorkspace');
    $router->post('/learning/flashcards', LearningFlashcardController::class . '@createFlashcard');
    $router->post('/learning/flashcards/{uid}/rate', LearningFlashcardController::class . '@rateFlashcard');
    $router->get('/learning/notes', LearningFlashcardController::class . '@listNotes');
    $router->post('/learning/notes', LearningFlashcardController::class . '@saveNote');
    $router->post('/learning/notes/{uid}/pin', LearningFlashcardController::class . '@togglePinNote');
    $router->delete('/learning/notes/{uid}', LearningFlashcardController::class . '@deleteNote');
    $router->get('/learning/offline-packs', LearningFlashcardController::class . '@getOfflinePacks');
    $router->get('/learning/offline-packs/{id}', LearningFlashcardController::class . '@getOfflinePackBundle');

    // REST Student <-> Mentor Direct Chat Thread Routes (backed by wp_cnm_doubts)
    $router->get('/courses/mentor-chat/threads', DoubtController::class . '@mentorChatThreads');
    $router->post('/courses/mentor-chat/threads', DoubtController::class . '@createMentorChatThread');
    $router->post('/courses/mentor-chat/threads/{id}/messages', DoubtController::class . '@postMentorChatMessage');
}
