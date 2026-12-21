<?php
/** Marks one notification read, then opens its page (internal links only). */
require __DIR__ . '/_init.php';
$auth->require();
$s = $db->prepare('SELECT link FROM notifications WHERE id = ? AND user_id = ?');
$s->execute([(int) ($_GET['id'] ?? 0), $auth->id()]);
$link = $s->fetchColumn();
$db->prepare('UPDATE notifications SET read_at = NOW() WHERE id = ? AND user_id = ? AND read_at IS NULL')->execute([(int) ($_GET['id'] ?? 0), $auth->id()]);
redirect(NotificationService::safeLink($link === false ? null : $link));
