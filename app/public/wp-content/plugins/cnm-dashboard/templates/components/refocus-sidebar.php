<?php
/**
 * Shared Component: Canonical REFOCUS Program Navigation Sidebar Adapter
 *
 * Delegates directly to the unified `templates/components/sidebar.php` model
 * so all REFOCUS SSR pages share one unified navigation architecture,
 * mobile bottom tab bar, visible /logout, and Ctrl+K palette.
 *
 * @var string|null              $activeKey       Active tool key
 * @var int|null                 $studentId       Student ID
 * @var bool|null                $isParentView    Whether viewed by a linked parent
 * @var string|null              $studentInitials Two-letter student initials
 * @var array<string,mixed>|null $navigation      Optional navigation array
 */

if (!defined('ABSPATH')) {
    exit;
}

$context = 'refocus';
$active_target = !empty($activeKey) ? (string) $activeKey : 'overview';
$studentId = isset($studentId) ? (int) $studentId : (int) get_current_user_id();
$isParentView = !empty($isParentView);
$studentInitials = !empty($studentInitials) ? (string) $studentInitials : null;
$navigation = isset($navigation) && is_array($navigation) ? $navigation : null;

require __DIR__ . '/sidebar.php';
