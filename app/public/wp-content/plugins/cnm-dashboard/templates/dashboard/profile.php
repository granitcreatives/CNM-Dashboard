<?php
/**
 * Standalone Student Profile & Account Hub View (`/dashboard/profile` & `/dashboard/account`)
 * Rendered inside `layouts/student-shell.php`.
 */
if (!defined('ABSPATH')) {
    exit;
}

echo cnm_view('components/profile-account-hub', [
    'dto'       => $dto ?? null,
    'studentId' => (int) ($studentId ?? ($dto->studentId ?? get_current_user_id())),
]);
