<?php
/**
 * NexUse — repeated suspicious activity.
 *
 * MVC layer: Model. Owns the `user_flags` table. Member 4.
 *
 * One bad review, one report or one held listing can happen to anybody. A
 * pattern of them is worth an administrator's time. This class watches for the
 * patterns and raises a flag; it never suspends or removes anything itself.
 *
 * It runs at the moment something happens (a report is filed, a listing is
 * posted, a review is left) and again on every scheduler run, which is what
 * catches the patterns that build up slowly, like repeated late returns.
 *
 * At most one open flag per member per reason, so a member who keeps going is
 * not re-announced to the administrators every hour.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class UserFlag extends Model
{
    protected static string $table = 'user_flags';
    protected static string $key   = 'flag_id';

    /* The thresholds. Kept together so they can be read, and changed, in one place. */
    public const REPORTS_COUNT       = 3;   // different members reporting them…
    public const REPORTS_DAYS        = 30;  // …within this many days
    public const FLAGGED_COUNT       = 2;   // listings caught by the content filter…
    public const FLAGGED_DAYS        = 30;
    public const BURST_COUNT         = 8;   // listings posted…
    public const BURST_HOURS         = 24;  // …within this many hours
    public const OVERDUE_COUNT       = 2;   // rentals that went overdue…
    public const OVERDUE_DAYS        = 90;
    public const LOW_RATING_COUNT    = 3;   // reviews of 1 or 2 stars…
    public const LOW_RATING_DAYS     = 60;

    /** A listing reported by this many different members is held for review. */
    public const LISTING_REPORTS_TO_HOLD = 3;

    public const REASONS = [
        'repeated_reports' => 'Reported by several members',
        'flagged_listings' => 'Several listings caught by the content filter',
        'listing_burst'    => 'Unusually many listings in a short time',
        'repeated_overdue' => 'Repeatedly failed to return items',
        'low_ratings'      => 'Several low ratings in a short time',
    ];

    /**
     * Check one member against every rule and raise any new flags.
     *
     * @return list<array<string, mixed>> the flags raised now
     */
    public static function check(int $userId): array
    {
        $user = User::find($userId);

        if ($user === null || $user['role'] === 'admin') {
            return [];
        }

        $found = [];

        /* After an administrator looks at a pattern and clears it, only what
           happens afterwards counts towards raising it again — otherwise the
           same three reports would bring the flag straight back on the next
           scheduler run. */
        $since = self::lastResolved($userId);

        $reports = (int) Database::value(
            'SELECT COUNT(DISTINCT complainant_id) FROM complaints
              WHERE against_user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                AND created_at > ?',
            [$userId, self::REPORTS_DAYS, $since['repeated_reports']]
        );
        if ($reports >= self::REPORTS_COUNT) {
            $found['repeated_reports'] = $reports . ' different members reported them in the last '
                . self::REPORTS_DAYS . ' days.';
        }

        $flagged = (int) Database::value(
            'SELECT COUNT(*) FROM listings
              WHERE user_id = ? AND flagged_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                AND flagged_at > ?',
            [$userId, self::FLAGGED_DAYS, $since['flagged_listings']]
        );
        if ($flagged >= self::FLAGGED_COUNT) {
            $found['flagged_listings'] = $flagged . ' of their listings were flagged or held by the content filter in the last '
                . self::FLAGGED_DAYS . ' days.';
        }

        $burst = (int) Database::value(
            'SELECT COUNT(*) FROM listings
              WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? HOUR)
                AND created_at > ?',
            [$userId, self::BURST_HOURS, $since['listing_burst']]
        );
        if ($burst >= self::BURST_COUNT) {
            $found['listing_burst'] = $burst . ' listings posted in the last ' . self::BURST_HOURS . ' hours.';
        }

        /* Every rental that went overdue counts, whether or not it was later
           brought back — repeatedly late is the pattern, not only never. */
        $overdue = (int) Database::value(
            "SELECT COUNT(*) FROM requests
              WHERE requester_id = ? AND overdue_at IS NOT NULL
                AND overdue_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                AND overdue_at > ?",
            [$userId, self::OVERDUE_DAYS, $since['repeated_overdue']]
        );
        if ($overdue >= self::OVERDUE_COUNT) {
            $found['repeated_overdue'] = $overdue . ' rentals or loans went overdue in the last '
                . self::OVERDUE_DAYS . ' days.';
        }

        $low = (int) Database::value(
            'SELECT COUNT(*) FROM reviews
              WHERE reviewee_id = ? AND rating <= 2 AND created_at > DATE_SUB(NOW(), INTERVAL ? DAY)
                AND created_at > ?',
            [$userId, self::LOW_RATING_DAYS, $since['low_ratings']]
        );
        if ($low >= self::LOW_RATING_COUNT) {
            $found['low_ratings'] = $low . ' reviews of 1 or 2 stars in the last ' . self::LOW_RATING_DAYS . ' days.';
        }

        $raised = [];

        foreach ($found as $reason => $detail) {
            if (self::exists("user_id = ? AND reason = ? AND status = 'open'", [$userId, $reason])) {
                continue;
            }

            $flagId = self::create([
                'user_id' => $userId,
                'reason'  => $reason,
                'detail'  => $detail,
                'status'  => 'open',
            ]);

            Notification::notifyAdmins(
                'Suspicious activity: ' . $user['name'],
                self::REASONS[$reason] . '. ' . $detail,
                '/admin/moderation?tab=members'
            );

            $raised[] = ['flag_id' => $flagId, 'user_id' => $userId, 'reason' => $reason, 'detail' => $detail];
        }

        return $raised;
    }

    /**
     * When each reason was last dealt with for this member — or the distant
     * past, for a reason never raised.
     *
     * @return array<string, string>
     */
    private static function lastResolved(int $userId): array
    {
        $since = array_fill_keys(array_keys(self::REASONS), '1970-01-01 00:00:00');

        foreach (Database::all(
            "SELECT reason, MAX(resolved_at) AS last FROM user_flags
              WHERE user_id = ? AND status <> 'open' AND resolved_at IS NOT NULL
              GROUP BY reason",
            [$userId]
        ) as $row) {
            $since[(string) $row['reason']] = (string) $row['last'];
        }

        return $since;
    }

    /**
     * Check every active member. Used by the scheduler.
     *
     * @return list<array<string, mixed>>
     */
    public static function checkAll(): array
    {
        $raised = [];

        foreach (Database::all("SELECT user_id FROM users WHERE role = 'member' AND status = 'active'") as $row) {
            $raised = array_merge($raised, self::check((int) $row['user_id']));
        }

        return $raised;
    }

    /**
     * Open flags with the member's name, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function queue(string $status = 'open'): array
    {
        return Database::all(
            'SELECT f.*, u.name AS user_name, u.email AS user_email, u.status AS user_status
             FROM user_flags f
             JOIN users u ON u.user_id = f.user_id
             WHERE f.status = ?
             ORDER BY f.created_at DESC
             LIMIT 100',
            [$status]
        );
    }

    public static function openCount(): int
    {
        return self::count("status = 'open'");
    }

    public static function label(string $reason): string
    {
        return self::REASONS[$reason] ?? ucfirst(str_replace('_', ' ', $reason));
    }
}
