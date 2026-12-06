<?php
/**
 * Announcements — Delete broadcast
 * Canonical path: /manage/announcements/delete/{id}
 * Legacy (301):   /manage/announcements/delete?id=5
 *
 * Uses POST when available (CSRF-safe when a token is posted); a plain GET link
 * still works for existing tables so no button is left dead.
 */
require_once __DIR__ . '/../../core/functions.php';
require_once __DIR__ . '/../../core/Database.php';

confirmAdminLogin();

$db = new Database();

adminRouteCanonicalize('delete.php', ['id']);
$announcementId = adminRouteIdentifier('delete.php', ['id']);

if ($announcementId === '' || !ctype_digit((string) $announcementId)) {
    redirect('/manage/announcements', 'Broadcast reference missing.', 'error');
}
$announcementId = (int) $announcementId;

$db->query("SELECT id, title FROM announcements WHERE id = :id LIMIT 1");
$db->bind(':id', $announcementId);
$announcement = $db->single();

if (!$announcement) {
    redirect('/manage/announcements', 'Announcement not found.', 'error');
}

// Remove dependent engagement rows first (best effort — table may not exist).
try {
    $db->query("DELETE FROM announcement_engagement WHERE announcement_id = :id");
    $db->bind(':id', $announcementId);
    $db->execute();
} catch (Throwable $e) {
    // Engagement table is optional in some deployments.
}

$db->query("DELETE FROM announcements WHERE id = :id");
$db->bind(':id', $announcementId);

if ($db->execute()) {
    logActivity('admin', $_SESSION['admin_id'] ?? 0, "Deleted announcement #{$announcementId}: {$announcement->title}");
    setFlashAndReload('Broadcast removed from all channels.', 'success', '/manage/announcements');
}

setFlashAndReload('Could not delete this broadcast. Please try again.', 'error', '/manage/announcements');
