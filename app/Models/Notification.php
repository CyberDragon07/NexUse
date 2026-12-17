<?php
/**
 * NexUse — Notification model.
 *
 * MVC layer: Model. Owns the `notifications` table.
 * Module owner: Member 4 (notifications and administration).
 *
 * Notification::raise() is the hook the request, review and complaint modules
 * call whenever something happens that the other party should hear about.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Mailer;
use App\Core\Model;

class Notification extends Model
{
    protected static string $table = 'notifications';
    protected static string $key   = 'notification_id';

    public const TYPES = [
        'request', 'accepted', 'rejected', 'withdrawn',
        'returned', 'review', 'complaint', 'broadcast', 'system',
        'message', 'reminder', 'listing', 'follow',
    ];

    /**
     * The kinds that also go out by email: the ones where missing it costs
     * somebody something — a request left unanswered, a return date missed.
     * Chat messages and broadcasts stay in the app, or a busy member would be
     * flooded.
     */
    public const EMAIL_TYPES = [
        'request', 'accepted', 'rejected', 'withdrawn', 'returned',
        'reminder', 'listing', 'follow', 'complaint',
    ];

    /**
     * Raise a notification for one user — and email it, for the kinds that
     * matter, unless the member has turned emails off.
     *
     * @param string $email 'auto' send now if the type is an email type ·
     *                      'queue' leave it for the scheduler (bulk sends) ·
     *                      'none' in-app only
     */
    public static function raise(
        int $userId,
        string $type,
        string $title,
        ?string $message = null,
        ?string $link = null,
        string $email = 'auto'
    ): int {
        $type = in_array($type, self::TYPES, true) ? $type : 'system';

        $id = self::create([
            'user_id' => $userId,
            'type'    => $type,
            'title'   => $title,
            'message' => $message,
            'link'    => $link,
            'is_read' => 0,
        ]);

        if ($email !== 'none' && in_array($type, self::EMAIL_TYPES, true)) {
            self::email($userId, $title, $message, $link, $email === 'queue');
        }

        return $id;
    }

    /**
     * Send (or queue) the email copy of a notification.
     */
    private static function email(int $userId, string $title, ?string $message, ?string $link, bool $queue): void
    {
        $user = Database::one(
            'SELECT name, email, status, email_notifications FROM users WHERE user_id = ?',
            [$userId]
        );

        if ($user === null || $user['status'] !== 'active' || (int) $user['email_notifications'] !== 1) {
            return;
        }

        $first = explode(' ', (string) $user['name'])[0];
        $mail  = Mailer::template(
            $title,
            array_values(array_filter([
                'Hi ' . $first . ',',
                $message,
                'You can turn these emails off under Edit profile on NexUse.',
            ])),
            $link !== null ? 'Open in NexUse' : null,
            $link !== null ? absolute_url($link) : null
        );

        $subject = $title . ' — NexUse';

        if ($queue) {
            Mailer::queue((string) $user['email'], (string) $user['name'], $subject, $mail['text'], $mail['html']);
        } else {
            Mailer::send((string) $user['email'], (string) $user['name'], $subject, $mail['text'], $mail['html']);
        }
    }

    /**
     * Tell every active administrator, in the app and by email.
     *
     * Used for the things that need a person: a report, a listing the content
     * filter held, a pattern of suspicious activity. The email is what makes it
     * reach somebody who is not sitting on the admin dashboard.
     *
     * A mail failure is logged by Mailer and does not stop the in-app alert.
     *
     * @return int how many administrators were told
     */
    public static function notifyAdmins(string $title, string $message, string $link, string $type = 'complaint'): int
    {
        $admins = Database::all(
            "SELECT user_id, name, email FROM users WHERE role = 'admin' AND status = 'active'"
        );

        $mail = Mailer::template(
            $title,
            [$message, 'Open the admin area to review it.'],
            'Review now',
            absolute_url($link)
        );

        foreach ($admins as $admin) {
            // In-app only here: the admin email below is worded for administrators.
            self::raise((int) $admin['user_id'], $type, $title, mb_substr($message, 0, 500), $link, 'none');

            Mailer::send(
                (string) $admin['email'],
                (string) $admin['name'],
                '[NexUse admin] ' . $title,
                $mail['text'],
                $mail['html']
            );
        }

        return count($admins);
    }

    /**
     * Send the same notification to many users at once — used by admin broadcast.
     *
     * @param list<int> $userIds
     */
    public static function raiseMany(array $userIds, string $type, string $title, ?string $message = null): int
    {
        $sent = 0;

        foreach ($userIds as $userId) {
            self::raise((int) $userId, $type, $title, $message);
            $sent++;
        }

        return $sent;
    }

    /**
     * A user's notifications, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function forUser(int $userId, string $filter = '', int $limit = 100): array
    {
        $where  = 'user_id = ?';
        $params = [$userId];

        if ($filter === 'unread') {
            $where .= ' AND is_read = 0';
        } elseif ($filter === 'read') {
            $where .= ' AND is_read = 1';
        }

        return Database::all(
            "SELECT * FROM notifications
             WHERE {$where}
             ORDER BY created_at DESC
             LIMIT " . (int) $limit,
            $params
        );
    }

    /**
     * The few most recent, for the header dropdown.
     *
     * @return list<array<string, mixed>>
     */
    public static function recentForUser(int $userId, int $limit = 6): array
    {
        return Database::all(
            'SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT ' . (int) $limit,
            [$userId]
        );
    }

    public static function unreadCount(int $userId): int
    {
        return self::count('user_id = ? AND is_read = 0', [$userId]);
    }

    /**
     * Mark one notification read, but only if it belongs to this user.
     */
    public static function markRead(int $notificationId, int $userId): void
    {
        Database::run(
            'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }

    public static function markUnread(int $notificationId, int $userId): void
    {
        Database::run(
            'UPDATE notifications SET is_read = 0 WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }

    /**
     * Mark every one of this user's notifications read.
     */
    public static function markAllRead(int $userId): int
    {
        return Database::run(
            'UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0',
            [$userId]
        )->rowCount();
    }

    /**
     * Delete one notification, but only if it belongs to this user.
     */
    public static function dismiss(int $notificationId, int $userId): void
    {
        Database::run(
            'DELETE FROM notifications WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }

    /**
     * Delete every notification this user has already read.
     */
    public static function clearRead(int $userId): int
    {
        return Database::run(
            'DELETE FROM notifications WHERE user_id = ? AND is_read = 1',
            [$userId]
        )->rowCount();
    }

    /**
     * Find one, but only if it belongs to this user.
     *
     * @return array<string, mixed>|null
     */
    public static function findForUser(int $notificationId, int $userId): ?array
    {
        return Database::one(
            'SELECT * FROM notifications WHERE notification_id = ? AND user_id = ?',
            [$notificationId, $userId]
        );
    }
}
