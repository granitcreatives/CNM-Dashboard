<?php
/**
 * Lesson Player Partial — Predict & Explore Tab Pane
 */
if (!defined('ABSPATH')) {
    return;
}
?>
                <!-- Tab Pane: Predict & Explore (Physics Simulation & Reflection) -->
                <?php if ($expSpec): ?>
                <div class="cnm-tab-pane cnm-u-hidden" id="pane-explore" role="tabpanel" aria-labelledby="tab-explore">
                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-border-b cnm-pb-3 cnm-mb-4 cnm-u-flex-wrap cnm-gap-2">
                            <div>
                                <div class="eyebrow cnm-text-gold cnm-mb-1">Predict &rarr; Explore &rarr; Explain</div>
                                <h3 class="cnm-u-m-0"><?php echo esc_html($expSpec['title'] ?? 'Predict & Explore: Moment of Inertia of Point Masses'); ?></h3>
                                <p class="mini cnm-mt-1 cnm-text-muted">Active physics modeling &middot; Commit your prediction before running the simulation.</p>
                            </div>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <span class="tag gold" id="cnm-explore-status-badge">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparing' : ($isExplainUnlocked ? 'Explaining' : ($isPredictionLocked ? 'Exploring' : 'Predict'))); ?>
                                </span>
                            </div>
                        </div>

                        <div id="cnm-explore-status-msg" role="status" aria-live="polite" class="cnm-u-hidden cnm-pad-input cnm-radius-sm cnm-fs-md cnm-u-mb-4 cnm-break-words cnm-break-all"></div>
                        <div id="cnm-explore-retry-bar" class="cnm-u-hidden cnm-u-mb-4">
                            <button type="button" id="cnm-btn-retry-explore-op" class="btn cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-bg-card cnm-text-gold-ink cnm-u-font-semi">
                                ↻ Retry Preserved Submission
                            </button>
                        </div>

                        <!-- Step 1: Predict -->
                        <div class="card cnm-bg-inset cnm-border cnm-mb-4 cnm-p-4" id="cnm-card-predict">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-text-primary cnm-fs-body cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-bg-gold-soft cnm-text-gold cnm-w-icon cnm-h-icon cnm-radius-full cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">1</span>
                                    Step 1: Predict Physical Behavior
                                </div>
                                <span id="cnm-predict-lock-indicator" class="tag <?php echo $isPredictionLocked ? 'gold' : ''; ?> cnm-fs-xs">
                                    <?php echo $isPredictionLocked ? 'Locked in' : 'Choice required'; ?>
                                </span>
                            </div>

                            <p class="cnm-fs-base cnm-text-primary cnm-leading-relaxed cnm-mb-3">
                                <?php echo esc_html($expSpec['prediction_prompt'] ?? 'If the distance r of two 1 kg point masses from the rotation axis is doubled from 0.50 m to 1.00 m, how will the total moment of inertia I change?'); ?>
                            </p>

                            <div id="cnm-predict-options-list" class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-u-mb-4">
                                <?php foreach (($expSpec['prediction_options'] ?? []) as $opt):
                                    $optId = $opt['id'];
                                    $isSel = ($expState['prediction_choice'] ?? '') === $optId;
                                ?>
                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 12px; min-height: 44px; padding: 10px 14px; border: 1px solid <?php echo $isSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 8px; background: <?php echo $isSel ? 'rgba(242,184,75,0.08)' : '#111A2B'; ?>; cursor: <?php echo $isPredictionLocked ? 'default' : 'pointer'; ?>;">
                                        <input type="radio" name="cnm_predict_choice" value="<?php echo esc_attr($optId); ?>" <?php echo $isSel ? 'checked' : ''; ?> <?php echo $isPredictionLocked ? 'disabled' : ''; ?> class="cnm-accent-gold cnm-u-cursor-pointer">
                                        <strong class="cnm-text-gold cnm-fs-base cnm-min-w-touch"><?php echo esc_html($optId); ?>.</strong>
                                        <span class="cnm-text-primary cnm-fs-md"><?php echo esc_html($opt['text']); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <?php if (!$isPredictionLocked): ?>
                                <button type="button" id="cnm-btn-lock-prediction" class="btn primary cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-u-font-semi">
                                    Lock in Prediction &amp; Unlock Model &rarr;
                                </button>
                            <?php else: ?>
                                <div id="cnm-prediction-locked-banner" class="cnm-bg-success-soft cnm-border-success cnm-radius-sm cnm-pad-input cnm-u-text-success cnm-fs-md">
                                    ✓ Your prediction (Option <strong><?php echo esc_html($expState['prediction_choice'] ?? ''); ?></strong>) is locked in. The simulation model is unlocked below.
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Step 2: Explore -->
                        <div class="card" id="cnm-card-explore" <?php echo $isPredictionLocked ? '' : 'inert aria-disabled="true"'; ?> style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isPredictionLocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-text-primary cnm-fs-body cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-bg-info-soft cnm-u-text-info cnm-w-icon cnm-h-icon cnm-radius-full cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">2</span>
                                    Step 2: Explore the Physical Model
                                </div>
                                <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <button type="button" id="cnm-btn-reset-explore" class="btn sm cnm-u-minh-44 cnm-min-w-touch cnm-bg-card cnm-border cnm-text-muted cnm-fs-sm cnm-pad-btn-sm" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Reset r to 0.50m (preserves prediction)">
                                        ↺ Reset Model (r = 0.50 m)
                                    </button>
                                </div>
                            </div>

                            <div class="cnm-bg-card cnm-border cnm-radius-ctrl cnm-pad-card-sm cnm-u-mb-4">
                                <div class="eyebrow cnm-u-text-info cnm-mb-2 cnm-fs-xs">Quantities Held Constant</div>
                                <ul class="cnm-u-m-0 cnm-pl-4 cnm-fs-md cnm-text-muted cnm-leading-relaxed">
                                    <?php foreach (($expSpec['quantities_held_constant'] ?? []) as $qhc): ?>
                                        <li><?php echo esc_html($qhc); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>

                            <div class="cnm-bg-canvas cnm-border cnm-radius-ctrl cnm-p-4 cnm-u-mb-4 cnm-u-text-center">
                                <svg id="cnm-explore-svg" viewBox="0 0 600 180" aria-label="Rotational axis and two symmetrical point masses on a rod" class="cnm-u-w-full cnm-max-w-md cnm-h-auto cnm-u-block cnm-mx-auto">
                                    <line x1="50" y1="90" x2="550" y2="90" stroke="#334155" stroke-width="4" stroke-linecap="round" />
                                    <line x1="300" y1="15" x2="300" y2="165" stroke="#F2B84B" stroke-width="2.5" stroke-dasharray="6,4" />
                                    <text x="300" y="12" fill="#F2B84B" font-size="11" font-weight="700" text-anchor="middle">Axis Ω (x = 0)</text>

                                    <circle id="cnm-svg-m1" cx="<?php echo 300 - ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m1-text" x="<?php echo 300 - ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₁ = 1.00 kg</text>

                                    <circle id="cnm-svg-m2" cx="<?php echo 300 + ($currentR * 120); ?>" cy="90" r="16" fill="#38BDF8" stroke="#0284C7" stroke-width="3" />
                                    <text id="cnm-svg-m2-text" x="<?php echo 300 + ($currentR * 120); ?>" y="125" fill="#38BDF8" font-size="12" font-weight="600" text-anchor="middle">m₂ = 1.00 kg</text>

                                    <line id="cnm-svg-dist-line" x1="<?php echo 300 - ($currentR * 120); ?>" y1="50" x2="<?php echo 300 + ($currentR * 120); ?>" y2="50" stroke="#94A3B8" stroke-width="1.5" stroke-dasharray="2,2" />
                                    <text id="cnm-svg-dist-text" x="300" y="44" fill="#F4F7FC" font-size="12" font-weight="700" text-anchor="middle">r = <?php echo number_format($currentR, 2); ?> m (each side)</text>
                                </svg>
                            </div>

                            <div class="cnm-bg-card cnm-border cnm-radius-ctrl cnm-p-4 cnm-u-mb-4">
                                <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-mb-2 cnm-u-flex-wrap cnm-u-gap-2">
                                    <label for="cnm-explore-r-slider" class="cnm-u-font-semi cnm-text-primary cnm-fs-md">
                                        Adjust Distance <span class="cnm-u-text-info">r</span> from rotation axis:
                                    </label>
                                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-step-dec" class="btn sm cnm-pad-btn-sm cnm-u-font-bold cnm-u-minh-44 cnm-min-w-touch" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Decrease distance by 0.05m">-</button>
                                        <button type="button" id="cnm-btn-step-inc" class="btn sm cnm-pad-btn-sm cnm-u-font-bold cnm-u-minh-44 cnm-min-w-touch" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> title="Increase distance by 0.05m">+</button>
                                        <button type="button" id="cnm-btn-preset-half" class="btn sm cnm-fs-sm cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>0.50 m</button>
                                        <button type="button" id="cnm-btn-preset-one" class="btn sm cnm-fs-sm cnm-pad-btn-sm cnm-u-minh-44 cnm-min-w-touch" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>1.00 m</button>
                                    </div>
                                </div>

                                <div class="cnm-u-flex cnm-u-items-center cnm-gap-3 cnm-mb-3">
                                    <input type="range" id="cnm-explore-r-slider" min="0.20" max="2.00" step="0.05" value="<?php echo number_format($currentR, 2); ?>" <?php echo $isPredictionLocked ? '' : 'disabled'; ?> aria-label="Distance r in meters" class="cnm-flex-1 cnm-u-minh-44 cnm-accent-info cnm-u-cursor-pointer" />
                                    <span id="cnm-readout-r" class="cnm-font-mono cnm-fs-lg cnm-u-font-bold cnm-u-text-info cnm-min-w-xs cnm-u-text-right">
                                        <?php echo number_format($currentR, 2); ?> m
                                    </span>
                                </div>

                                <div class="cnm-u-grid cnm-grid-auto-sm cnm-u-gap-3 cnm-p-3 cnm-bg-inset cnm-radius-sm cnm-border">
                                    <div>
                                        <div class="mini cnm-u-color-muted">Formula</div>
                                        <div class="cnm-font-mono cnm-text-primary cnm-fs-md cnm-mt-1">
                                            I = &Sigma; mᵢ · rᵢ&sup2;
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini cnm-u-color-muted">Calculation</div>
                                        <div id="cnm-readout-calc" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" class="cnm-font-mono cnm-text-primary cnm-fs-md cnm-mt-1">
                                            <?php if ($isOutcomeWithheld): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                2 &times; 1.00 &times; (<?php echo number_format($currentR, 2); ?>)&sup2;
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div>
                                        <div class="mini cnm-text-gold">Total Moment of Inertia (I)</div>
                                        <div id="cnm-readout-i" data-withheld="<?php echo $isOutcomeWithheld ? '1' : '0'; ?>" class="cnm-font-mono cnm-text-gold cnm-fs-lg cnm-u-font-bold cnm-mt-1">
                                            <?php if ($isOutcomeWithheld || $currentI === null): ?>
                                                Lock in prediction to reveal
                                            <?php else: ?>
                                                <?php echo number_format($currentI, 4); ?> kg·m²
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <button type="button" id="cnm-btn-goto-explain" class="btn primary cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-u-font-semi" <?php echo $isPredictionLocked ? '' : 'disabled'; ?>>
                                Proceed to Explanation &amp; Reflection &rarr;
                            </button>
                        </div>

                        <!-- Step 3: Explain & Reflect -->
                        <div class="card" id="cnm-card-explain" <?php echo $isExplainUnlocked ? '' : 'inert aria-disabled="true"'; ?> style="background: var(--cnm-lp-inset-bg, #070E1B); border: 1px solid var(--line); margin-bottom: 18px; padding: 18px; <?php echo $isExplainUnlocked ? '' : 'opacity: 0.5; pointer-events: none;'; ?>">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3 cnm-u-flex-wrap cnm-u-gap-2">
                                <div class="cnm-u-font-bold cnm-text-primary cnm-fs-body cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                    <span class="cnm-bg-success-strong cnm-u-color-emerald cnm-w-icon cnm-h-icon cnm-radius-full cnm-u-iflex cnm-u-items-center cnm-u-justify-center cnm-fs-sm">3</span>
                                    Step 3: Explain &amp; Self-Reflect
                                </div>
                                <span id="cnm-explain-status-indicator" class="tag <?php echo $isReflectionDone ? 'gold' : ''; ?> cnm-fs-xs">
                                    <?php echo $isReflectionDone ? 'Completed' : ($isKeyPointsRevealed ? 'Comparison pending' : ($isExplainUnlocked ? 'Drafting' : 'Locked')); ?>
                                </span>
                            </div>

                            <div class="cnm-u-mb-4">
                                <label for="cnm-student-explain-text" class="cnm-u-block cnm-u-font-semi cnm-text-primary cnm-fs-md cnm-mb-2">
                                    Explain in your own words why doubling the distance changed the moment of inertia this way:
                                </label>
                                <?php if (!$isParentReadOnly): ?>
                                <div class="cnm-starter-chips-row" id="cnmPeeStarterChips" role="group" aria-label="Explanation starter prompts">
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="If the key variable increases, the outcome will...">If the key variable increases, the outcome will...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="This quantity stays conserved because...">This quantity stays conserved because...</button>
                                    <button type="button" class="cnm-starter-chip" data-pee-starter="At the limit, the behavior reverses because...">At the limit, the behavior reverses because...</button>
                                </div>
                                <?php endif; ?>
                                <textarea id="cnm-student-explain-text" rows="4" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?> placeholder="When distance doubled, each mass contributed..." class="cnm-u-w-full cnm-box-border cnm-bg-card cnm-border cnm-radius-ctrl cnm-pad-input cnm-text-primary cnm-fs-md cnm-leading-normal cnm-resize-y"><?php echo esc_textarea($expState['student_explanation'] ?? ''); ?></textarea>
                                <div id="cnm-explain-unsaved-draft-indicator" role="status" aria-live="polite" class="cnm-u-hidden cnm-mt-2 cnm-pad-btn-sm cnm-radius-sm cnm-bg-gold-soft cnm-border-gold cnm-text-gold cnm-fs-sm cnm-u-font-semi cnm-u-leading-14">
                                    Unsaved newer draft shown in editor (saved explanation on server is preserved separately until you update).
                                </div>
                                <div class="cnm-u-mt-2 cnm-u-flex cnm-gap-2 cnm-u-items-center cnm-u-flex-wrap">
                                    <button type="button" id="cnm-btn-submit-explain" class="btn primary cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-fs-md" <?php echo $isExplainUnlocked ? '' : 'disabled'; ?>>
                                        <?php echo $hasExplanation ? 'Update Explanation &amp; Reveal Key Points' : 'Save Explanation &amp; Reveal Key Points &rarr;'; ?>
                                    </button>
                                </div>
                            </div>

                            <div id="cnm-authored-key-points-box" <?php echo $isKeyPointsRevealed ? '' : 'inert aria-hidden="true"'; ?> style="display: <?php echo $isKeyPointsRevealed ? 'block' : 'none'; ?>; background: var(--cnm-lp-card-bg, #111A2B); border: 1px solid var(--cnm-lp-border, #2B3B52); border-radius: 8px; padding: 16px; margin-bottom: 16px;">
                                <div class="eyebrow cnm-text-gold cnm-mb-2 cnm-fs-xs">Authored Physical Key Points</div>
                                <div id="cnm-key-points-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3 cnm-u-mb-4">
                                    <?php if ($isKeyPointsRevealed): ?>
                                        <?php foreach (($expSpec['authored_key_points'] ?? []) as $kp): ?>
                                            <div class="cnm-key-point-item cnm-bg-inset cnm-border cnm-radius-sm cnm-p-3">
                                                <div class="cnm-u-font-semi cnm-u-text-info cnm-fs-md cnm-u-mb-1">
                                                    <?php echo esc_html($kp['title']); ?>
                                                </div>
                                                <div class="cnm-fs-md cnm-text-muted cnm-leading-normal">
                                                    <?php echo esc_html($kp['detail']); ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-border-t cnm-pt-3">
                                    <div class="cnm-u-font-semi cnm-text-primary cnm-fs-md cnm-mb-2">
                                        How closely did your explanation match these physical key points?
                                    </div>
                                    <div id="cnm-comparison-choices-list" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-2 cnm-mb-3">
                                        <?php if ($isKeyPointsRevealed): ?>
                                            <?php foreach (($expSpec['comparison_choices'] ?? []) as $cOpt):
                                                $cId = $cOpt['id'];
                                                $isCSel = ($expState['comparison_choice'] ?? '') === $cId;
                                            ?>
                                                <label class="answer <?php echo $isCSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid <?php echo $isCSel ? '#F2B84B' : '#2B3B52'; ?>; border-radius: 6px; background: <?php echo $isCSel ? 'rgba(242,184,75,0.08)' : '#070E1B'; ?>; cursor: pointer;">
                                                    <input type="radio" name="cnm_reflection_comparison" value="<?php echo esc_attr($cId); ?>" <?php echo $isCSel ? 'checked' : ''; ?> class="cnm-accent-gold cnm-u-cursor-pointer">
                                                    <span class="cnm-text-primary cnm-fs-md"><?php echo esc_html($cOpt['label']); ?></span>
                                                </label>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>

                                    <div class="cnm-u-flex cnm-u-items-center cnm-gap-2 cnm-u-flex-wrap">
                                        <button type="button" id="cnm-btn-save-reflection" class="btn primary cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-fs-md" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?>>
                                            Save Reflection
                                        </button>
                                        <button type="button" id="cnm-btn-skip-reflection" class="btn sm cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-fs-sm cnm-bg-transparent cnm-border cnm-u-color-muted" <?php echo $isKeyPointsRevealed ? '' : 'disabled'; ?>>
                                            Skip reflection for now
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div id="cnm-explore-return-box" class="cnm-mt-3 cnm-pt-3 cnm-border-t-dashed">
                                <button type="button" id="cnm-btn-explore-return-playback" class="btn cnm-u-minh-44 cnm-min-w-touch cnm-pad-btn cnm-fs-md cnm-bg-track cnm-border cnm-text-primary cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-gap-2">
                                    <span>▶</span> Return to Lesson Playback (playback paused) &rarr;
                                </button>
                            </div>
                        </div>
                </div>
                <?php endif; ?>
