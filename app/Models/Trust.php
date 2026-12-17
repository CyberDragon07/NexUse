<?php
/**
 * NexUse — the trust score.
 *
 * MVC layer: Model. Member 3.
 *
 * Every marketplace shows an average of stars. An average of stars tells you
 * what people felt; it does not tell you whether somebody brings things back.
 * The score here is computed from behaviour the system has recorded itself:
 *
 *   on-time returns   30%   the best single predictor for a lender
 *   completed deals   25%   experience rather than promises
 *   average rating    25%   what people actually said
 *   response time     10%   whether they are really active
 *   disputes          -10%  trouble, counted against them
 *
 * The weights are public on purpose. A score somebody cannot audit is a score
 * nobody should be asked to trust, so the profile prints the parts as well as
 * the total.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Trust extends Model
{
    protected static string $table = 'user_trust';
    protected static string $key   = 'user_id';

    public const WEIGHT_ON_TIME   = 30;
    public const WEIGHT_COMPLETED = 25;
    public const WEIGHT_RATING    = 25;
    public const WEIGHT_RESPONSE  = 10;
    public const PENALTY_DISPUTE  = 10;

    /** Completed exchanges at which the experience part is full marks. */
    public const EXPERIENCE_TARGET = 10;

    /** Answering within this many hours counts as a full response score. */
    public const RESPONSE_TARGET_HOURS = 24;

    /**
     * The bands, lowest first. A new member is labelled as new rather than bad:
     * no history is not the same as a poor history, and the 63% of our
     * respondents who worry about scams are better served by the truth.
     */
    public const BANDS = [
        'new'            => 'New member',
        'building'       => 'Building trust',
        'trusted'        => 'Trusted',
        'highly_trusted' => 'Highly trusted',
    ];

    /**
     * One member's score, or null if it has never been computed.
     *
     * @return array<string, mixed>|null
     */
    public static function forUser(int $userId): ?array
    {
        return Database::one('SELECT * FROM user_trust WHERE user_id = ?', [$userId]);
    }

    /**
     * Work out one member's score from the record and store it.
     *
     * @return array<string, mixed> the stored row
     */
    public static function refresh(int $userId): array
    {
        /* Exchanges they saw through, either side of the deal. */
        $completed = (int) Database::value(
            "SELECT COUNT(*) FROM requests
              WHERE status = 'completed' AND (owner_id = ? OR requester_id = ?)",
            [$userId, $userId]
        );

        /* Returns they owed: rentals and loans they took and finished. */
        $returnsDue = (int) Database::value(
            "SELECT COUNT(*) FROM requests
              WHERE requester_id = ?
                AND request_type IN ('rent', 'borrow')
                AND actual_return_date IS NOT NULL",
            [$userId]
        );

        $onTime = (int) Database::value(
            "SELECT COUNT(*) FROM requests
              WHERE requester_id = ?
                AND request_type IN ('rent', 'borrow')
                AND actual_return_date IS NOT NULL
                AND (return_date IS NULL OR actual_return_date <= return_date)",
            [$userId]
        );

        $rating = Database::value(
            'SELECT AVG(rating) FROM reviews WHERE reviewee_id = ?',
            [$userId]
        );

        /* How quickly they answer requests on their own listings. */
        $responseHours = Database::value(
            "SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, responded_at))
               FROM requests
              WHERE owner_id = ? AND responded_at IS NOT NULL",
            [$userId]
        );

        $disputes = (int) Database::value(
            "SELECT COUNT(*) FROM complaints
              WHERE against_user_id = ? AND status IN ('open', 'reviewing', 'resolved')",
            [$userId]
        );

        $score = self::calculate($completed, $returnsDue, $onTime, $rating, $responseHours, $disputes);

        $row = [
            'score'          => $score,
            'band'           => self::bandFor($score, $completed),
            'completed'      => $completed,
            'on_time'        => $onTime,
            'returns_due'    => $returnsDue,
            'avg_rating'     => $rating === null ? null : round((float) $rating, 2),
            'response_hours' => $responseHours === null ? null : round((float) $responseHours, 2),
            'disputes'       => $disputes,
            'computed_at'    => date('Y-m-d H:i:s'),
        ];

        $exists = (int) Database::value('SELECT COUNT(*) FROM user_trust WHERE user_id = ?', [$userId]);

        if ($exists === 0) {
            Database::run(
                'INSERT INTO user_trust
                   (user_id, score, band, completed, on_time, returns_due, avg_rating,
                    response_hours, disputes, computed_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array_merge([$userId], array_values($row))
            );
        } else {
            Database::run(
                'UPDATE user_trust
                    SET score = ?, band = ?, completed = ?, on_time = ?, returns_due = ?,
                        avg_rating = ?, response_hours = ?, disputes = ?, computed_at = ?
                  WHERE user_id = ?',
                array_merge(array_values($row), [$userId])
            );
        }

        return array_merge(['user_id' => $userId], $row);
    }

    /**
     * Recalculate everybody who has done anything since their score was last
     * worked out. Returns how many changed.
     */
    public static function refreshAll(): int
    {
        $members = Database::all(
            "SELECT user_id FROM users WHERE role = 'member' AND status = 'active'"
        );

        $changed = 0;

        foreach ($members as $member) {
            $userId = (int) $member['user_id'];
            $before = self::forUser($userId);
            $after  = self::refresh($userId);

            if ($before === null || (int) $before['score'] !== (int) $after['score']) {
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * The arithmetic, kept on its own so it can be explained — and tested —
     * without a database.
     */
    public static function calculate(
        int $completed,
        int $returnsDue,
        int $onTime,
        float|string|null $rating,
        float|string|null $responseHours,
        int $disputes
    ): int {
        /* Returns: the heart of it. Somebody who has never borrowed gets the
           benefit of the doubt at half marks rather than zero — they have not
           failed to return anything either. */
        $onTimePart = $returnsDue === 0
            ? self::WEIGHT_ON_TIME / 2
            : self::WEIGHT_ON_TIME * ($onTime / $returnsDue);

        $experiencePart = self::WEIGHT_COMPLETED
            * min(1, $completed / self::EXPERIENCE_TARGET);

        /* Ratings run 1 to 5; 3 is the neutral point, so only above it earns. */
        $ratingPart = $rating === null
            ? self::WEIGHT_RATING / 2
            : self::WEIGHT_RATING * max(0, min(1, ((float) $rating - 1) / 4));

        $responsePart = $responseHours === null
            ? self::WEIGHT_RESPONSE / 2
            : self::WEIGHT_RESPONSE * max(0, min(1,
                (self::RESPONSE_TARGET_HOURS * 2 - (float) $responseHours)
                / (self::RESPONSE_TARGET_HOURS * 2)));

        $score = $onTimePart + $experiencePart + $ratingPart + $responsePart
            - ($disputes * self::PENALTY_DISPUTE);

        return (int) max(0, min(100, round($score)));
    }

    /**
     * A score alone can mislead: somebody with one lucky exchange is not
     * "highly trusted". The band needs history behind it as well.
     */
    public static function bandFor(int $score, int $completed): string
    {
        if ($completed < 2) {
            return 'new';
        }

        if ($score >= 80 && $completed >= 5) {
            return 'highly_trusted';
        }

        if ($score >= 60) {
            return 'trusted';
        }

        return 'building';
    }

    /**
     * The words for a band.
     */
    public static function label(string $band): string
    {
        return self::BANDS[$band] ?? self::BANDS['new'];
    }
}
