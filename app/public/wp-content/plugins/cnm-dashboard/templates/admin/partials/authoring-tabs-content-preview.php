<?php
/**
 * Partial: RECONNECT Authoring Studio Tabs 3–7 (Visuals/Formulas, Handbook, PEE, Concept Check, Live Preview).
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- Tab 3: Concept Visuals & Formula Cards -->
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-visuals">
    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 3A of 7 &mdash; Concept Visuals &amp; Diagrams (Gate 3 Option A)</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnAddVisualBtn">
                + Add Visual
            </button>
        </div>
        <div id="visualsListContainer">
            <p class="cnm-u-color-muted cnm-fs-md">No concept visuals attached yet.</p>
        </div>
        <button type="button" class="cnm-btn-gold cnm-mt-2" id="btnSaveVisuals">Save Visuals</button>
    </div>

    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 3B of 7 &mdash; Formula Cards with Validity Conditions (Gate 3 Option B)</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnAddFormulaBtn">
                + Add Formula
            </button>
        </div>
        <p class="cnm-u-color-muted cnm-fs-sm cnm-mt-0">
            NEET/JEE trap prevention: Every formula card must specify non-empty validity conditions and when NOT to use it.
        </p>
        <div id="formulasListContainer">
            <p class="cnm-u-color-muted cnm-fs-md">No formula cards defined yet.</p>
        </div>
        <div class="cnm-auth-step-footer">
            <button type="button" class="cnm-btn-gold" id="btnSaveFormulas">Save Formula Cards</button>
            <div class="cnm-auth-step-nav-btns">
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="video">&larr; 2. Video &amp; Captions</button>
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="handbook">Next: 4. Concept Handbook &rarr;</button>
            </div>
        </div>
    </div>
</section>

<!-- Tab 4: Concept Handbook -->
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-handbook">
    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 4 of 7 &mdash; Concept Handbook &amp; Revision Notes</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnAddHandbookSecBtn">
                + Add Section
            </button>
        </div>
        <div class="cnm-auth-form-group">
            <label class="cnm-auth-label" for="inputHandbookTitle">Handbook Title</label>
            <input type="text" id="inputHandbookTitle" class="cnm-auth-input" placeholder="e.g. Kinematics Concept Handbook">
        </div>
        <div id="handbookSectionsContainer">
            <p class="cnm-u-color-muted cnm-fs-md">No handbook sections authored yet.</p>
        </div>
        <div class="cnm-auth-step-footer">
            <button type="button" class="cnm-btn-gold" id="btnSaveHandbook">Save Handbook Sections</button>
            <div class="cnm-auth-step-nav-btns">
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="visuals">&larr; 3. Visuals &amp; Formulas</button>
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="pee">Next: 5. Predict-Explore-Explain &rarr;</button>
            </div>
        </div>
    </div>
</section>

<!-- Tab 5: Predict-Explore-Explain (PEE) -->
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-pee">
    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 5 of 7 &mdash; Predict-Explore-Explain (PEE) Mental Model</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnFillPeeStarter">
                + Fill Starter Template
            </button>
        </div>
        <p class="cnm-u-color-muted cnm-fs-sm cnm-mt-0">
            Engage active mental modeling: ask the student to predict physical behavior before revealing the derivation.
        </p>
        <form id="formPeeSpec">
            <div class="cnm-auth-form-group">
                <label class="cnm-auth-label" for="inputPeePrompt">1. Prediction Prompt</label>
                <textarea id="inputPeePrompt" class="cnm-auth-textarea" placeholder="e.g. If launch angle increases from 30° to 60° at identical initial speed, what happens to the flight time and horizontal range?"></textarea>
            </div>
            <div class="cnm-auth-form-group">
                <label class="cnm-auth-label" for="inputPeeExpected">2. Expected Observations (Explore)</label>
                <textarea id="inputPeeExpected" class="cnm-auth-textarea" placeholder="e.g. Flight time increases by factor of √3; maximum height triples; horizontal range remains identical."></textarea>
            </div>
            <div class="cnm-auth-form-group">
                <label class="cnm-auth-label" for="inputPeeExplanation">3. First-Principles Explanation (Explain)</label>
                <textarea id="inputPeeExplanation" class="cnm-auth-textarea" placeholder="e.g. Because vertical component vy = v*sin(θ) determines time of flight T = 2vy/g, while sin(2*30°) = sin(2*60°)..."></textarea>
            </div>
            <div class="cnm-auth-step-footer">
                <button type="submit" class="cnm-btn-gold" id="btnSavePee">Save PEE Specification</button>
                <div class="cnm-auth-step-nav-btns">
                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="handbook">&larr; 4. Concept Handbook</button>
                    <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="checkpoint">Next: 6. Concept Check &rarr;</button>
                </div>
            </div>
        </form>
    </div>
</section>

<!-- Tab 6: Concept Check (Checkpoint) -->
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-checkpoint">
    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 6 of 7 &mdash; Concept Check Questions (Gate 4: Minimum 1 MCQ)</span>
            <button type="button" class="cnm-btn-secondary cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch cnm-fs-sm" id="btnAddQuestionBtn">
                + Add Question
            </button>
        </div>
        <p class="cnm-u-color-muted cnm-fs-sm cnm-mt-0">
            Edit the question prompt, answer choices (`c1`&ndash;`c3`/`c4`), correct choice, and first-principles explanation.
        </p>
        <div id="checkpointQuestionsContainer">
            <p class="cnm-u-color-muted cnm-fs-md">No concept check questions authored yet.</p>
        </div>
        <div class="cnm-auth-step-footer">
            <button type="button" class="cnm-btn-gold" id="btnSaveCheckpoint">Save Concept Check</button>
            <div class="cnm-auth-step-nav-btns">
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="pee">&larr; 5. Predict-Explore-Explain</button>
                <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="preview">Next: 7. Live Preview &amp; Publish &rarr;</button>
            </div>
        </div>
    </div>
</section>

<!-- Tab 7: Live Student Preview Simulator -->
<section class="cnm-auth-tab-pane cnm-u-hidden" id="tabPane-preview">
    <div class="cnm-auth-card">
        <div class="cnm-auth-card-title">
            <span>Step 7 of 7 &mdash; Student Experience Simulator</span>
            <div>
                <label for="selectPreviewMode" class="cnm-fs-sm cnm-u-color-secondary cnm-mr-2">View Mode:</label>
                <select id="selectPreviewMode" class="cnm-auth-select cnm-u-ib cnm-w-auto cnm-u-minh-44 cnm-pad-btn-sm">
                    <option value="entitled">Entitled Student (Full Access)</option>
                    <option value="unentitled">Unentitled Student (Locked CTA)</option>
                </select>
            </div>
        </div>

        <div id="previewSimulatorContainer" class="cnm-preview-frame">
            <div class="cnm-u-text-center cnm-u-color-muted cnm-p-10">
                Loading live simulation...
            </div>
        </div>

        <div class="cnm-auth-step-footer">
            <button type="button" class="cnm-btn-secondary cnm-auth-jump-tab-btn" data-jump-tab="checkpoint">&larr; Back to 6. Concept Check</button>
            <button type="button" class="cnm-btn-gold" id="btnPublishFromPreview">Publish Lesson Now</button>
        </div>
    </div>
</section>
