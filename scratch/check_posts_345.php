<?php
require_once __DIR__ . '/../app/public/wp-load.php';
global $wpdb;
$posts = $wpdb->get_results("SELECT ID, post_title, post_author FROM {$wpdb->posts} WHERE post_author IN (3, 4, 5)", ARRAY_A);
echo "Posts by 3, 4, 5:\n";
print_r($posts);
