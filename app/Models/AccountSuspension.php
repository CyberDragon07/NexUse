<?php
/**
 * NexUse — temporary account deactivation.
 *
 * MVC layer: Model. Owns the `account_suspensions` table and the
 * users.status / users.suspended_until pair it keeps in step.
 *
 * Administrators do not edit or delete members. When a member faces a
 * complaint, an administrator can deactivate the account for a set time (or
 * until lifted). Nothing is deleted: the account, its listings, requests,
 * reviews and messages all stay, and come back as they were when it ends.
 *
 * While an account is deactivated
 *   - it cannot sign in, and any open session ends on the next page load;
 *   - its listings drop out of Browse, search, the home page and profiles;
 *   - nobody can send it a request or a message;
 *   - its pending requests (either side) are closed and the other member told;
 *   - accepted requests stay, and the other member is told to get in touch
 *     with the administrator if the hand-over is in doubt.
 *
 * It ends when an administrator lifts it, or when the scheduler finds
 * ends_at has passed (TaskRunner::endSuspensions).
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Mailer;
use App\Core\Model;

class AccountSuspension extends Model
{
    protected static string $table = 'account_suspensions';
    protected static string $key   = 'suspension_id';

    /** The lengths offered on the form, in days. 0 = until an administrator lifts it. */
    public const DURATIONS = [3 => '3 days', 7 => '1 week', 14 => '2 weeks', 30 => '30 days', 90 => '90 days', 0 => 'Until I lift it'];

    /** A complaint in one of these states can support a deactivation. */
    public const SUPPORTING_STATUSES = ['open', 'reviewing', 'resolved'];

    /**
     * The deactivation in force for a member, if any.
     *
     * @return array<string, mixed>|null
     */
    public static function current(int $userId): ?array
    {
        return Database::one(
            'SELECT s.*, a.name AS admin_name, c.subject AS complaint_subject
             FROM account_suspensions s
             LEFT JOIN users a ON a.user_id = s.admin_id
             LEFT JOIN complaints c ON c.complaint_id = s.complaint_id
             WHERE s.user_id = ? AND s.lifted_at IS NULL
             ORDER BY s.starts_at DESC
             LIMIT 1',
            [$userId]
        );
    }

    /**
     * Every deactivation a member has had, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function history(int $userId): array
    {
        return Database::all(
            'SELECT s.*, a.name AS admin_name, lb.name AS lifted_by_name, c.subject AS complaint_subject
             FROM account_suspensions s
             LEFT JOIN users a  ON a.user_id  = s.admin_id
             LEFT JOIN users lb ON lb.user_id = s.lifted_by
             LEFT JOIN complaints c ON c.complaint_id = s.complaint_id
             WHERE s.user_id = ?
             ORDER BY s.starts_at DESC',
            [$userId]
        );
    }

    /**
     * Complaints that concern this member: made against them, or about one
     * of their listings.
     *
     * @return list<array<string, mixed>>
     */
    public static function complaintsAgainst(int $userId): array
    {
        return Database::all(
            'SELECT c.*, complainant.name AS complainant_name, l.title AS listing_title
             FROM complaints c
             JOIN users complainant ON complainant.user_id = c.complainant_id
             LEFT JOIN listings l ON l.listing_id = c.listing_id
             WHERE c.against_user_id = ? OR l.user_id = ?
             ORDER BY c.created_at DESC',
            [$userId, $userId]
        );
    }

    /**
     * Can this complaint support deactivating this member?
     */
    public static function complaintSupports(int $complaintId, int $userId): bool
    {
        foreach (self::complaintsAgainst($userId) as $complaint) {
            if ((int) $complaint['complaint_id'] === $complaintId) {
                return in_array($complaint['status'], self::SUPPORTING_STATUSES, true);
            }
        }

        return false;
    }

    /**
     * Deactivate an account. The caller has already checked the admin, the
     * target and the complaint.
     *
     * @param int $days 0 = until an administrator lifts it
     */
    public static function deactivate(int $userId, int $adminId, int $complaintId, string $reason, int $days): int
    {
        $endsAt = $days > 0 ? date('Y-m-d H:i:s', strtotime('+' . $days . ' days')) : null;

        Database::begin();

        try {
            $id = self::create([
                'user_id'      => $userId,
                'admin_id'     => $adminId,
                'complaint_id' => $complaintId,
                'reason'       => mb_substr($reason, 0, 500),
                'starts_at'    => date('Y-m-d H:i:s'),
                'ends_at'      => $endsAt,
            ]);

            User::update($userId, ['status' => 'suspended', 'suspended_until' => $endsAt]);

            // The complaint is being acted on.
            Database::run(
                "UPDATE complaints SET status = 'reviewing' WHERE complaint_id = ? AND status = 'open'",
                [$complaintId]
            );

            // Any open suspicious-activity flags are settled by this decision.
            Database::run(
                "UPDATE user_flags SET status = 'actioned', admin_note = ?, resolved_at = NOW()
                  WHERE user_id = ? AND status = 'open'",
                ['Account deactivated: ' . mb_substr($reason, 0, 400), $userId]
            );

            $closed = self::closePendingRequests($userId);

            Database::commit();
        } catch (\Throwable $e) {
            Database::rollBack();
            throw $e;
        }

        self::tellCounterparts($userId, $closed);
        self::emailMember($userId, $reason, $endsAt);

        return $id;
    }

    /**
     * End a deactivation: by an administrator ($adminId set) or by the
     * scheduler when its time is up ($adminId null).
     */
    public static function reactivate(int $userId, ?int $adminId, string $note): void
    {
        Database::run(
            'UPDATE account_suspensions SET lifted_at = NOW(), lifted_by = ?, lift_note = ?
              WHERE user_id = ? AND lifted_at IS NULL',
            [$adminId, mb_substr($note, 0, 500), $userId]
        );

        User::update($userId, ['status' => 'active', 'suspended_until' => null]);

        Notification::raise(
            $userId,
            'system',
            'Your account is active again',
            'You can sign in and use NexUse again. Your listings are visible to other members once more.',
            '/dashboard'
        );
    }

    /**
     * Deactivations whose end date has passed.
     *
     * @return list<array<string, mixed>>
     */
    public static function due(): array
    {
        return Database::all(
            'SELECT s.suspension_id, s.user_id, u.name
             FROM account_suspensions s
             JOIN users u ON u.user_id = s.user_id
             WHERE s.lifted_at IS NULL AND s.ends_at IS NOT NULL AND s.ends_at <= NOW()'
        );
    }

    /**
     * Close the pending requests the member is part of, on either side.
     *
     * @return list<array<string, mixed>> the requests closed, and the accepted ones left standing
     */
    private static function closePendingRequests(int $userId): array
    {
        $rows = Database::all(
            "SELECT r.request_id, r.status, r.owner_id, r.requester_id, l.title AS listing_title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE (r.owner_id = ? OR r.requester_id = ?) AND r.status IN ('pending', 'accepted')",
            [$userId, $userId]
        );

        Database::run(
            "UPDATE requests SET status = 'cancelled', owner_note = ?
              WHERE (owner_id = ? OR requester_id = ?) AND status = 'pending'",
            ['Closed because a member\'s account was temporarily deactivated.', $userId, $userId]
        );

        return $rows;
    }

    /**
     * Tell the other member on each request what happened.
     *
     * @param list<array<string, mixed>> $rows
     */
    private static function tellCounterparts(int $userId, array $rows): void
    {
        foreach ($rows as $row) {
            $other = (int) $row['owner_id'] === $userId ? (int) $row['requester_id'] : (int) $row['owner_id'];

            if ($row['status'] === 'pending') {
                Notification::raise(
                    $other,
                    'request',
                    'A request was closed',
                    'The request for "' . $row['listing_title'] . '" was closed because the other member\'s account is temporarily deactivated.',
                    '/requests/' . (int) $row['request_id']
                );
            } else {
                Notification::raise(
                    $other,
                    'request',
                    'The other member\'s account is deactivated',
                    'Your accepted request for "' . $row['listing_title'] . '" still stands, but the other member cannot sign in for now. '
                    . 'If the hand-over or return is in doubt, report it so an administrator can help.',
                    '/requests/' . (int) $row['request_id']
                );
            }
        }
    }

    /**
     * Email the member directly. Notification::raise() would not reach them:
     * it skips accounts that are not active, and they cannot sign in to see
     * an in-app message.
     */
    private static function emailMember(int $userId, string $reason, ?string $endsAt): void
    {
        $user = User::find($userId);

        if ($user === null) {
            return;
        }

        $mail = Mailer::template(
            'Your NexUse account is temporarily deactivated',
            [
                'Hi ' . explode(' ', (string) $user['name'])[0] . ',',
                'An administrator has deactivated your account after a complaint. Reason: ' . $reason,
                $endsAt !== null
                    ? 'It will be active again on ' . date('j M Y, g:i a', (int) strtotime($endsAt)) . '. Nothing has been deleted.'
                    : 'It stays deactivated until an administrator lifts it. Nothing has been deleted.',
                'Until then you cannot sign in, and your listings are hidden. If you think this is a mistake, reply to this email.',
            ]
        );

        Mailer::send((string) $user['email'], (string) $user['name'],
            'Your account is temporarily deactivated — NexUse', $mail['text'], $mail['html']);
    }
}
