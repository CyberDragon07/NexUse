<?php
/**
 * NexUse — view helpers.
 *
 * MVC layer: shared presentation helpers. Available to every View, and to
 * Controllers where a label is needed. They format and escape; they never query.
 */

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Session;

/* --------------------------------------------------------------- output -- */

/**
 * Escape a value for safe output in HTML. Used on every echoed variable.
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Build an application URL, honouring the configured base path.
 */
function url(string $path = ''): string
{
    $base = rtrim((string) Config::get('base_url', ''), '/');
    $path = ltrim($path, '/');

    return $path === '' ? ($base === '' ? '/' : $base) : $base . '/' . $path;
}

/**
 * Build a URL to a file in public/assets.
 */
function asset(string $path): string
{
    return url('assets/' . ltrim($path, '/'));
}

/**
 * Is the current path this one? Used to mark navigation active.
 */
function is_current(string $path): bool
{
    return App\Core\Request::path() === '/' . trim($path, '/');
}

/* ---------------------------------------------------------- formatting -- */

/**
 * Format a rupee amount, or a dash when there is no price.
 */
function money(mixed $amount): string
{
    if ($amount === null || $amount === '') {
        return '—';
    }

    return 'Rs ' . number_format((float) $amount, 2);
}

/**
 * Render a date as a short readable string.
 */
function short_date(?string $date): string
{
    if (empty($date)) {
        return '—';
    }

    return date('j M Y', strtotime($date));
}

/**
 * A message's time, the way a chat app writes it: "Today 6:18 am",
 * "Yesterday 2:26 pm", and the date as well once it is older than that.
 */
function chat_time(?string $datetime): string
{
    if (empty($datetime)) {
        return '';
    }

    $stamp = strtotime($datetime);
    $time  = date('g:i a', $stamp);
    $day   = date('Y-m-d', $stamp);

    if ($day === date('Y-m-d')) {
        return 'Today ' . $time;
    }

    if ($day === date('Y-m-d', strtotime('-1 day'))) {
        return 'Yesterday ' . $time;
    }

    return date('j M', $stamp) . ' ' . $time;
}

/**
 * Render a timestamp as a relative age, e.g. "3 days ago".
 */
function time_ago(?string $datetime): string
{
    if (empty($datetime)) {
        return '';
    }

    $diff = time() - strtotime($datetime);

    if ($diff < 0) {
        return short_date($datetime);
    }
    if ($diff < 60) {
        return 'just now';
    }

    $units = [
        31536000 => 'year',
        2592000  => 'month',
        604800   => 'week',
        86400    => 'day',
        3600     => 'hour',
        60       => 'minute',
    ];

    foreach ($units as $seconds => $label) {
        if ($diff >= $seconds) {
            $count = (int) floor($diff / $seconds);

            return $count . ' ' . $label . ($count > 1 ? 's' : '') . ' ago';
        }
    }

    return 'just now';
}

/**
 * How many days between two dates, inclusive of neither end.
 */
function days_between(?string $from, ?string $to): int
{
    if (empty($from) || empty($to)) {
        return 0;
    }

    return max(0, (int) round((strtotime($to) - strtotime($from)) / 86400));
}

/**
 * Days in a rental or loan, counting the first day and the return day:
 * 23 Dec → 31 Dec is 9 days, and a same-day rental is 1 day. Availability
 * uses the same count for its longest-period limit.
 */
function rental_days(?string $from, ?string $to): int
{
    if (empty($from) || empty($to)) {
        return 0;
    }

    return days_between($from, $to) + 1;
}

/** What a rental comes to: the daily rate times the days. */
function rental_total(mixed $rate, ?string $from, ?string $to): float
{
    return round((float) $rate * rental_days($from, $to), 2);
}

/**
 * Truncate text for card summaries, breaking on a word boundary.
 */
