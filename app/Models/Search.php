<?php
/**
 * NexUse — search helpers: suggestions, history and category guessing.
 *
 * MVC layer: Model. Owns `search_history`. Member 1.
 *
 * Three things that help a member find, or file, the right item:
 *
 *   suggest()        titles and categories matching what is being typed,
 *                    plus the member's own recent searches
 *   forYou()         listings matching what this member searched for before
 *   guessCategory()  which category a new listing probably belongs in
 *
 * guessCategory() is a plain scoring model, not an AI service. Every category
 * starts with a short list of telling words; on top of that it learns from the
 * titles of listings already filed in each category, so it improves as people
 * use the site. Nothing leaves the server.
 */

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

class Search
{
    /** How many past searches are kept per member. */
    public const HISTORY_KEEP = 20;

    /**
     * The words that give a category away, keyed by category slug. A category
     * an administrator adds later still works — it simply learns from its
     * listings alone.
     */
    private const KEYWORDS = [
        'electronics'         => ['phone', 'laptop', 'computer', 'tablet', 'ipad', 'iphone', 'samsung', 'tv', 'television',
                                  'monitor', 'camera', 'lens', 'charger', 'speaker', 'headphones', 'earbuds', 'printer',
                                  'router', 'keyboard', 'mouse', 'console', 'playstation', 'xbox', 'projector', 'drone', 'dslr'],
        'furniture'           => ['chair', 'table', 'desk', 'sofa', 'couch', 'bed', 'mattress', 'wardrobe', 'cupboard',
                                  'shelf', 'bookshelf', 'cabinet', 'drawer', 'stool', 'bench', 'almirah', 'dresser'],
        'books-stationery'    => ['book', 'books', 'textbook', 'novel', 'papers', 'notes', 'guide', 'dictionary',
                                  'stationery', 'pen', 'pencil', 'calculator', 'a/l', 'o/l', 'grade', 'exam', 'workbook'],
        'tools-equipment'     => ['drill', 'hammer', 'saw', 'grinder', 'ladder', 'spanner', 'wrench', 'toolkit', 'tool',
                                  'tools', 'mower', 'compressor', 'generator', 'welding', 'jack', 'pump', 'screwdriver',
                                  'mixer', 'trowel', 'wheelbarrow', 'pressure washer'],
        'clothing'            => ['shirt', 'tshirt', 't-shirt', 'dress', 'saree', 'sari', 'jacket', 'jeans', 'trousers',
                                  'shoes', 'uniform', 'frock', 'blouse', 'skirt', 'coat', 'sweater', 'sandals', 'kurta'],
        'sports-outdoor'      => ['cricket', 'bat', 'ball', 'football', 'tent', 'camping', 'bicycle', 'bike', 'cycle',
                                  'racket', 'badminton', 'tennis', 'gym', 'dumbbell', 'treadmill', 'hiking', 'backpack',
                                  'sleeping bag', 'swimming', 'carrom', 'helmet'],
        'kitchen-home'        => ['blender', 'mixer grinder', 'oven', 'microwave', 'rice cooker', 'kettle', 'fridge',
                                  'refrigerator', 'pan', 'pot', 'plates', 'cutlery', 'fan', 'iron', 'vacuum',
                                  'washing machine', 'gas cooker', 'curtains', 'lamp', 'toaster', 'baking'],
        'baby-kids'           => ['baby', 'pram', 'stroller', 'cot', 'crib', 'toy', 'toys', 'kids', 'children', 'child',
                                  'diaper', 'high chair', 'car seat', 'school bag', 'lego', 'doll', 'nursery'],
        'musical-instruments' => ['guitar', 'piano', 'keyboard piano', 'violin', 'drum', 'drums', 'flute', 'harmonium',
                                  'ukulele', 'amplifier', 'amp', 'microphone', 'tabla', 'synthesizer', 'saxophone'],
        'vehicles-parts'      => ['car', 'van', 'motorbike', 'motorcycle', 'scooter', 'tyre', 'tyres', 'tire', 'battery',
                                  'helmet', 'engine', 'three wheeler', 'tuk', 'bumper', 'mirror', 'alloy', 'wheel', 'rims'],
    ];

