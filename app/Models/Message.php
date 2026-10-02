<?php
/**
 * NexUse — Message model.
 *
 * MVC layer: Model. Owns the `messages` table.
 * Module owner: Member 2 (pairs with the requests module).
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Message extends Model
{
    protected static string $table = 'messages';
    protected static string $key   = 'message_id';

    public const MAX_LENGTH = 2000;

    /**
     * How long a sender has to take a message back, in minutes.
     *
     * Editing is governed by whether the other person has read it, which is the
     * honest test: once they have seen it, changing the words behind their back
     * would rewrite the conversation. Deleting has to work on a clock instead,
     * because a message can be read within seconds and the sender still needs a
     * moment to undo an obvious mistake.
     */
    public const DELETE_WINDOW_MINUTES = 15;

    /**
     * Every message in a thread, oldest first, with the sender's name.
     *
     * @return list<array<string, mixed>>
     */
    public static function forConversation(int $conversationId): array
    {
        return Database::all(
            'SELECT m.*, u.name AS sender_name
             FROM messages m
             JOIN users u ON u.user_id = m.sender_id
             WHERE m.conversation_id = ?
             ORDER BY m.created_at ASC, m.message_id ASC',
            [$conversationId]
        );
    }

    /**
     * Post a message and bump its thread.
     */
    public static function post(int $conversationId, int $senderId, string $body): int
    {
        $messageId = self::create([
            'conversation_id' => $conversationId,
            'sender_id'       => $senderId,
            'body'            => $body,
        ]);

        Conversation::touch($conversationId);

        return $messageId;
    }

    /**
     * May this person still edit this message?
     *
     * @param array<string, mixed> $message
     */
    public static function canEdit(array $message, int $userId): bool
    {
        return (int) $message['sender_id'] === $userId
            && (int) $message['is_read'] === 0
            && $message['deleted_at'] === null;
    }

    /**
     * May this person still take this message back?
     *
     * @param array<string, mixed> $message
     */
    public static function canDelete(array $message, int $userId): bool
    {
        if ((int) $message['sender_id'] !== $userId || $message['deleted_at'] !== null) {
            return false;
        }

        $age = time() - strtotime((string) $message['created_at']);

        return $age >= 0 && $age <= self::DELETE_WINDOW_MINUTES * 60;
    }

    /**
     * How many minutes are left on the delete window, rounded up.
     *
     * @param array<string, mixed> $message
     */
    public static function minutesLeft(array $message): int
    {
        $age = time() - strtotime((string) $message['created_at']);

        return max(0, (int) ceil((self::DELETE_WINDOW_MINUTES * 60 - $age) / 60));
    }

    /**
     * One message, with the conversation it belongs to, for the checks the
     * controller has to make before allowing an edit or a delete.
     *
     * @return array<string, mixed>|null
     */
    public static function findInConversation(int $messageId): ?array
    {
        return Database::one(
            'SELECT m.*, c.buyer_id, c.owner_id
             FROM messages m
             JOIN conversations c ON c.conversation_id = m.conversation_id
             WHERE m.message_id = ?',
            [$messageId]
        );
    }

    /**
     * Replace the words of a message that has not been read yet.
     */
    public static function editBody(int $messageId, string $body): void
    {
        self::update($messageId, [
            'body'      => $body,
            'edited_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Take a message back.
     *
     * The row stays so the thread keeps its shape and the timestamps still make
     * sense, but the words go: a deleted message should not sit in the database
     * waiting to be read by anyone with access to it.
     */
    public static function softDelete(int $messageId): void
    {
        self::update($messageId, [
            'body'       => '',
            'deleted_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Mark everything the other person sent in this thread as read.
     */
    public static function markThreadRead(int $conversationId, int $readerId): int
    {
        return Database::run(
            'UPDATE messages SET is_read = 1
              WHERE conversation_id = ? AND sender_id <> ? AND is_read = 0',
            [$conversationId, $readerId]
        )->rowCount();
    }

    /**
     * How many messages exist in a thread.
     */
    public static function countForConversation(int $conversationId): int
    {
        return self::count('conversation_id = ?', [$conversationId]);
    }
}