function excerpt(string $text, int $length = 120): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');

    if (mb_strlen($text) <= $length) {
        return $text;
    }

    $cut = mb_substr($text, 0, $length);
    $gap = mb_strrpos($cut, ' ');

    return rtrim($gap !== false ? mb_substr($cut, 0, $gap) : $cut, ',.;:') . '…';
}

/**
 * Initials for an avatar circle.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [];
    $first = mb_substr($parts[0] ?? '', 0, 1);
    $last  = count($parts) > 1 ? mb_substr($parts[count($parts) - 1], 0, 1) : '';

    return mb_strtoupper($first . $last);
}

/**
 * Render a star rating as text, e.g. "★★★★☆".
 */
function stars(float|int|null $rating): string
{
    $filled = (int) round((float) $rating);

    return str_repeat('★', max(0, min(5, $filled))) . str_repeat('☆', max(0, 5 - $filled));
}

/* -------------------------------------------------------------- labels -- */

/**
 * Human label for the listing_type enum.
 */
function listing_type_label(string $type): string
{
    return [
        'sell'   => 'For sale',
        'rent'   => 'For rent',
        'share'  => 'To borrow',
        'donate' => 'Donation',
    ][$type] ?? ucfirst($type);
}

/**
 * The request_type a listing_type produces.
 */
function request_type_for(string $listingType): string
{
    return [
        'sell'   => 'buy',
        'rent'   => 'rent',
        'share'  => 'borrow',
        'donate' => 'donation',
    ][$listingType] ?? 'buy';
}

/**
 * Human label for the request_type enum.
 */
function request_type_label(string $type): string
{
    return [
        'buy'      => 'Purchase',
        'rent'     => 'Rental',
        'borrow'   => 'Borrow',
        'donation' => 'Donation',
    ][$type] ?? ucfirst($type);
}

/**
 * Human label for the item_condition enum.
 */
function condition_label(string $condition): string
{
    return [
        'new'      => 'New',
        'like_new' => 'Like new',
        'good'     => 'Good',
        'fair'     => 'Fair',
        'poor'     => 'Poor',
    ][$condition] ?? ucfirst($condition);
}

/**
 * Human label for the return_condition enum.
 */
function return_condition_label(?string $condition): string
{
    if ($condition === null || $condition === '') {
        return '—';
    }

    return [
        'as_given'     => 'Returned as given',
        'minor_damage' => 'Minor damage',
        'major_damage' => 'Major damage',
        'not_returned' => 'Not returned',
    ][$condition] ?? ucfirst($condition);
}

/**
 * Does this listing type involve the item coming back?
 */
function is_returnable(string $listingType): bool
{
    return in_array($listingType, ['rent', 'share'], true);
}

/* ------------------------------------------------------ forms and auth -- */

/**
 * A remembered form value, for redrawing a rejected form.
 */
function old(string $field, mixed $default = ''): mixed
{
    return Session::old($field, $default);
}

/**
 * The CSRF hidden input. Goes inside every POST form.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(Session::csrfToken()) . '">';
}

/**
 * The signed-in user, or null.
 *
 * @return array<string, mixed>|null
 */
function auth_user(): ?array
{
    return Auth::user();
}

function auth_id(): ?int
{
    return Auth::id();
}

function is_logged_in(): bool
{
    return Auth::check();
}

function is_admin(): bool
{
    return Auth::isAdmin();
}

/* ------------------------------------------- feature round 3 helpers ----- */

/**
 * "New" or "Used" — the plain, at-a-glance answer a buyer wants first.
 *
 * The item_condition enum has five values; only `new` is genuinely new, so
 * everything else collapses to "Used". condition_label() still gives the full
 * detail (Like new, Good, Fair, Poor) where there is room for it.
 */
function condition_flag(string $condition): string
{
    return $condition === 'new' ? 'New' : 'Used';
}

