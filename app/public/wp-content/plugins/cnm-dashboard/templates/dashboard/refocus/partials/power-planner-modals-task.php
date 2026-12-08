<?php
/**
 * Partial: Power Planner Task Modals (Add/Edit Task + Move Task)
 */
if (!defined('ABSPATH')) {
    return;
}
?>
<div class="cnm-modal-backdrop cnm-u-hidden" id="addBlockModal">
    <div class="cnm-modal-dialog">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title" id="modalTitle">⚡ Add Focus Task</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeBlockModalBtn">&times;</button>
        </div>
        <form id="studyBlockForm">
            <input type="hidden" id="editingBlockId" value="">
            <input type="hidden" id="editingBlockDate" value="">
            <div class="cnm-form-grid cnm-u-grid cnm-s-gtc-1fr-1fr cnm-s-g-14px">
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockDay">Day</label>
                    <select id="blockDay" class="cnm-select" required>
                        <?php foreach ($daysOfWeek as $day): ?>
                            <option value="<?php echo esc_attr($day); ?>"><?php echo esc_html($day); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockSlot">Time Slot</label>
                    <select id="blockSlot" class="cnm-select" required>
                        <?php foreach ($timeBlocks as $bName => $bMeta): ?>
                            <option value="<?php echo esc_attr($bName); ?>"><?php echo esc_html($bName); ?> (<?php echo esc_html($bMeta['time']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockSubject">Subject</label>
                    <select id="blockSubject" class="cnm-select" required>
                        <?php foreach ($activeSubjects as $subj): ?>
                            <option value="<?php echo esc_attr($subj); ?>"><?php echo esc_html($subj); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockChapter">Chapter</label>
                    <select id="blockChapter" class="cnm-select" required><option value="">Select Chapter...</option></select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockTaskType">Task Type</label>
                    <select id="blockTaskType" class="cnm-select" required>
                        <?php foreach ($approvedTaskTypes as $tt): ?>
                            <option value="<?php echo esc_attr($tt); ?>"><?php echo esc_html($tt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockDuration">Duration (Mins)</label>
                    <select id="blockDuration" class="cnm-select" required>
                        <option value="30">30 mins</option>
                        <option value="45">45 mins</option>
                        <option value="60" selected>60 mins (1 hr)</option>
                        <option value="90">90 mins (1.5 hrs)</option>
                        <option value="120">120 mins (2 hrs)</option>
                        <option value="180">180 mins (3 hrs)</option>
                    </select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockPriority">Priority</label>
                    <select id="blockPriority" class="cnm-select"><option value="High">High</option><option value="Medium" selected>Medium</option><option value="Low">Low</option></select>
                </div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="blockStatus">Status</label>
                    <select id="blockStatus" class="cnm-select"><option value="Not Started" selected>Not Started</option><option value="In Progress">In Progress</option><option value="Completed">Completed</option></select>
                </div>
            </div>
            <div class="cnm-form-group cnm-s-mt-14px">
                <label class="cnm-form-label" for="blockNotes">Notes / Objectives</label>
                <textarea id="blockNotes" class="cnm-select cnm-u-w-full cnm-s-h-70px cnm-s-p-10px" rows="2" placeholder="e.g. Focus on solving 25 PYQ questions..."></textarea>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-5">
                <button type="button" class="cnm-btn-modal-delete cnm-u-hidden cnm-s-mr-auto cnm-s-bg-rgba-239-68-68-0p15 cnm-u-text-error cnm-s-b-1px-solid-rgba-239-68-68-0p3 cnm-s-rad-8px cnm-s-p-9px-18px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer" id="deleteBlockBtn">Delete Task</button>
                <button type="button" class="cnm-btn-modal-cancel cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-rad-8px cnm-s-p-9px-20px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer cnm-s-tr-all-0p2s-ease" id="cancelBlockModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-9px-24px cnm-s-fs-13px cnm-u-cursor-pointer cnm-s-sh-0-4px-14px-rgba-212-175-55-0p35 cnm-s-tr-all-0p2s-ease">Save Task</button>
            </div>
        </form>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="moveTaskModal">
    <div class="cnm-modal-dialog cnm-s-maxw-440px">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title cnm-u-flex cnm-u-items-center cnm-u-gap-2"><span class="cnm-s-c-primary-gold">⇄</span> Move Focus Task</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeMoveTaskModalBtn">&times;</button>
        </div>
        <div class="cnm-s-p-20px-24px">
            <p id="moveTaskChapterName" class="cnm-s-m-0-0-16px-0 cnm-s-fs-13p5px cnm-s-fw-800 cnm-s-c-primary-gold cnm-s-lh-1p3"></p>
            <input type="hidden" id="moveTaskId" value="">
            <input type="hidden" id="moveTaskFromDate" value="">
            <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
                <div class="cnm-form-group"><label class="cnm-form-label" for="moveTaskDestinationDay">Destination Day</label><select id="moveTaskDestinationDay" class="cnm-select cnm-u-w-full"></select></div>
                <div class="cnm-form-group">
                    <label class="cnm-form-label" for="moveTaskDestinationSlot">Destination Time Slot</label>
                    <select id="moveTaskDestinationSlot" class="cnm-select cnm-u-w-full">
                        <option value="Morning">Morning (6 AM – 9 AM)</option>
                        <option value="Late Morning">Late Morning (9 AM – 12 PM)</option>
                        <option value="Afternoon">Afternoon (12 PM – 3 PM)</option>
                        <option value="Evening">Evening (6 PM – 8 PM)</option>
                        <option value="Night">Night (7 PM – 10 PM)</option>
                    </select>
                </div>
                <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-s-mt-10px">
                    <button type="button" class="cnm-btn-modal-cancel cnm-s-bg-rgba-255-255-255-0p06 cnm-u-color-primary cnm-s-b-1px-solid-rgba-255-255-255-0p12 cnm-s-rad-8px cnm-s-p-8px-18px cnm-s-fs-12p5px cnm-u-font-bold cnm-u-cursor-pointer" id="cancelMoveTaskModalBtn">Cancel</button>
                    <button type="button" class="cnm-btn-modal-save cnm-s-bg-grad-135deg-gold-deep-0pct-gold-deep-100 cnm-s-c-black cnm-s-fw-900 cnm-s-b-none cnm-s-rad-8px cnm-s-p-8px-22px cnm-s-fs-12p5px cnm-u-cursor-pointer" id="confirmMoveTaskBtn">Confirm Move</button>
                </div>
            </div>
        </div>
    </div>
</div>
