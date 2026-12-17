<?php
/**
 * NexUse — Category model.
 *
 * MVC layer: Model. Owns the `categories` table.
 * Module owner: Member 1 (listings); maintained through Member 4's admin area.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Category extends Model
{
    protected static string $table = 'categories';
    protected static string $key   = 'category_id';

    /**
     * Every category, alphabetically.
     *
     * @return list<array<string, mixed>>
     */
    public static function ordered(): array
    {
        return self::all('name ASC');
    }

    /**
     * Every category with how many listings use it.
     *
     * @return list<array<string, mixed>>
     */
    public static function withCounts(): array
    {
        return Database::all(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM listings l WHERE l.category_id = c.category_id) AS listing_count
             FROM categories c
             ORDER BY c.name ASC'
        );
    }

    /**
     * Every category with the details the admin dialog shows: listings by
     * status and by exchange type, how many Browse shows now, how many
     * members use it, the requests made on its listings and its newest
     * listing. One row per category, keyed by id.
     *
     * "On Browse" uses the same condition as Listing::buildFilters(), so the
     * figure matches what the Browse link shows.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function details(): array
    {
        $rows = Database::all(
            "SELECT c.category_id, c.name, c.slug, c.created_at,
                    COUNT(l.listing_id)                                        AS total,
                    COALESCE(SUM(l.status = 'available'), 0)                   AS available,
                    COALESCE(SUM(l.status = 'reserved'), 0)                    AS reserved,
                    COALESCE(SUM(l.status = 'completed'), 0)                   AS completed,
                    COALESCE(SUM(l.status = 'removed'), 0)                     AS removed,
                    COALESCE(SUM(l.is_hidden = 1), 0)                          AS hidden,
                    COALESCE(SUM(l.moderation_status IN ('held', 'rejected')), 0) AS in_review,
                    COALESCE(SUM(l.listing_type = 'sell'), 0)                  AS type_sell,
                    COALESCE(SUM(l.listing_type = 'rent'), 0)                  AS type_rent,
                    COALESCE(SUM(l.listing_type = 'share'), 0)                 AS type_share,
                    COALESCE(SUM(l.listing_type = 'donate'), 0)                AS type_donate,
                    COUNT(DISTINCT l.user_id)                                  AS members,
                    COALESCE(SUM(l.status IN ('available', 'reserved') AND l.is_hidden = 0
                                 AND l.moderation_status IN ('clear', 'flagged')
                                 AND " . Listing::OWNER_ACTIVE . "), 0)        AS on_browse,
                    (SELECT COUNT(*) FROM requests r
                       JOIN listings rl ON rl.listing_id = r.listing_id
                      WHERE rl.category_id = c.category_id)                   AS requests,
                    (SELECT nl.title FROM listings nl WHERE nl.category_id = c.category_id
                      ORDER BY nl.created_at DESC LIMIT 1)                     AS latest_title,
                    (SELECT nl.listing_id FROM listings nl WHERE nl.category_id = c.category_id
                      ORDER BY nl.created_at DESC LIMIT 1)                     AS latest_id,
                    MAX(l.created_at)                                          AS latest_at
             FROM categories c
             LEFT JOIN listings l ON l.category_id = c.category_id
             GROUP BY c.category_id, c.name, c.slug, c.created_at
             ORDER BY c.name ASC"
        );

        $out = [];

        foreach ($rows as $row) {
            foreach ($row as $key => $value) {
                if (!in_array($key, ['name', 'slug', 'created_at', 'latest_title', 'latest_at'], true) && $value !== null) {
                    $row[$key] = (int) $value;
                }
            }
            $out[(int) $row['category_id']] = $row;
        }

        return $out;
    }

    /**
     * Every category with how many of its listings Browse would show, busiest
     * first. The condition is the one Listing::buildFilters() uses — available
     * or reserved, never hidden — so a count here and the page it links to can
     * never disagree.
     *
     * @return list<array<string, mixed>>
     */
    public static function withBrowsableCounts(): array
    {
        return Database::all(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM listings l
                      WHERE l.category_id = c.category_id
                        AND l.status IN ('available', 'reserved')
                        AND l.is_hidden = 0
                        AND l.moderation_status IN ('clear', 'flagged')
                        AND " . Listing::OWNER_ACTIVE . ") AS listing_count
             FROM categories c
             ORDER BY listing_count DESC, c.name ASC"
        );
    }

    /**
     * Turn a name into a URL-safe slug.
     */
    public static function slugify(string $name): string
    {
        $slug = strtolower(trim($name));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';

        return trim($slug, '-');
    }

    /**
     * Is this slug already used by another category?
     */
    public static function slugTaken(string $slug, ?int $ignoreId = null): bool
    {
        if ($ignoreId === null) {
            return self::exists('slug = ?', [$slug]);
        }

        return self::exists('slug = ? AND category_id <> ?', [$slug, $ignoreId]);
    }
}
