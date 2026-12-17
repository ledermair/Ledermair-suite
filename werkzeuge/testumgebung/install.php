<?php
define('WP_INSTALLING', true);
$_SERVER['HTTP_HOST']='localhost:8080'; $_SERVER['REQUEST_URI']='/';
require '/home/claude/wp/site/wp-load.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
$r = wp_install('Ledermair Test','admin','admin@example.com',true,'','admin12345');
update_option('siteurl','http://localhost:8080'); update_option('home','http://localhost:8080');
echo "ok ", json_encode(array_keys($r)), "\n";
