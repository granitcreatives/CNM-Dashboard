# CNM Potential Rank Engine Specification

The **Potential Rank Engine** calculates the student's maximum achievable academic ceiling (e.g., Potential Rank: AIR 500) as the primary baseline, alongside a secondary **Potential Preparation Tier** (e.g., Platinum II). It represents their peak performance potential if focus and habit consistency are fully optimized, providing a powerful motivational target that builds confidence.

---

## 1. Core Specification Details

### Purpose
To establish and display a student's high-water mark of capability, helping them understand that academic success is driven by habit adjustments rather than static intelligence constraints.

### Student Problem Solved
Many students believe they are inherently "bad at school" or "not smart enough." This fixed mindset leads to disengagement. They need a tool that clearly shows their latent capability, demonstrating that their current performance (Predicted Rank) can match their raw potential if their daily study hygiene is improved.

### Inputs
- **Peak Performance Marks**: The highest 10% of quiz and exam scores logged.
- **Peak Focus Ratios**: Historical highest distraction-free ratios during study sessions.
- **Optimal Habit Windows**: Periods in the telemetry logs where the student maintained a streak of 5+ days.
- **Current Predicted Rank**: The baseline rank calculated by the Predicted Rank Engine.

### Outputs
A type-safe `PotentialRankDTO` payload containing:
- `potentialRank` (string): The maximum achievable rank ceiling (e.g., "AIR 500").
- `potentialTier` (string): The maximum achievable Preparation Tier (e.g., "Platinum II").
- `tierGap` (int): The number of sub-tiers separating the current Preparation Tier from the Potential Tier.
- `primaryGapDriver` (string): The single most impactful behavior holding the student back (e.g., "Focus Consistency", "Routine Completion").
- `gapActionList` (array): Tailored, actionable habit adjustments to bridge the gap.

### Data Sources
- `cnm_telemetry_logs` (historical focus and routine logs).
- `cnm_student_achievements` (assessment archives).

### Trigger Events
1. **New Peak Logged**: Triggered if the student sets a new personal record for focus ratio, or logs an assessment score higher than their current average.
2. **Weekly Recalculation**: Run alongside the Predicted Rank Engine to ensure consistency.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
The Potential Rank isolates a student's performance under *optimal conditions*:
1. **Capacity Cap Finder**: The engine scans the student's historical assessments and extracts the top 15% of grades. This represents the student's academic capability when they are focused and prepared.
2. **Ceiling Calculation**: This academic capability ceiling is mapped to the primary **Potential Rank** (e.g., AIR 500) and the secondary **Potential Tier** (e.g., Platinum II).
3. **Habit Gap Assessment**: The system compares the active focus averages and routine streak averages of the last 14 days against the historical peak focus sessions. The gap is identified:
   - *If the academic peak is high but actual grades are low:* The Potential Rank and Potential Tier are set high, and the difference is labeled as a "Habit Consistency Gap".
   - *If both peaks and actuals are low:* The Potential Rank and Potential Tier are set slightly above the predicted baselines, focusing on gradual, step-by-step improvement goals.

### Confidence Scoring
- **High Confidence (>0.7)**: Calculated once the student has logged at least 10 focus sessions and 5 quiz scores, ensuring the peaks are representative.
- **Low Confidence (<0.4)**: Fewer logs. The Potential Rank is set to default to 2 tiers above the current predicted rank until more performance peaks are recorded.

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Aspirational Presentation**: Rendered as a glowing, translucent "target" badge showing both Potential Rank (e.g., "Potential: AIR 500") and Potential Preparation Tier (e.g., "Potential Tier: Platinum I") hovering next to their active Predicted Rank.
- **Motivational Framing**: Emphasize that this is within reach: *"Your potential is Platinum I! Closing the gap is simple: improve your focus score by keeping your mobile notifications silenced during study sessions."*
- **Unlockable UI**: Visual elements shift to reflect the potential theme as they approach the goal.

### Parent Visibility Rules
- **Parent Portal**: Displays the Potential Rank and Potential Preparation Tier to emphasize the child's capability.
- **Reframed Dialogues**: Gives parents developmental, positive conversation prompts: *"Your student has the raw capability to achieve a Gold Preparation Tier (projected Potential Rank of AIR 500). Focus on encouraging consistent study habits this week to help them bridge the consistency gap."*
- **Strict Guardrails**: Prevents parents from setting manual "penalties" based on this gap. The system highlights that the gap represents a learning opportunity, not a failure.

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Look-alike Cohort Modeling**: Group students with similar "Habit Gaps" and identify the most successful habit changes that helped similar students reach their potential ranks.
- **Dynamic Advice Refinement**: Generate customized encouraging prompts based on the student's specific gap drivers.

### Dependencies
- **Predicted Rank Engine**: Acts as the baseline index.
- **Data Collection Engine**: Provides the historical telemetry peaks.
- **Streak Engine**: Supplies consistency history logs.
