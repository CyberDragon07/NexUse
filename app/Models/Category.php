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
