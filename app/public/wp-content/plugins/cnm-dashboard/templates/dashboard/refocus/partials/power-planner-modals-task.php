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
            <div class="cnm-form-grid cnm-u-grid cnm-u-x80ed41 cnm-u-x1e4e71">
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
            <div class="cnm-form-group cnm-u-xb26aec">
                <label class="cnm-form-label" for="blockNotes">Notes / Objectives</label>
                <textarea id="blockNotes" class="cnm-select cnm-u-w-full cnm-u-x53fade cnm-u-x801160" rows="2" placeholder="e.g. Focus on solving 25 PYQ questions..."></textarea>
            </div>
            <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-mt-5">
                <button type="button" class="cnm-btn-modal-delete cnm-u-hidden cnm-u-x1c1322 cnm-u-x17b4cc cnm-u-xdafa35 cnm-u-xf0c6ea cnm-u-x76ed9a cnm-u-x8f5f2e cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9" id="deleteBlockBtn">Delete Task</button>
                <button type="button" class="cnm-btn-modal-cancel cnm-u-x99cb54 cnm-u-x1a1048 cnm-u-x701142 cnm-u-x76ed9a cnm-u-x3d1ee5 cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9 cnm-u-x4e108a" id="cancelBlockModalBtn">Cancel</button>
                <button type="submit" class="cnm-btn-modal-save cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-xc27d19 cnm-u-xeefff2 cnm-u-x8410c9 cnm-u-x751816 cnm-u-x4e108a">Save Task</button>
            </div>
        </form>
    </div>
</div>

<div class="cnm-modal-backdrop cnm-u-hidden" id="moveTaskModal">
    <div class="cnm-modal-dialog cnm-u-xef634e">
        <div class="cnm-modal-header">
            <h3 class="cnm-modal-title cnm-u-flex cnm-u-items-center cnm-u-gap-2"><span class="cnm-u-x38ae72">⇄</span> Move Focus Task</h3>
            <button type="button" class="cnm-modal-close-btn" id="closeMoveTaskModalBtn">&times;</button>
        </div>
        <div class="cnm-u-xb516f2">
            <p id="moveTaskChapterName" class="cnm-u-x41f4e7 cnm-u-x309466 cnm-u-x6b1af0 cnm-u-x38ae72 cnm-u-x116212"></p>
            <input type="hidden" id="moveTaskId" value="">
            <input type="hidden" id="moveTaskFromDate" value="">
            <div class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71">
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
                <div class="cnm-modal-footer cnm-u-flex cnm-u-justify-end cnm-u-xa6798b cnm-u-x54d32d">
                    <button type="button" class="cnm-btn-modal-cancel cnm-u-x99cb54 cnm-u-x1a1048 cnm-u-x701142 cnm-u-x76ed9a cnm-u-x940887 cnm-u-xad2a2a cnm-u-font-bold cnm-u-x8410c9" id="cancelMoveTaskModalBtn">Cancel</button>
                    <button type="button" class="cnm-btn-modal-save cnm-u-x404753 cnm-u-x0d755c cnm-u-x1b959d cnm-u-x067d8a cnm-u-x76ed9a cnm-u-x9b3e78 cnm-u-xad2a2a cnm-u-x8410c9" id="confirmMoveTaskBtn">Confirm Move</button>
                </div>
            </div>
        </div>
    </div>
</div>
