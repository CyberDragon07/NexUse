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
 * The illustration shown for a listing that has no photo: a picture of its
 * category (public/assets/img/categories/<slug>.svg), or a plain box when the
 * category has none — an administrator may add categories at any time.
 *
 * Works from the category name, or the id when a query did not join the name.
 *
 * @param  array<string, mixed> $item a listing row
 * @return array{slug: string, url: string}
 */
function category_art(array $item): array
{
    static $names = null, $found = [];

    $name = (string) ($item['category_name'] ?? '');

    if ($name === '' && !empty($item['category_id'])) {
        if ($names === null) {
            $names = [];
            foreach (\App\Models\Category::ordered() as $category) {
                $names[(int) $category['category_id']] = (string) $category['name'];
            }
        }
        $name = $names[(int) $item['category_id']] ?? '';
    }

    $slug = $name !== '' ? \App\Models\Category::slugify($name) : '';

    if ($slug !== '' && !isset($found[$slug])) {
        $found[$slug] = is_file(BASE_PATH . '/public/assets/img/categories/' . $slug . '.svg');
    }

    if ($slug === '' || !$found[$slug]) {
        $slug = 'generic';
    }

    return ['slug' => $slug, 'url' => asset('img/categories/' . $slug . '.svg')];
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
