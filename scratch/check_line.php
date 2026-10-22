<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
$userId = 96;
$cookie = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in');
$cookieHeader = LOGGED_IN_COOKIE . '=' . $cookie;

$url = 'http://cnm-student-dashboard.local/dashboard';
$opts = ['http' => ['header' => "Cookie: {$cookieHeader}\r\n"]];
$ctx = stream_context_create($opts);
$html = @file_get_contents($url, false, $ctx);
$lines = explode("\n", $html);
for ($i = 34815; $i < min(count($lines), 34914); $i++) {
    echo ($i + 1) . ": " . $lines[$i] . "\n";
}
