# Question Analysis Extension Point

This document defines how the custom database table `cnm_test_question_results` and the backend `QuestionAnalysisInterface` hook integrate to support future question-level telemetry.

---

## 1. Database Table Specification (Future `cnm_test_question_results`)

The schema design for tracking individual question outcomes is outlined below:

| Column Name | Data Type | Key Type | Nullable | Default | Description |
|---|---|---|---|---|---|
| `result_id` | int(11) | Primary | NO | AUTO_INCREMENT | Unique surrogate identifier for each question logged. |
| `score_id` | int(11) | Foreign | NO | - | Links to the parent attempt score in `cnm_test_scores(score_id)`. |
| `question_id` | varchar(50) | Index | NO | - | Code or ID identifying the specific question in the assessment bank. |
| `sub_topic_id` | int(11) | Foreign | NO | - | Links to `cnm_academic_sub_topics(sub_topic_id)` for weakness resolution. |
| `is_correct` | tinyint(1) | - | NO | 0 | Flag indicating outcome: 1 = Correct, 0 = Incorrect/Unattempted. |
| `time_spent_seconds`| int(11) | - | YES | NULL | Optional duration the student spent on this single question. |

---

## 2. Code Extension Point Hook

The `TestService::submitAttempt` method implements a dynamic IoC lookup to pass telemetry to any bound tracker:

```php
// Inside TestService::submitAttempt()
$container = \CNM\Dashboard\App\Container::getInstance();
if ($container->has(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class)) {
    try {
        $analysisService = $container->make(\CNM\Dashboard\Modules\TestManagement\Contracts\QuestionAnalysisInterface::class);
        $analysisService->analyzeAttempt($insertedId, $questionsData);
    } catch (\Exception $e) {
        error_log("CNM Question Analysis Hook Error: " . $e->getMessage());
    }
}
```

By binding an implementation of `QuestionAnalysisInterface` in the IoC container from a future analytics module, the system will automatically start persisting question outcomes to `cnm_test_question_results` without modifying the core Test Management Module code.