/**
 * Is this a usable phone number?
 *
 * Written once here because three forms ask for one — register, edit profile
 * and the administrator's user form — and a rule kept in three places drifts.
 *
 * Digits are what counts. Spaces, hyphens and brackets are how people write a
 * number down, so they are allowed and then ignored; a single leading + is kept
 * for international numbers. What is left has to be 7 to 15 digits, which is
 * the ITU range and covers 0771234567 as well as +94771234567. The previous
 * rule counted characters rather than digits, so "+++++++" passed it.
 */
function valid_phone(string $phone): bool
{
    $trimmed = trim($phone);
    $digits  = preg_replace('/[\s()\-]/', '', $trimmed) ?? '';

    return (bool) preg_match('/^\+?[0-9]{7,15}$/', $digits);
}

/**
 * The shortest password the site accepts. One constant, so the check, the
 * message and the hint under the field can never disagree.
 */
const PASSWORD_MIN = 8;

/**
 * Is this listing type one where "new or used" is worth stating up front?
 *
 * Sale listings above all — someone paying money needs to know before they
 * click. Rentals and loans are always used by definition.
 */
function shows_condition_flag(string $listingType): bool
{
    return $listingType === 'sell';
}

/**
 * Avatar markup for a user: their uploaded picture, or their initials.
 *
 * @param array<string, mixed> $person Needs `name`, and `avatar_path` if it has one.
 * @param string               $size   '', 'avatar-sm' or 'avatar-lg'
 */
function avatar(array $person, string $size = ''): string
{
    $classes = trim('avatar ' . $size);
    $name    = (string) ($person['name'] ?? '');
    $path    = $person['avatar_path'] ?? null;

    if (is_string($path) && $path !== '') {
        return '<span class="' . e($classes) . ' avatar-photo">'
             . '<img src="' . e(url($path)) . '" alt="' . e($name) . '" loading="lazy">'
             . '</span>';
    }

    return '<span class="' . e($classes) . '">' . e(initials($name)) . '</span>';
}

/**
 * Where an item is, shown only to signed-in members.
 *
 * Location is the one field that turns a listing into a doorstep, so it is kept
 * behind the sign-in wall. Guests see an invitation instead of a place name.
 */
function location_or_prompt(?string $location, string $fallback = 'Sri Lanka'): string
{
    if (!is_logged_in()) {
        return '<a class="locked-hint" href="' . e(url('/login'))
             . '" title="Locations are shown to signed-in members">🔒 Sign in to see</a>';
    }

    return e(($location ?? '') !== '' ? (string) $location : $fallback);
}

/* ------------------------------------------- feature round 4 helpers ----- */

/**
 * Bank details for the "Donate to NexUse" dialog.
 *
 * Read from the `donation` block in config/config.local.php. Until a real
 * account number is set, obviously fake sample values are returned with
 * `is_placeholder` true. The values are kept plainly fake (all zeros, XXXX)
 * because a realistic-looking invented account number is how a donation goes
 * nowhere.
 *
 * @return array{account_name: string, account_number: string, bank: string,
 *               branch: string, swift: string, reference: string, is_placeholder: bool}
 */
function donation_details(): array
{
    $sample = [
        'account_name'   => 'NexUse',
        'account_number' => '0000 0000 0000',
        'bank'           => 'Bank name',
        'branch'         => 'Branch name',
        'swift'          => 'XXXXLKLX',
        'reference'      => 'NEXUSE-DONATE',
    ];

    $configured = \App\Core\Config::get('donation');

    if (!is_array($configured) || trim((string) ($configured['account_number'] ?? '')) === '') {
        return $sample + ['is_placeholder' => true];
    }

    $details = [];
    foreach ($sample as $key => $fallback) {
        $value         = trim((string) ($configured[$key] ?? ''));
        $details[$key] = $value !== '' ? $value : ($key === 'reference' ? $fallback : '—');
    }

    return $details + ['is_placeholder' => false];
}

/* ------------------------------------------- listing quality and trust --- */

