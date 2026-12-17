<?php
/**
 * NexUse — condition photographs on a request.
 *
 * MVC layer: Model. Member 1, for Member 2's module.
 *
 * Seventy per cent of the people we surveyed named unclear item condition as
 * their biggest frustration. Words do not settle it: "it was already scratched"
 * against "no it was not" is where lending between strangers breaks down.
 *
 * So an exchange can carry two sets of photographs — one taken at handover, one
 * at return — and the request page puts them side by side. When the owner
 * records how the item came back, the evidence is already on the page, and if
 * it becomes a complaint the pictures travel with it.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class RequestPhoto extends Model
{
    protected static string $table = 'request_photos';
    protected static string $key   = 'photo_id';

    public const STAGES = ['handover', 'return'];

    /** Enough to show an item from a few angles, not enough to fill a disk. */
    public const MAX_PER_STAGE = 4;

    /**
     * Every photo on a request, both stages, with who added each one.
     *
     * @return list<array<string, mixed>>
     */
    public static function forRequest(int $requestId): array
    {
        return Database::all(
            'SELECT p.*, u.name AS uploader_name
             FROM request_photos p
             JOIN users u ON u.user_id = p.uploaded_by
             WHERE p.request_id = ?
             ORDER BY p.stage ASC, p.photo_id ASC',
            [$requestId]
        );
    }

    /**
     * The photos for one stage.
     *
     * @param  list<array<string, mixed>> $photos the result of forRequest()
     * @return list<array<string, mixed>>
     */
    public static function atStage(array $photos, string $stage): array
    {
        return array_values(array_filter(
            $photos,
            static fn (array $photo): bool => (string) $photo['stage'] === $stage
        ));
    }

    public static function countAtStage(int $requestId, string $stage): int
    {
        return (int) Database::value(
            'SELECT COUNT(*) FROM request_photos WHERE request_id = ? AND stage = ?',
            [$requestId, $stage]
        );
    }

    public static function add(int $requestId, string $stage, int $userId, string $path): int
    {
        return self::create([
            'request_id'  => $requestId,
            'stage'       => $stage,
            'uploaded_by' => $userId,
            'image_path'  => $path,
        ]);
    }

    /**
     * The files, so they can be removed when the request goes.
     *
     * @return list<string>
     */
    public static function pathsFor(int $requestId): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['image_path'],
            Database::all('SELECT image_path FROM request_photos WHERE request_id = ?', [$requestId])
        );
    }
}
