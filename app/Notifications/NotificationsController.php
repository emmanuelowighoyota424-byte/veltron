<?php
declare(strict_types=1);

namespace Veltron\Notifications;

use PDO;
use Throwable;
use Veltron\Security\Csrf;

final class NotificationsController
{
    public function __construct(private readonly PDO $db) {}

    public function handle(string $method): bool
    {
        if (empty($_SESSION['user_id'])) $this->redirect('/login');
        $userId = (int) $_SESSION['user_id'];
        $session = $this->db->prepare('SELECT id FROM user_sessions WHERE id=? AND user_id=? AND revoked_at IS NULL AND expires_at>UTC_TIMESTAMP() LIMIT 1');
        $session->execute([hash('sha256', session_id()), $userId]);
        if (!$session->fetchColumn()) { $_SESSION = []; session_destroy(); $this->redirect('/login'); }
        $user = $this->db->prepare("SELECT id FROM users WHERE id=? AND status='active' AND email_verified_at IS NOT NULL LIMIT 1");
        $user->execute([$userId]);
        if (!$user->fetchColumn()) $this->redirect('/login');

        if ($method === 'POST') {
            if (!Csrf::verify($_POST['_csrf'] ?? null)) {
                http_response_code(419);
                $this->show($userId, 'Your session expired. Refresh and try again.');
                return true;
            }
            $action = (string) ($_POST['action'] ?? '');
            if ($action === 'read_one') return $this->markOneRead($userId);
            if ($action === 'read_all') return $this->markAllRead($userId);
            $this->show($userId, 'Choose a valid notification action.');
            return true;
        }
        $this->show($userId);
        return true;
    }

    private function markOneRead(int $userId): bool
    {
        $id = filter_var($_POST['notification_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || $id < 1) { $this->show($userId, 'Choose a valid notification.'); return true; }
        $q = $this->db->prepare("UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE id=? AND user_id=? AND channel='in_app' AND read_at IS NULL");
        $q->execute([(int) $id, $userId]);
        $this->redirect('/notifications');
    }

    private function markAllRead(int $userId): bool
    {
        $q = $this->db->prepare("UPDATE notifications SET read_at=UTC_TIMESTAMP() WHERE user_id=? AND channel='in_app' AND read_at IS NULL");
        $q->execute([$userId]);
        $this->redirect('/notifications');
    }

    private function show(int $userId, string $error = ''): void
    {
        $count = $this->db->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND channel='in_app' AND read_at IS NULL");
        $count->execute([$userId]);
        $unread = (int) $count->fetchColumn();

        $q = $this->db->prepare("SELECT id,event_type,title,body,read_at,created_at FROM notifications WHERE user_id=? AND channel='in_app' ORDER BY created_at DESC,id DESC LIMIT 100");
        $q->execute([$userId]);
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $items = '';
        foreach ($rows as $row) {
            $isUnread = $row['read_at'] === null;
            $items .= '<article class="notification-item'.($isUnread ? ' notification-unread' : '').'"><div class="notification-heading"><div><span class="section-kicker">'.$this->e(str_replace('_', ' ', (string) $row['event_type'])).'</span><h3>'.$this->e((string) $row['title']).'</h3></div><span class="workspace-status">'.($isUnread ? 'Unread' : 'Read').'</span></div><p>'.$this->e((string) $row['body']).'</p><small>'.$this->e(date('M j, Y · H:i', strtotime((string) $row['created_at']))).'</small>';
            if ($isUnread) {
                $items .= '<form method="post" class="notification-action">'.Csrf::field().'<input type="hidden" name="action" value="read_one"><input type="hidden" name="notification_id" value="'.(int) $row['id'].'"><button class="workspace-signout" type="submit">Mark as read</button></form>';
            }
            $items .= '</article>';
        }
        if ($items === '') $items = '<div class="finance-empty">You have no in-app notifications yet.</div>';

        $bulk = $unread > 0 ? '<form method="post">'.Csrf::field().'<input type="hidden" name="action" value="read_all"><button class="workspace-signout" type="submit">Mark all as read</button></form>' : '';
        $body = '<div class="finance-header"><div><span class="section-kicker">VELTRON · ACCOUNT ACTIVITY</span><h1>Notifications</h1><p>'.$unread.' unread · Showing up to 100 recent in-app notifications.</p></div><a class="finance-back" href="/dashboard">← Dashboard</a></div>'.($error !== '' ? '<p class="finance-error">'.$this->e($error).'</p>' : '').'<section class="finance-panel"><div class="finance-panel-heading"><div><span class="section-kicker">YOUR INBOX</span><h2>Recent updates</h2></div>'.$bulk.'</div></section><div class="notification-list">'.$items.'</div><p class="workspace-footnote">This inbox displays in-app notification records only. Event producers and email/Telegram delivery are not yet enabled.</p>';
        $this->render($body);
    }

    private function e(string $value): string { return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
    private function render(string $body): void
    {
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Notifications · Veltron Digital</title><link rel="stylesheet" href="/assets/css/app.css"></head><body class="workspace-body"><nav class="workspace-nav"><a class="brand" href="/"><span class="brand-mark">V<span>.</span></span><span class="brand-name">VELTRON<span>DIGITAL</span></span></a><a href="/dashboard">Dashboard</a></nav><main class="workspace-main">'.$body.'</main><footer class="workspace-footer">© '.gmdate('Y').' Veltron Digital</footer></body></html>';
    }
    private function redirect(string $path): never { header('Location: '.$path, true, 303); exit; }
}
