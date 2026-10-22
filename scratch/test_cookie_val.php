<?php
require_once 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-load.php';
$userId = 96;
$cookie = wp_generate_auth_cookie($userId, time() + 3600, 'logged_in');
echo "LOGGED_IN_COOKIE constant: " . LOGGED_IN_COOKIE . "\n";
echo "Cookie value: " . $cookie . "\n";
$_COOKIE[LOGGED_IN_COOKIE] = $cookie;
$validId = wp_validate_auth_cookie($cookie, 'logged_in');
echo "Validated user ID: " . var_export($validId, true) . "\n";