    /** Words too common to say anything about a category. */
    private const STOP = ['the', 'and', 'for', 'with', 'a', 'an', 'of', 'in', 'to', 'on', 'my', 'is', 'it', 'new',
                          'used', 'good', 'old', 'set', 'pair', 'sale', 'rent', 'free', 'like', 'very', 'condition',
                          'size', 'large', 'small', 'black', 'white', 'brand', 'original', 'working'];

    /* ------------------------------------------------------ suggestions -- */

    /**
     * Suggestions for the search box as someone types.
     *
     * @return list<array{label: string, kind: string, url: string}>
     */
    public static function suggest(string $query, ?int $userId): array
    {
        $query = trim($query);
        $out   = [];

        /* Their own recent searches first: the likeliest thing they want again. */
        if ($userId !== null) {
            $recent = Database::all(
                'SELECT query FROM search_history
                 WHERE user_id = ? AND query LIKE ?
                 ORDER BY searched_at DESC LIMIT 3',
                [$userId, '%' . $query . '%']
            );

            foreach ($recent as $row) {
                $out[] = ['label' => (string) $row['query'], 'kind' => 'recent',
                          'url' => url('/browse?q=' . rawurlencode((string) $row['query']))];
            }
        }

        if (mb_strlen($query) < 2) {
            return $out;
        }

        foreach (Database::all('SELECT category_id, name FROM categories WHERE name LIKE ? ORDER BY name LIMIT 2',
                               ['%' . $query . '%']) as $row) {
            $out[] = ['label' => (string) $row['name'], 'kind' => 'category',
                      'url' => url('/browse?category=' . (int) $row['category_id'])];
        }

        /* Listing titles that start with the query rank above ones that only contain it. */
        $titles = Database::all(
            "SELECT l.listing_id, l.title
             FROM listings l
             WHERE l.status IN ('available', 'reserved') AND l.is_hidden = 0
               AND l.moderation_status IN ('clear', 'flagged')
               AND " . Listing::OWNER_ACTIVE . "
               AND l.title LIKE ?
             ORDER BY (l.title LIKE ?) DESC, l.created_at DESC
             LIMIT 6",
            ['%' . $query . '%', $query . '%']
        );

        foreach ($titles as $row) {
            $out[] = ['label' => (string) $row['title'], 'kind' => 'listing',
                      'url' => url('/listings/' . (int) $row['listing_id'])];
        }

        return array_slice($out, 0, 10);
    }

    /* ---------------------------------------------------------- history -- */

    /**
     * Remember a search, keeping only the most recent few.
     */
    public static function record(int $userId, string $query): void
    {
        $query = mb_strtolower(trim(preg_replace('/\s+/', ' ', $query) ?? ''));

        if (mb_strlen($query) < 2) {
            return;
        }

        Database::run(
            'INSERT INTO search_history (user_id, query) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE searched_at = NOW()',
            [$userId, mb_substr($query, 0, 100)]
        );

        Database::run(
            'DELETE FROM search_history
             WHERE user_id = ? AND search_id NOT IN (
                 SELECT search_id FROM (
                     SELECT search_id FROM search_history WHERE user_id = ?
                     ORDER BY searched_at DESC LIMIT ' . self::HISTORY_KEEP . '
                 ) AS keep
             )',
            [$userId, $userId]
        );
    }

    /**
     * @return list<string>
     */
    public static function recent(int $userId, int $limit = 5): array
    {
        return array_map(
            static fn (array $r): string => (string) $r['query'],
            Database::all('SELECT query FROM search_history WHERE user_id = ? ORDER BY searched_at DESC LIMIT ' . (int) $limit,
                          [$userId])
        );
    }

    public static function clear(int $userId): void
    {
        Database::run('DELETE FROM search_history WHERE user_id = ?', [$userId]);
    }

