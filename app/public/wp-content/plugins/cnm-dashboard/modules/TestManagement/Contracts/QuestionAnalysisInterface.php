<?php
namespace CNM\Dashboard\Modules\TestManagement\Contracts;

/**
 * Interface QuestionAnalysisInterface
 *
 * Extension hook definition to integrate with future cnm_test_question_results calculations.
 */
interface QuestionAnalysisInterface {
    /**
     * Analyze individual question attempts for a submitted test score.
     *
     * @param int   $scoreId       The saved score record ID.
     * @param array $questionsData Array of question results (e.g. sub-topic, correct status).
     * @return void
     */
    public function analyzeAttempt(int $scoreId, array $questionsData): void;
}