/**
 * A full address, scheme and host included, for links that leave the site —
 * an email cannot use a relative path.
 *
 * Uses `app_url` from the configuration when it is set, which is the only way
 * that works from cron.php, where there is no incoming request to read.
 */
function absolute_url(string $path = ''): string
{
    $configured = rtrim((string) Config::get('app_url', ''), '/');

    if ($configured !== '') {
        return $configured . '/' . ltrim($path, '/');
    }

    $https  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');

    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

/**
 * Human label for how old an item is.
 */
function item_age_label(?string $age): string
{
    return [
        'under_6m' => 'Less than 6 months',
        '6_12m'    => '6–12 months',
        '1_2y'     => '1–2 years',
        '2_5y'     => '2–5 years',
        'over_5y'  => 'More than 5 years',
    ][(string) $age] ?? 'Not stated';
}

/**
 * Human label for how much an item has been used.
 */
function usage_label(?string $usage): string
{
    return [
        'unused'  => 'Never used',
        'light'   => 'Light use',
        'regular' => 'Regular use',
        'heavy'   => 'Heavy use',
    ][(string) $usage] ?? 'Not stated';
}

/**
 * What each condition grade means, so "Good" means the same thing to the
 * person listing and the person reading.
 */
function condition_meaning(string $condition): string
{
    return [
        'new'      => 'Unused, in its original packaging.',
        'like_new' => 'Used briefly. No visible wear.',
        'good'     => 'Normal signs of use. Works fully.',
        'fair'     => 'Visible wear or minor faults. Still works.',
        'poor'     => 'Heavy wear or faults. May need repair.',
    ][$condition] ?? '';
}

/**
 * The one-line condition summary shown on every listing card, e.g.
 * "Good · 1–2 years · light use".
 *
 * @param array<string, mixed> $listing
 */
function condition_summary(array $listing): string
{
    $parts = [condition_label((string) ($listing['item_condition'] ?? 'good'))];

    if (!empty($listing['item_age'])) {
        $parts[] = item_age_label((string) $listing['item_age']);
    }

    if (!empty($listing['usage_level'])) {
        $parts[] = mb_strtolower(usage_label((string) $listing['usage_level']));
    }

    return implode(' · ', $parts);
}

/**
 * Has this member confirmed their email address?
 *
 * @param array<string, mixed>|null $user
 */
function is_verified(?array $user): bool
{
    return $user !== null && !empty($user['email_verified_at']);
}

/**
 * What a deactivated member is told when they try to sign in, with the date
 * it ends if there is one.
 *
 * @param array<string, mixed> $user
 */
function deactivated_message(array $user): string
{
    if (!empty($user['suspended_until'])) {
        return 'This account is temporarily deactivated until '
            . date('j M Y, g:i a', (int) strtotime((string) $user['suspended_until']))
            . '. The reason was sent to your email address.';
    }

    return 'This account is temporarily deactivated. The reason was sent to your email address; '
        . 'reply to it if you think this is a mistake.';
}

/* ------------------------------------------ request management round ----- */

/**
 * What a request's status is called on screen, and the badge it wears.
 *
 * Two stored statuses read as "Cancelled": the requester withdrawing, and the
 * owner calling off one they had accepted. An accepted rental past its return
 * date reads as "Overdue", which is what both people need to see first.
 *
 * @param  array<string, mixed> $request
 * @return array{0: string, 1: string} [label, badge class suffix]
 */
function request_status(array $request): array
{
    $status = (string) ($request['status'] ?? 'pending');

    if ($status === 'accepted' && in_array($request['reminder_stage'] ?? 'none', ['overdue', 'escalated'], true)) {
        return ['Overdue', 'rejected'];
    }

    return match ($status) {
        'pending'   => ['Pending', 'pending'],
        'accepted'  => ['Accepted', 'accepted'],
        'rejected'  => ['Rejected', 'rejected'],
        'withdrawn' => ['Cancelled by requester', 'withdrawn'],
        'cancelled' => ['Cancelled by owner', 'withdrawn'],
        'completed' => ['Completed', 'completed'],
        'expired'   => ['Expired', 'withdrawn'],
        default     => [ucfirst($status), $status],
    };
}

/**
 * A small line icon as inline SVG, for the admin panel. Drawn here so no icon
 * library is needed. Decorative: screen readers skip it.
 */
function admin_icon(string $name, string $class = 'adm-icon'): string
{
    static $paths = [
        'dashboard' => '<rect x="4" y="4" width="7" height="9" rx="1.5"/><rect x="13" y="4" width="7" height="5" rx="1.5"/><rect x="13" y="11" width="7" height="9" rx="1.5"/><rect x="4" y="15" width="7" height="5" rx="1.5"/>',
        'users'     => '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5"/><path d="M15.5 5.2a3 3 0 0 1 0 5.6M17.5 14.3c1.7.6 2.7 2.2 3 4.7"/>',
        'tags'      => '<path d="M3.5 11.5V4.5h7l9 9-7 7z"/><circle cx="7.8" cy="8.8" r="1.3"/>',
        'alert'     => '<path d="M12 3.5 19 6v5.6c0 4-2.9 7.3-7 8.9-4.1-1.6-7-4.9-7-8.9V6z"/><path d="M12 8.5v4M12 15.5h.01"/>',
        'check'     => '<rect x="5" y="4.5" width="14" height="16" rx="2"/><path d="M9 3.5h6v3H9z"/><path d="m9 13 2 2 4-4"/>',
        'megaphone' => '<path d="M4 10v4h3l7 4V6l-7 4z"/><path d="M17.5 9.5a3.5 3.5 0 0 1 0 5"/><path d="M7 14v4.5h2.5"/>',
        'zap'       => '<path d="M13 3 5 13.5h6L10 21l8-10.5h-6z"/>',
        'compass'   => '<circle cx="12" cy="12" r="8.5"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>',
        'home'      => '<path d="M4 11 12 4l8 7"/><path d="M6 9.5V20h12V9.5"/><path d="M10 20v-5h4v5"/>',
        'external'  => '<path d="M14 4h6v6M20 4l-9 9"/><path d="M18 14v5H5V6h5"/>',
        'search'    => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
        'send'      => '<path d="M4 12 20 4l-5 16-3-7z"/><path d="m12 13 8-9"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'warning'   => '<path d="M12 4.2 2.6 20h18.8z"/><path d="M12 10v4.2M12 17.2h.01"/>',
        'arrow'     => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'package'   => '<path d="M4 7.5 12 4l8 3.5v9L12 20l-8-3.5z"/><path d="M4 7.5 12 11l8-3.5M12 11v9"/><path d="m8.5 13.5 1.5 1.5 3-3"/>',
        'swap'      => '<path d="M5 8h13l-3-3M19 16H6l3 3"/>',
        'star'      => '<path d="m12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8z"/>',
        'filter'    => '<path d="M4 5h16l-6 7.5V19l-4-2v-4.5z"/>',
        'inbox'     => '<path d="M4 13 6.5 5h11L20 13v6H4z"/><path d="M4 13h4.5l1.5 2.5h4l1.5-2.5H20"/>',
        'up'        => '<path d="m5 15 5-5 3 3 6-6"/><path d="M14 7h5v5"/>',
        'chevrons'  => '<path d="m8 9 4-4 4 4M8 15l4 4 4-4"/>',
    ];

    return '<svg class="' . e($class) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
         . ($paths[$name] ?? $paths['dashboard']) . '</svg>';
}

/**
 * Whether a listing type can offer several of one item. Sales and donations
 * can; a rental or a loan is one item with its own booking calendar.
 */
function has_quantity(string $listingType): bool
{
    return in_array($listingType, ['sell', 'donate'], true);
}
