<?php
// Mini-CLI: php cli.php <code-file>
$_SERVER['HTTP_HOST']='localhost:8080'; $_SERVER['REQUEST_URI']='/';
define('WP_ADMIN', true);
require '/home/claude/wp/site/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
require_once ABSPATH.'wp-admin/includes/admin.php';
wp_set_current_user(1);
include $argv[1];
