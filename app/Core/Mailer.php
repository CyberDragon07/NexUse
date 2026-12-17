<?php
/**
 * NexUse — outbound email.
 *
 * MVC layer: Core service.
 *
 * A small SMTP client written against PHP's own stream functions, so it needs
 * no library and no mail server on the machine. It is built for Gmail with an
 * App Password, which is the free way to send real email from a student
 * project, but it speaks plain SMTP and works with any provider that offers
 * STARTTLS on 587 or SSL on 465.
 *
 * Two drivers, chosen by `mail_driver` in config/config.local.php:
 *
 *   'smtp'  send for real (Gmail: smtp.gmail.com, 587, tls, App Password)
 *   'log'   write each message to storage/mail/ as an .eml file instead —
 *           for a machine with no account set up. Open the file in any mail
 *           program, or read it as text, to see exactly what would have gone.
 *
 * A failure never stops the page: send() returns false, the reason goes to
 * storage/logs/mail.log, and lastError() says what happened.
 *
 * Needs the openssl extension for TLS. On XAMPP, remove the ; in front of
 * `extension=openssl` in php.ini and restart Apache.
 */

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Mailer
{
    private const TIMEOUT = 20;

    private static string $lastError = '';

    /** @var resource|null */
    private $socket = null;

    /**
     * Send one message.
     *
     * @param string      $text Plain-text body. Always sent, for clients that do not show HTML.
     * @param string|null $html HTML body, sent alongside the text when given.
     */
    public static function send(string $to, string $toName, string $subject, string $text, ?string $html = null): bool
    {
        self::$lastError = '';

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return self::fail('Not a valid recipient address: ' . $to);
        }

        $message = self::compose($to, $toName, $subject, $text, $html);

        try {
            return match (self::driver()) {
                'smtp'  => (new self())->deliver($to, $message),
                default => self::writeToLog($to, $subject, $message),
            };
        } catch (\Throwable $exception) {
            return self::fail($exception->getMessage());
        }
    }

    /**
     * Put a message in the outbox for the scheduler to send.
     *
     * For anything going to many people at once — a new listing to every
     * follower — so the member who caused it does not wait for a hundred
     * SMTP conversations before their page loads.
     */
    public static function queue(string $to, string $toName, string $subject, string $text, ?string $html = null): void
    {
        Database::run(
            'INSERT INTO email_outbox (to_email, to_name, subject, body_text, body_html) VALUES (?, ?, ?, ?, ?)',
            [$to, mb_substr($toName, 0, 100), mb_substr($subject, 0, 200), $text, $html]
        );
    }

    /**
     * Send what is waiting in the outbox. A message that fails is tried again
     * on later runs, up to three times.
     *
     * @return array{sent: int, failed: int}
     */
    public static function flushQueue(int $limit = 50): array
    {
        $sent   = 0;
        $failed = 0;

        $waiting = Database::all(
            'SELECT * FROM email_outbox WHERE sent_at IS NULL AND attempts < 3
             ORDER BY email_id ASC LIMIT ' . (int) $limit
        );

        foreach ($waiting as $row) {
            if (self::send((string) $row['to_email'], (string) $row['to_name'], (string) $row['subject'],
                           (string) $row['body_text'], $row['body_html'] !== null ? (string) $row['body_html'] : null)) {
                Database::run('UPDATE email_outbox SET sent_at = NOW(), attempts = attempts + 1 WHERE email_id = ?',
                    [$row['email_id']]);
                $sent++;
            } else {
                Database::run('UPDATE email_outbox SET attempts = attempts + 1, last_error = ? WHERE email_id = ?',
                    [mb_substr(self::lastError(), 0, 500), $row['email_id']]);
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * The driver in use: 'smtp' or 'log'.
     */
    public static function driver(): string
    {
        return Config::get('mail_driver', 'log') === 'smtp' ? 'smtp' : 'log';
    }

    /**
     * Why the last send() returned false.
     */
    public static function lastError(): string
    {
        return self::$lastError;
    }

    /**
     * A plain, readable HTML email: a heading, some paragraphs, and an optional
     * button. Inline styles only, because mail clients strip <style> blocks.
     *
     * @param  list<string> $paragraphs Plain text; escaped here.
     * @return array{text: string, html: string}
     */
    public static function template(string $heading, array $paragraphs, ?string $buttonText = null, ?string $buttonUrl = null): array
    {
        $text = $heading . "\n\n" . implode("\n\n", $paragraphs);

        $body = '';
        foreach ($paragraphs as $paragraph) {
            $body .= '<p style="margin:0 0 14px;line-height:1.6;color:#3D4855;">'
                   . nl2br(e($paragraph)) . '</p>';
        }

        if ($buttonText !== null && $buttonUrl !== null) {
            $text .= "\n\n" . $buttonText . ': ' . $buttonUrl;
            $body .= '<p style="margin:22px 0;"><a href="' . e($buttonUrl) . '" '
                   . 'style="display:inline-block;padding:11px 20px;border-radius:8px;'
                   . 'background:#2563C9;color:#ffffff;text-decoration:none;font-weight:600;">'
                   . e($buttonText) . '</a></p>'
                   . '<p style="margin:0 0 14px;font-size:12px;color:#8494A4;">'
                   . 'If the button does not work, copy this address into your browser:<br>'
                   . e($buttonUrl) . '</p>';
        }

        $text .= "\n\n— NexUse";

        $html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#F5F7FA;'
              . 'font-family:Segoe UI,Roboto,Arial,sans-serif;">'
              . '<div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #DCE2EA;'
              . 'border-radius:12px;padding:28px;">'
              . '<p style="margin:0 0 18px;font-size:20px;font-weight:700;">'
              . '<span style="color:#2563C9;">Nex</span><span style="color:#12945A;">Use</span></p>'
              . '<h1 style="margin:0 0 16px;font-size:19px;color:#141A22;">' . e($heading) . '</h1>'
              . $body
              . '</div><p style="text-align:center;font-size:12px;color:#8494A4;margin-top:16px;">'
              . 'Sent by NexUse — reselling, renting, sharing and donating in Sri Lanka.</p>'
              . '</body></html>';

        return ['text' => $text, 'html' => $html];
    }

    /* ------------------------------------------------------- composing -- */

    private static function compose(string $to, string $toName, string $subject, string $text, ?string $html): string
    {
        $fromEmail = self::fromAddress();
        $fromName  = (string) Config::get('mail_from_name', 'NexUse');
        $domain    = substr(strrchr($fromEmail, '@') ?: '@nexuse.lk', 1);

        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::address($fromEmail, $fromName),
            'To: ' . self::address($to, $toName),
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
        ];

        if ($html === null) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: quoted-printable';

            return implode("\r\n", $headers) . "\r\n\r\n" . self::qp($text);
        }

        $boundary  = 'nexuse-' . bin2hex(random_bytes(8));
        $headers[] = 'Content-Type: multipart/alternative; boundary="' . $boundary . '"';

        return implode("\r\n", $headers) . "\r\n\r\n"
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . self::qp($text)
            . '--' . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . self::qp($html)
            . '--' . $boundary . "--\r\n";
    }

    /**
     * Quoted-printable rather than base64, so a message written to the log is
     * still readable as plain text.
     */
    private static function qp(string $body): string
    {
        // quoted_printable_encode() keeps CRLF as a real line break but encodes a bare LF as =0A.
        $crlf = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $body));

        return quoted_printable_encode($crlf) . "\r\n";
    }

    /**
     * Who the mail is from. Gmail only sends as the signed-in account, so an
     * unset mail_from falls back to smtp_username rather than to nothing.
     */
    private static function fromAddress(): string
    {
        foreach (['mail_from', 'smtp_username'] as $key) {
            $value = trim((string) Config::get($key, ''));

            if ($value !== '') {
                return $value;
            }
        }

        return 'no-reply@nexuse.lk';
    }

    private static function address(string $email, string $name): string
    {
        return $name === '' ? '<' . $email . '>' : self::encodeHeader($name) . ' <' . $email . '>';
    }

    /**
     * RFC 2047, so a name or subject with any character in it arrives intact.
     */
    private static function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);

        return preg_match('/^[\x20-\x7E]*$/', $value)
            ? $value
            : '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    /* ------------------------------------------------------------ SMTP -- */

    private function deliver(string $to, string $message): bool
    {
        $host       = (string) Config::get('smtp_host', 'smtp.gmail.com');
        $port       = (int) Config::get('smtp_port', 587);
        $encryption = strtolower((string) Config::get('smtp_encryption', 'tls'));
        $username   = (string) Config::get('smtp_username', '');
        // Google shows an App Password in four groups of four; the spaces are not part of it.
        $password   = str_replace(' ', '', (string) Config::get('smtp_password', ''));
        $from       = self::fromAddress();

        if ($username === '' || $password === '') {
            throw new RuntimeException('smtp_username and smtp_password must be set in config/config.local.php.');
        }

        if (!extension_loaded('openssl')) {
            throw new RuntimeException('The openssl PHP extension is needed to send email. Enable it in php.ini.');
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT);

        if ($socket === false) {
            throw new RuntimeException('Could not reach ' . $host . ':' . $port . ' — ' . $errstr);
        }

        $this->socket = $socket;
        stream_set_timeout($socket, self::TIMEOUT);

        try {
            $this->expect(220);
            $this->command('EHLO ' . $this->hostname(), 250);

            if ($encryption === 'tls') {
                $this->command('STARTTLS', 220);

                if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('The TLS handshake with ' . $host . ' failed.');
                }

                $this->command('EHLO ' . $this->hostname(), 250);
            }

            $this->command('AUTH LOGIN', 334);
            $this->command(base64_encode($username), 334);
            $this->command(base64_encode($password), 235, 'Gmail refused the sign-in. Check smtp_username, '
                . 'and that smtp_password is a 16-letter App Password, not your Google password.');

            $this->command('MAIL FROM:<' . $from . '>', 250);
            $this->command('RCPT TO:<' . $to . '>', [250, 251]);
            $this->command('DATA', 354);

            // Dot-stuffing: a line that starts with "." would otherwise end the message early.
            $body = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $message));
            $this->command($body . "\r\n.", 250);

            $this->write('QUIT');
        } finally {
            fclose($socket);
            $this->socket = null;
        }

        return true;
    }

    /**
     * @param int|list<int> $expected
     */
    private function command(string $line, int|array $expected, ?string $hint = null): string
    {
        $this->write($line);

        return $this->expect($expected, $hint);
    }

    private function write(string $line): void
    {
        fwrite($this->socket, $line . "\r\n");
    }

    /**
     * Read a reply, which may run over several lines ("250-..." then "250 ...").
     *
     * @param int|list<int> $expected
     */
    private function expect(int|array $expected, ?string $hint = null): string
    {
        $reply = '';

        while (($line = fgets($this->socket, 1024)) !== false) {
            $reply .= $line;

            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }

        $code = (int) substr($reply, 0, 3);

        if (!in_array($code, (array) $expected, true)) {
            throw new RuntimeException(
                ($hint !== null ? $hint . ' ' : '')
                . 'The mail server said: ' . ($reply !== '' ? trim($reply) : 'nothing (timed out)')
            );
        }

        return $reply;
    }

    private function hostname(): string
    {
        $name = gethostname();

        return is_string($name) && $name !== '' ? $name : 'localhost';
    }

    /* ------------------------------------------------------------- log -- */

    private static function writeToLog(string $to, string $subject, string $message): bool
    {
        $directory = BASE_PATH . '/storage/mail';

        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            return self::fail('Could not create storage/mail.');
        }

        $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($subject)) ?? 'message', '-');
        $file = $directory . '/' . date('Ymd-His') . '-' . substr($slug, 0, 40) . '-' . bin2hex(random_bytes(3)) . '.eml';

        if (file_put_contents($file, $message) === false) {
            return self::fail('Could not write ' . $file . '.');
        }

        return true;
    }

    private static function fail(string $reason): bool
    {
        self::$lastError = $reason;

        $directory = BASE_PATH . '/storage/logs';

        if (is_dir($directory) || @mkdir($directory, 0777, true)) {
            @file_put_contents(
                $directory . '/mail.log',
                '[' . date('Y-m-d H:i:s') . '] ' . $reason . "\n",
                FILE_APPEND
            );
        }

        return false;
    }
}
