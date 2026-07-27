<?php
/**
 * Force Set Admin Password
 */
require_once 'wp-load.php';

// Prevent unauthorized external access
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
if ($ip !== '127.0.0.1' && $ip !== '::1' && $ip !== '') {
    wp_die('Unauthorized local access only.');
}

wp_set_password('adminpassword123', 1);
echo "Admin password set to adminpassword123 successfully.";
