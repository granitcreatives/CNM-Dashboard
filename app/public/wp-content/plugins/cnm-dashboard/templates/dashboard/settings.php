<?php
/**
 * Standalone Student Settings View (`/dashboard/settings`)
 * Rendered inside `layouts/student-shell.php`.
 */
if (!defined('ABSPATH')) {
    exit;
}

echo cnm_view('components/settings-hub', [
    'dto'       => $dto ?? null,
    'studentId' => (int) ($studentId ?? ($dto->studentId ?? get_current_user_id())),
]);
