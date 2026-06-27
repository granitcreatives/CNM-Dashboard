# CNM Event Lifecycle Map

This document maps the primary domain events inside the CNM Student OS, specifying their triggers, payloads, and the cascading state transitions they trigger across entities.

---

## 1. Event Flow Architecture

```mermaid
sequenceDiagram
    participant User as Student/System Action
    participant Collector as Data Collection
    participant Dispatcher as Domain Event Dispatcher
    participant Diagnostics as Diagnostics Engines (Readiness, Rank)
    participant Goals as Goal & Streak Engines
    
    User->>Collector: Submit Activity (e.g., Focus Session)
    Collector->>Dispatcher: Dispatch FocusSessionCompleted
    
    par Update Diagnostics
        Dispatcher->>Diagnostics: Recalculate Readiness & Predicted Rank
    and Verify Habits
        Dispatcher->>Goals: Validate Meaningful Study Day (Update Streak)
    and Check Targets
        Dispatcher->>Goals: Evaluate active Goals
    end
```

---

## 2. Domain Events Registry

### `StudentOnboarded`
- **Trigger**: Student completes their initial profile creation and onboarding walkthrough.
- **Payload**: `studentId`, `onboardingTimestamp`, `subjectPreferences`.
- **Transitions**:
  - Instantiates the `Student` entity (state: `Active`).
  - Instantiates a default `Streak` tracker (count: 0, state: `Active`).
  - Instantiates the `Readiness` status (score: 50, state: `Steady`).

### `FocusSessionStarted`
- **Trigger**: Student clicks the start timer on the dashboard.
- **Payload**: `studentId`, `sessionStartTime`, `selectedTopic`, `selectedSubTopic`.
- **Transitions**:
  - Spawns a new `FocusSession` entity (state: `Active`).

### `FocusSessionCompleted`
- **Trigger**: Timer expires or student manually finishes the session.
- **Payload**: `studentId`, `sessionId`, `sessionDuration`, `pauseCount`, `distractionCount`, `focusRatio`.
- **Transitions**:
  - Updates `FocusSession` (state: `Completed`).
  - Updates `Readiness` (recalculates cognitive capacity and focus drivers).
  - Evaluates `Streak` (checks if the session meets the "Meaningful Study Day" threshold).
  - Evaluates active `Goals` (checks if focus duration targets are achieved).

### `QuizAttemptSubmitted`
- **Trigger**: Student finishes and submits an academic quiz or assessment.
- **Payload**: `studentId`, `quizId`, `totalQuestions`, `scorePercentage`, `incorrectAnswers` (array of topic/sub-topic tags).
- **Transitions**:
  - Updates `Test` attempt (state: `Completed`).
  - Spawns or updates `Weakness` nodes for each sub-topic listed in `incorrectAnswers` (state: `Identified`, increases gravity).
  - Triggers recalculation in the `Predicted Rank Engine` (re-evaluates academic performance baseline).
  - Feeds metrics to the current active `Scorecard`.

### `BrainDumpSubmitted`
- **Trigger**: Student submits a qualitative reflection entry.
- **Payload**: `studentId`, `reflectionText`, `stressRating`, `energyRating`, `moodRating`.
- **Transitions**:
  - Spawns `BrainDump` (state: `Submitted`).
  - Processes text to extract keywords and sentiment state.
  - Updates `Readiness` (inputs stress and energy indices).
  - If `stressIndex` $\ge$ 8, dispatches `Alert` to `Mission Engine` to trigger emergency rest tasks.

### `DailyResetTriggered` (Midnight Cron)
- **Trigger**: System clock reaches 11:59 PM.
- **Payload**: `timestamp`, `currentDayCode`.
- **Transitions**:
  - Evaluates `Streak` (checks if the student met study thresholds. If yes, increments streak. If no, consumes freeze token or resets streak count to zero).
  - Updates current `Missions` (marks active unfinished daily tasks as `Expired`).
  - Generates three new daily `Mission` entities (Habit, Remediation, Prep) for the next day.

### `StreakMilestoneAchieved`
- **Trigger**: Active streak count reaches a multiple of 7 days.
- **Payload**: `studentId`, `currentStreakCount`.
- **Transitions**:
  - Awards 1 Streak Freeze token to the `Student` profile (capped at 3).
  - Dispatches congratulations `Notification` card to the student.
  - Dispatches achievement `Notification` summary to the parent.

### `WeaknessNodeResolved`
- **Trigger**: Student answers questions correctly on a previously weak sub-topic.
- **Payload**: `studentId`, `subTopicId`, `verificationScore`.
- **Transitions**:
  - Updates the targeted `Weakness` node (state: `Resolved`).
  - Archives the resolved node as a "Mastery Record".
  - Clears the sub-topic from the queue of the `Mission Engine` (preventing future duplicate remediation tasks).

---

## 3. Future Event Specifications (Roadmap Only)

### `TestAttemptStarted`
- **Trigger**: Student launches an online diagnostic exam (reserved for future built-in testing interface).
- **Payload**: `studentId`, `testId`, `attemptStartTime`.
- **Transitions**:
  - Sets active state for attempt trackers.
  - Temporarily pauses focus timer count down.
