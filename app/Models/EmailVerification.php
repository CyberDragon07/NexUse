<?php
/**
 * NexUse — email verification.
 *
 * MVC layer: Model. Owns the `email_verifications` table. Member 4.
 *
 * A member proves an address is theirs by opening a link sent to it. The link
 * carries a random token; only its SHA-256 hash is stored, so somebody reading
 * the database cannot use what they find there to verify an account.
 *
 * One live link per member: asking for another replaces the last.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Mailer;
use App\Core\Model;

class EmailVerification extends Model
{
    protected static string $table = 'email_verifications';
    protected static string $key   = 'user_id';

    /** How long a link works for. */
    public const VALID_HOURS = 48;

    /** The least time between two resend requests, so the button cannot flood an inbox. */
    public const RESEND_SECONDS = 60;

    /**
     * Make a fresh link for a member and email it to them.
     *
     * @param  array<string, mixed> $user
     * @return array{sent: bool, link: string, error: string}
     */
    public static function send(array $user): array
    {
        $userId = (int) $user['user_id'];
        $token  = bin2hex(random_bytes(32));

        Database::run('DELETE FROM email_verifications WHERE user_id = ?', [$userId]);
        Database::run(
            'INSERT INTO email_verifications (user_id, token_hash, expires_at) VALUES (?, ?, ?)',
            [$userId, hash('sha256', $token), date('Y-m-d H:i:s', time() + self::VALID_HOURS * 3600)]
        );

        $link  = absolute_url('/email/verify?token=' . $token);
        $first = explode(' ', (string) $user['name'])[0];

        $mail = Mailer::template(
            'Confirm your email address',
            [
                'Hi ' . $first . ',',
                'Thanks for joining NexUse. Please confirm that this is your email address. '
                    . 'Until you do, you can look around, but you cannot post items, send requests or message members.',
                'A confirmed address is one of the things other members see on your profile when they decide whether to trust you.',
                'This link works for ' . self::VALID_HOURS . ' hours. If you did not create an account, ignore this email.',
            ],
            'Confirm my email',
            $link
        );

        $sent = Mailer::send(
            (string) $user['email'],
            (string) $user['name'],
            'Confirm your NexUse email address',
            $mail['text'],
            $mail['html']
        );

        return ['sent' => $sent, 'link' => $link, 'error' => $sent ? '' : Mailer::lastError()];
    }

    /**
     * Use a token. Returns the member it verified, or null if it is unknown or expired.
     *
     * @return array<string, mixed>|null
     */
    public static function consume(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }

        $row = Database::one(
            'SELECT * FROM email_verifications WHERE token_hash = ? AND expires_at > NOW()',
            [hash('sha256', $token)]
        );

        if ($row === null) {
            return null;
        }

        $userId = (int) $row['user_id'];

        Database::run('UPDATE users SET email_verified_at = NOW() WHERE user_id = ? AND email_verified_at IS NULL', [$userId]);
        Database::run('DELETE FROM email_verifications WHERE user_id = ?', [$userId]);

        return User::find($userId);
    }

    /**
     * Seconds until this member may ask for another link; 0 when they may now.
     */
    public static function secondsUntilResend(int $userId): int
    {
        $created = Database::value('SELECT created_at FROM email_verifications WHERE user_id = ?', [$userId]);

        if ($created === null) {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (time() - strtotime((string) $created)));
    }
}
