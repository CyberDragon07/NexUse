<?php
/**
 * NexUse — members following members.
 *
 * MVC layer: Model. Owns the `follows` table. Member 3.
 *
 * Following somebody means hearing when they list something new: the lender
 * down the road with good tools, the parent whose children are a size ahead of
 * yours. It is one-way and needs no approval, like following a shop.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Follow extends Model
{
    protected static string $table = 'follows';
    protected static string $key   = 'follower_id';

    public static function isFollowing(int $followerId, int $followedId): bool
    {
        return (bool) Database::value(
            'SELECT 1 FROM follows WHERE follower_id = ? AND followed_id = ?',
            [$followerId, $followedId]
        );
    }

    /**
     * Follow or stop following. Returns true when now following.
     */
    public static function toggle(int $followerId, int $followedId): bool
    {
        if (self::isFollowing($followerId, $followedId)) {
            Database::run('DELETE FROM follows WHERE follower_id = ? AND followed_id = ?', [$followerId, $followedId]);

            return false;
        }

        Database::run('INSERT INTO follows (follower_id, followed_id) VALUES (?, ?)', [$followerId, $followedId]);

        return true;
    }

    public static function followerCount(int $userId): int
    {
        return (int) Database::value('SELECT COUNT(*) FROM follows WHERE followed_id = ?', [$userId], 0);
    }

    /**
     * The people this member follows.
     *
     * @return list<array<string, mixed>>
     */
    public static function following(int $userId): array
    {
        return Database::all(
            "SELECT u.user_id, u.name, u.avatar_path, u.city,
                    (SELECT COUNT(*) FROM listings l
                      WHERE l.user_id = u.user_id AND l.status = 'available' AND l.is_hidden = 0
                        AND l.moderation_status IN ('clear', 'flagged')) AS available
             FROM follows f
             JOIN users u ON u.user_id = f.followed_id
             WHERE f.follower_id = ? AND u.status = 'active'
             ORDER BY u.name",
            [$userId]
        );
    }

    /**
     * Tell everyone who follows the owner that a new listing is up.
     *
     * Called only once a listing is actually public — straight after posting,
     * or when an administrator approves a held one — so nobody is sent to a
     * page they cannot open. The emails are queued: a member with many
     * followers should not wait while each one is sent.
     *
     * @return int how many followers were told
     */
    public static function announceListing(int $listingId): int
    {
        $listing = Database::one(
            'SELECT l.listing_id, l.title, l.listing_type, l.user_id, u.name AS owner_name
             FROM listings l JOIN users u ON u.user_id = l.user_id
             WHERE l.listing_id = ?',
            [$listingId]
        );

        if ($listing === null) {
            return 0;
        }

        $followers = Database::all(
            "SELECT f.follower_id FROM follows f
             JOIN users u ON u.user_id = f.follower_id
             WHERE f.followed_id = ? AND u.status = 'active'",
            [(int) $listing['user_id']]
        );

        foreach ($followers as $row) {
            Notification::raise(
                (int) $row['follower_id'],
                'listing',
                $listing['owner_name'] . ' listed something new',
                '"' . $listing['title'] . '" — ' . mb_strtolower(listing_type_label((string) $listing['listing_type']))
                    . '. You are hearing about it because you follow ' . explode(' ', (string) $listing['owner_name'])[0] . '.',
                '/listings/' . $listingId,
                'queue'
            );
        }

        return count($followers);
    }
}
