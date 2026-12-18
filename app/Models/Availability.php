<?php
/**
 * NexUse — the rental availability calendar.
 *
 * MVC layer: Model. Owns `listing_availability`. Member 2.
 *
 * Two things decide whether a rental or loan can be had on given dates:
 *
 *   1. What the owner offers — the periods in `listing_availability`. A
 *      listing with no periods is offered on any date from today.
 *   2. What is already promised — accepted requests. An accepted request IS
 *      the reservation: there is no separate booking table to fall out of step
 *      with it. When the request is completed, withdrawn or cancelled it stops
 *      counting, so the dates free up by themselves.
 *
 * Pending requests never block anybody. Several people may ask for the same
 * week; the owner chooses, and the moment one is accepted the others can no
 * longer be accepted for those dates.
 *
 * Dates are inclusive at both ends: a camera out 5–8 January is not free on
 * the 8th, because that is the day it comes back.
 *
 * Periods are merged when they are added, so "inside one period" and "inside
 * the periods put together" always mean the same thing — which lets Browse
 * filter by dates in a single query.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Availability extends Model
{
    protected static string $table = 'listing_availability';
    protected static string $key   = 'period_id';

    /** The longest single rental or loan, in days. */
    public const MAX_DAYS = 180;

    /** How far ahead an owner may offer dates, in days. */
    public const MAX_AHEAD_DAYS = 365;

    /**
     * The owner's periods that have not ended, earliest first.
     *
     * @return list<array<string, mixed>>
     */
    public static function periods(int $listingId): array
    {
        return Database::all(
            'SELECT * FROM listing_availability
             WHERE listing_id = ? AND end_date >= CURDATE()
             ORDER BY start_date ASC',
            [$listingId]
        );
    }

    /**
     * Accepted requests that have not ended: the dates already promised.
     *
     * @return list<array<string, mixed>>
     */
    public static function bookings(int $listingId, ?int $excludeRequestId = null): array
    {
        return Database::all(
            "SELECT request_id, requester_id, start_date, return_date
             FROM requests
             WHERE listing_id = ? AND status = 'accepted'
               AND start_date IS NOT NULL AND return_date IS NOT NULL
               AND return_date >= CURDATE()
               AND request_id <> ?
             ORDER BY start_date ASC",
            [$listingId, $excludeRequestId ?? 0]
        );
    }

    /**
     * Can this listing be had from $start to $end?
     *
     * @return array{ok: bool, reason: string, conflicts: list<array{start: string, end: string}>}
     */
    public static function check(int $listingId, string $start, string $end, ?int $excludeRequestId = null): array
    {
        $fail = static fn (string $reason, array $conflicts = []): array =>
            ['ok' => false, 'reason' => $reason, 'conflicts' => $conflicts];

        if (!self::isDate($start) || !self::isDate($end)) {
            return $fail('Choose a start date and a return date.');
        }

        if ($start < date('Y-m-d')) {
            return $fail('The start date has already passed.');
        }

        if ($end < $start) {
            return $fail('The return date must be on or after the start date.');
        }

        $days = days_between($start, $end) + 1;

        if ($days > self::MAX_DAYS) {
            return $fail('The longest period you can ask for is ' . self::MAX_DAYS . ' days.');
        }

        /* 1. Inside what the owner offers? */
        $periods = self::periods($listingId);

        if (!empty($periods)) {
            $inside = false;

            foreach ($periods as $period) {
                if ($start >= $period['start_date'] && $end <= $period['end_date']) {
                    $inside = true;
                    break;
                }
            }

            if (!$inside) {
                return $fail('The owner does not offer it for all of those dates. Available: '
                    . self::describePeriods($periods) . '.');
            }
        }

        /* 2. Clear of every accepted booking? */
        $conflicts = [];

        foreach (self::bookings($listingId, $excludeRequestId) as $booking) {
            if ($booking['start_date'] <= $end && $booking['return_date'] >= $start) {
                $conflicts[] = ['start' => (string) $booking['start_date'], 'end' => (string) $booking['return_date']];
            }
        }

        if (!empty($conflicts)) {
            $taken = array_map(
                static fn (array $c): string => short_date($c['start']) . ' – ' . short_date($c['end']),
                $conflicts
            );

            return $fail('Already booked ' . implode(', ', $taken) . '. Choose dates outside that.', $conflicts);
        }

        return ['ok' => true, 'reason' => 'Available for ' . $days . ' day' . ($days === 1 ? '' : 's') . '.', 'conflicts' => []];
    }

    /**
     * Add a period, merging it with any it overlaps or touches.
     *
     * @return string|null an error, or null when it was added
     */
    public static function addPeriod(int $listingId, string $start, string $end): ?string
    {
        if (!self::isDate($start) || !self::isDate($end)) {
            return 'Choose both dates.';
        }

        if ($end < $start) {
            return 'The end date must be on or after the start date.';
        }

        if ($end < date('Y-m-d')) {
            return 'That period is already over.';
        }

        if ($start > date('Y-m-d', strtotime('+' . self::MAX_AHEAD_DAYS . ' days'))) {
            return 'You can offer dates up to a year ahead.';
        }

        $start = max($start, date('Y-m-d'));

        /* Swallow every period that overlaps or sits right next to this one. */
        $touching = Database::all(
            'SELECT * FROM listing_availability
             WHERE listing_id = ?
               AND start_date <= DATE_ADD(?, INTERVAL 1 DAY)
               AND end_date   >= DATE_SUB(?, INTERVAL 1 DAY)',
            [$listingId, $end, $start]
        );

        foreach ($touching as $period) {
            $start = min($start, (string) $period['start_date']);
            $end   = max($end, (string) $period['end_date']);
            self::delete((int) $period['period_id']);
        }

        self::create(['listing_id' => $listingId, 'start_date' => $start, 'end_date' => $end]);

        return null;
    }

    public static function removePeriod(int $periodId, int $listingId): void
    {
        Database::run('DELETE FROM listing_availability WHERE period_id = ? AND listing_id = ?', [$periodId, $listingId]);
    }

    /**
     * Everything the calendar on a listing page needs, as plain data.
     *
     * @return array<string, mixed>
     */
    public static function calendar(int $listingId): array
    {
        return [
            'today'   => date('Y-m-d'),
            'maxDays' => self::MAX_DAYS,
            'periods' => array_map(
                static fn (array $p): array => ['start' => $p['start_date'], 'end' => $p['end_date']],
                self::periods($listingId)
            ),
            'booked'  => array_map(
                static fn (array $b): array => ['start' => $b['start_date'], 'end' => $b['return_date']],
                self::bookings($listingId)
            ),
        ];
    }

    /**
     * The SQL condition Browse uses to keep only rentals and loans free from
     * one date to another. Bind four values, in this order: end, start, start, end.
     */
    public const FREE_BETWEEN_SQL = "
        l.listing_type IN ('rent', 'share')
        AND NOT EXISTS (
            SELECT 1 FROM requests rq
             WHERE rq.listing_id = l.listing_id AND rq.status = 'accepted'
               AND rq.start_date <= ? AND rq.return_date >= ?
        )
        AND (
            NOT EXISTS (SELECT 1 FROM listing_availability la WHERE la.listing_id = l.listing_id)
            OR EXISTS (
                SELECT 1 FROM listing_availability la
                 WHERE la.listing_id = l.listing_id AND la.start_date <= ? AND la.end_date >= ?
            )
        )";

    /**
     * "5 Jan – 31 Jan, 10 Feb – 20 Feb"
     *
     * @param list<array<string, mixed>> $periods
     */
    public static function describePeriods(array $periods): string
    {
        return implode(', ', array_map(
            static fn (array $p): string => short_date((string) $p['start_date']) . ' – ' . short_date((string) $p['end_date']),
            $periods
        ));
    }

    private static function isDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return checkdate($m, $d, $y);
    }
}
