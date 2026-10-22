<?php
require_once __DIR__ . '/../app/public/wp-load.php';

$userId = 96;
$manager = WP_Session_Tokens::get_instance($userId);
$token = $manager->create(time() + 3600);
$cookie = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in', $token);

// Set the global cookie in CLI so wp_parse_auth_cookie picks up the token!
$_COOKIE[LOGGED_IN_COOKIE] = $cookie;
wp_set_current_user($userId);
$nonce = wp_create_nonce('wp_rest');

$ch = curl_init('http://cnm-student-dashboard.local/wp-json/cnm-dashboard/v1/courses/catalogue');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_COOKIE, LOGGED_IN_COOKIE . '=' . $cookie);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['X-WP-Nonce: ' . $nonce]);
$body = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "STATUS: {$code}\n";
echo "BODY: " . substr($body, 0, 100) . "\n";