    /**
     * Listings that match what this member searched for recently, newest
     * first, leaving out their own.
     *
     * @return array{queries: list<string>, listings: list<array<string, mixed>>}
     */
    public static function forYou(int $userId, int $limit = 4): array
    {
        $queries = self::recent($userId, 5);

        if (empty($queries)) {
            return ['queries' => [], 'listings' => []];
        }

        $match  = [];
        $params = [];

        foreach ($queries as $q) {
            $match[]  = '(l.title LIKE ? OR l.description LIKE ? OR c.name LIKE ?)';
            array_push($params, '%' . $q . '%', '%' . $q . '%', '%' . $q . '%');
        }

        $params[] = $userId;

        $listings = Database::all(
            "SELECT l.*, u.name AS owner_name, c.name AS category_name
             FROM listings l
             JOIN users u ON u.user_id = l.user_id
             LEFT JOIN categories c ON c.category_id = l.category_id
             WHERE (" . implode(' OR ', $match) . ")
               AND l.user_id <> ?
               AND l.status = 'available' AND l.is_hidden = 0
               AND l.moderation_status IN ('clear', 'flagged')
               AND " . Listing::OWNER_ACTIVE . "
             ORDER BY l.created_at DESC
             LIMIT " . (int) $limit,
            $params
        );

        return ['queries' => $queries, 'listings' => $listings];
    }

    /* ------------------------------------------------ category guessing -- */

    /**
     * Which category this text most likely belongs in.
     *
     * Scores each category by the starter keywords it contains (worth 3) and
     * by how often each word appears in titles already filed there (worth 1
     * per listing, capped), then picks the best. Returns null when nothing
     * scores, so the form never guesses wildly.
     *
     * @return array{category_id: int, name: string, confidence: string}|null
     */
    public static function guessCategory(string $title, string $description = ''): ?array
    {
        $text  = ' ' . mb_strtolower($title . ' ' . $title . ' ' . $description) . ' ';   // the title counts double
        $words = self::words($title . ' ' . $description);

        if (empty($words)) {
            return null;
        }

        $categories = Database::all('SELECT category_id, name, slug FROM categories');
        $scores     = [];

        foreach ($categories as $category) {
            $score = 0;

            foreach (self::KEYWORDS[$category['slug']] ?? [] as $keyword) {
                if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($keyword, '/') . '(?![\p{L}\p{N}])/u', $text)) {
                    $score += 3;
                }
            }

            $scores[(int) $category['category_id']] = $score;
        }

        /* What the site has learned: titles already filed in each category. */
        $learnWords   = array_slice($words, 0, 15);
        $placeholders = implode(' OR ', array_fill(0, count($learnWords), 'l.title LIKE ?'));
        $learned = Database::all(
            "SELECT l.category_id, l.title FROM listings l
             WHERE l.category_id IS NOT NULL AND ({$placeholders})
             LIMIT 300",
            array_map(static fn (string $w): string => '%' . $w . '%', $learnWords)
        );

        foreach ($learned as $row) {
            $titleWords = self::words((string) $row['title']);
            $overlap    = count(array_intersect($words, $titleWords));

            if ($overlap > 0 && isset($scores[(int) $row['category_id']])) {
                $scores[(int) $row['category_id']] += min(2, $overlap);
            }
        }

        arsort($scores);
        $bestId    = (int) array_key_first($scores);
        $best      = (int) ($scores[$bestId] ?? 0);
        $runnerUp  = (int) (array_values($scores)[1] ?? 0);

        if ($best < 2) {
            return null;
        }

        $name = '';
        foreach ($categories as $category) {
            if ((int) $category['category_id'] === $bestId) {
                $name = (string) $category['name'];
            }
        }

        return [
            'category_id' => $bestId,
            'name'        => $name,
            'confidence'  => $best >= 5 && $best >= $runnerUp * 2 ? 'high' : 'medium',
        ];
    }

    /**
     * The meaningful words in a piece of text.
     *
     * @return list<string>
     */
    private static function words(string $text): array
    {
        $parts = preg_split('/[^\p{L}\p{N}\/-]+/u', mb_strtolower($text)) ?: [];

        return array_values(array_unique(array_filter(
            $parts,
            static fn (string $w): bool => mb_strlen($w) >= 3 && !in_array($w, self::STOP, true) && !ctype_digit($w)
        )));
    }
}
