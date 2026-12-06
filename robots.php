<?php
/**
 * robots.txt — served through the front controller so the rules stay in sync
 * with core/robot_routes.php (used by /sitemap.xml and the noindex middleware).
 */
require_once __DIR__ . '/core/config.php';
require_once __DIR__ . '/core/robot_routes.php';

cms_emit_robots_txt();
