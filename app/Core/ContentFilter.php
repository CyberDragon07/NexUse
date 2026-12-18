<?php
/**
 * NexUse — the listing content filter.
 *
 * MVC layer: Core service.
 *
 * Reads what a member wrote and sorts it three ways:
 *
 *   clear     nothing found; the listing publishes normally
 *   flagged   wording that scams tend to use (pay in advance, contact me off
 *             the site). The listing still publishes, because most of these
 *             are innocent, but an administrator is asked to look.
 *   held      something NexUse does not allow at all (weapons, drugs,
 *             counterfeits, stolen goods). The listing is kept off the site
 *             until an administrator approves or rejects it.
 *
 * It is a word list, not a judge: it cannot read intent, so it never deletes or
 * punishes anything on its own. Every decision that matters is a person's.
 *
 * The lists are deliberately specific. A bare "gun" would catch glue guns,
 * heat guns and nail guns, which are exactly the tools people lend each other.
 */

declare(strict_types=1);

namespace App\Core;

final class ContentFilter
{
    /** Not allowed on NexUse at all. A match holds the listing for review. */
    public const PROHIBITED = [
        'weapons'        => ['firearm', 'firearms', 'pistol', 'revolver', 'rifle', 'shotgun',
                             'ammunition', 'ammo', 'bullets', 'explosive', 'explosives',
                             'grenade', 'detonator', 't-56', 'air rifle'],
        'drugs'          => ['cannabis', 'ganja', 'kansa', 'marijuana', 'weed for sale',
                             'heroin', 'cocaine', 'ice drug', 'methamphetamine', 'crystal meth',
                             'mdma', 'ecstasy pills', 'kerala ganja'],
        'counterfeit'    => ['counterfeit', 'replica', 'first copy', 'master copy',
                             'fake brand', 'copy brand', 'duplicate brand'],
        'wildlife'       => ['ivory', 'elephant tusk', 'tusker', 'pangolin', 'turtle shell',
                             'star tortoise'],
        'documents'      => ['fake nic', 'fake passport', 'fake licence', 'fake license',
                             'fake certificate'],
        'medicine'       => ['prescription drugs', 'prescription pills', 'antibiotics for sale',
                             'sleeping pills'],
    ];

    /** Wording common in scams. A match flags the listing for a look. */
    public const SUSPICIOUS = [
        'advance payment' => ['pay in advance', 'advance payment', 'payment first',
                              'pay first', 'send money first', 'deposit first',
                              'pay before', 'full payment before', 'transfer before'],
        'untraceable payment' => ['western union', 'moneygram', 'gift card', 'gift cards',
                              'itunes card', 'google play card', 'bitcoin', 'crypto',
                              'usdt', 'ez cash only'],
        'pressure'        => ['urgent sale today only', 'act fast', 'first come first serve, pay now',
                              'limited time only', 'too good to miss'],
        'possibly stolen' => ['stolen', 'no questions asked', 'without documents',
                              'no papers', 'no receipt no box'],
        'off-site contact'=> ['whatsapp only', 'whatsapp me', 'viber me', 'telegram me',
                              'contact me outside', 'do not message here', 'dont message here',
                              "don't message here"],
    ];

    /**
     * Check one listing's text.
     *
     * @param  array<int, string> $fields Every free-text field the member wrote.
     * @return array{level: string, reasons: list<string>, matches: list<string>}
     */
    public static function check(array $fields): array
    {
        $text = mb_strtolower(implode("\n", array_map('strval', $fields)));

        $reasons = [];
        $matches = [];
        $level   = 'clear';

        foreach (self::PROHIBITED as $reason => $terms) {
            foreach ($terms as $term) {
                if (self::contains($text, $term)) {
                    $reasons[] = $reason;
                    $matches[] = $term;
                    $level     = 'held';
                    break;
                }
            }
        }

        foreach (self::SUSPICIOUS as $reason => $terms) {
            foreach ($terms as $term) {
                if (self::contains($text, $term)) {
                    $reasons[] = $reason;
                    $matches[] = $term;
                    $level     = $level === 'held' ? 'held' : 'flagged';
                    break;
                }
            }
        }

        /* Contact details in the description take the conversation off NexUse,
           where nothing is recorded and nobody can help. The chat exists for this. */
        if (preg_match('/(?:\+94|\b0)\s?7\d(?:[\s-]?\d){7}\b/', $text, $phone)) {
            $reasons[] = 'phone number in the text';
            $matches[] = trim($phone[0]);
            $level     = $level === 'held' ? 'held' : 'flagged';
        }

        if (preg_match('/[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}/', $text, $email)) {
            $reasons[] = 'email address in the text';
            $matches[] = $email[0];
            $level     = $level === 'held' ? 'held' : 'flagged';
        }

        return [
            'level'   => $level,
            'reasons' => array_values(array_unique($reasons)),
            'matches' => array_values(array_unique($matches)),
        ];
    }

    /**
     * The note an administrator reads beside the listing.
     *
     * @param array{level: string, reasons: list<string>, matches: list<string>} $result
     */
    public static function describe(array $result): string
    {
        if ($result['level'] === 'clear') {
            return '';
        }

        $note = ($result['level'] === 'held' ? 'Held automatically: ' : 'Flagged automatically: ')
            . implode(', ', $result['reasons'])
            . ' (matched "' . implode('", "', $result['matches']) . '").';

        return mb_substr($note, 0, 500);
    }

    /**
     * A whole-word, case-insensitive match. "ammo" must not match "hammock".
     */
    private static function contains(string $text, string $term): bool
    {
        $pattern = '/(?<![\p{L}\p{N}])' . str_replace('\ ', '\s+', preg_quote($term, '/')) . '(?![\p{L}\p{N}])/u';

        return (bool) preg_match($pattern, $text);
    }
}
