<?php
/**
 * announcements table helper.
 *
 * The announcements table differs between deployments:
 *   - Admin-created builds:  created_by, publish_at, target_audience, priority, content
 *   - Legacy faculty builds: audience, expiry_date, added_by, message
 *
 * Every parent/staff bulletin screen should build its query through this helper so a
 * missing column can never produce "Unknown column ... in 'where clause'".
 */

require_once __DIR__ . '/Database.php';

/**
 * Returns a SQL expression for the "who is this notice for" filter, or null when the
 * table has no audience-style column at all (in which case everything is visible).
 *
 * @param Database $db
 * @param array    $forParent  Audience values that target parents.
 * @return string|null
 */
function announcements_audience_sql(Database $db, array $forParent = ['All', 'Parents', 'All Parents', 'All Students & Parents', 'Everyone', 'General'])
{
    // Most preferred first.
    $candidates = ['target_role', 'target_audience', 'audience'];
    foreach ($candidates as $col) {
        if (!$db->hasColumn('announcements', $col)) {
            continue;
        }
        $quoted = array_map(function ($v) {
            return "'" . str_replace("'", "''", $v) . "'";
        }, $forParent);
        return "a.`$col` IN (" . implode(', ', $quoted) . ")";
    }
    return null;
}

/**
 * Returns a SQL expression for "not expired yet", or null when the table has no
 * expiry-style column.
 *
 * @param Database $db
 * @return string|null
 */
function announcements_expiry_sql(Database $db)
{
    if ($db->hasColumn('announcements', 'expiry_date')) {
        return "(a.expiry_date IS NULL OR a.expiry_date >= CURDATE())";
    }
    return null;
}

/**
 * Returns a SQL expression for ordering newest first.
 *
 * @param Database $db
 * @return string
 */
function announcements_order_sql(Database $db)
{
    if ($db->hasColumn('announcements', 'publish_at')) {
        return "a.publish_at IS NULL, a.publish_at DESC, a.id DESC";
    }
    if ($db->hasColumn('announcements', 'created_at')) {
        return "a.created_at DESC, a.id DESC";
    }
    return "a.id DESC";
}

/**
 * Returns the body column name (content or message).
 *
 * @param Database $db
 * @return string
 */
function announcements_body_column(Database $db)
{
    foreach (['content', 'message', 'body'] as $col) {
        if ($db->hasColumn('announcements', $col)) {
            return $col;
        }
    }
    return 'content';
}

/**
 * Builds the WHERE clause (without the WHERE keyword) for notices visible to a
 * parent login, plus the bound parameters.
 *
 * @param Database $db
 * @return array{0: string, 1: array}
 */
function announcements_parent_where(Database $db)
{
    $parts = [];
    $params = [];

    $audience = announcements_audience_sql($db);
    if ($audience !== null) {
        $parts[] = $audience;
    }

    $expiry = announcements_expiry_sql($db);
    if ($expiry !== null) {
        $parts[] = $expiry;
    }

    if ($db->hasColumn('announcements', 'status')) {
        $parts[] = "a.status = 'Published'";
    }

    return [empty($parts) ? '1=1' : implode(' AND ', $parts), $params];
}

/**
 * Builds the WHERE clause (without the WHERE keyword) for notices visible to a
 * student login, plus the bound parameters.
 *
 * Students see notices addressed to them and to the whole school.
 *
 * @param Database $db
 * @return array{0: string, 1: array}
 */
function announcements_student_where(Database $db)
{
    $parts = [];
    $params = [];

    $audience = announcements_audience_sql($db, [
        'General', 'All', 'Everyone', 'Student', 'Students', 'All Students', 'All Students & Parents',
    ]);
    if ($audience !== null) {
        $parts[] = $audience;
    }

    $expiry = announcements_expiry_sql($db);
    if ($expiry !== null) {
        $parts[] = $expiry;
    }

    if ($db->hasColumn('announcements', 'status')) {
        $parts[] = "a.status = 'Published'";
    }

    return [empty($parts) ? '1=1' : implode(' AND ', $parts), $params];
}
