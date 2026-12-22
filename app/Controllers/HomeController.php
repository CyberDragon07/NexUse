<?php
/**
 * NexUse — home and information pages.
 *
 * MVC layer: Controller.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Category;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\Review;
use App\Models\User;

class HomeController extends Controller
{
    /**
     * The public landing page.
     */
    public function index(): void
    {
        $sections = [];

        foreach (['sell', 'rent', 'share', 'donate'] as $type) {
            $items = Listing::recentByType($type);

            if (!empty($items)) {
                $sections[$type] = $items;
            }
        }

        /* What Browse would show, per type. The condition is the one
           buildFilters() uses, so the figures on this page and the page they
           link to never disagree. */
        $available = [];

        foreach (['sell', 'rent', 'share', 'donate'] as $type) {
            $available[$type] = Listing::count(
                "listing_type = ? AND status IN ('available', 'reserved') AND is_hidden = 0
                 AND moderation_status IN ('clear', 'flagged')
                 AND user_id IN (SELECT user_id FROM users WHERE status = 'active')",
                [$type]
            );
        }

        /* Empty categories would send someone to a page with nothing on it. */
        $categories = array_values(array_filter(
            Category::withBrowsableCounts(),
            static fn (array $category): bool => (int) $category['listing_count'] > 0
        ));

        $this->view('home.index', [
            'pageTitle'  => 'Home',
            'navActive'  => 'home',
            'sections'   => $sections,
            'typeCounts' => $available,   // per type, for the type pills
            'categories' => array_slice($categories, 0, 8),
            'cities'     => User::topCities(6),
            // From this member's own recent searches; empty for guests.
            'forYou'     => Auth::check() ? \App\Models\Search::forYou((int) Auth::id()) : ['queries' => [], 'listings' => []],
            'rating'     => [
                'average' => Review::platformAverage(),
                'count'   => Review::count(),
            ],
            'stats'      => [
                'listings'  => array_sum($available),
                'members'   => User::count("role = 'member' AND status = 'active'"),
                'exchanges' => ItemRequest::completedCount(),
                'donations' => $available['donate'],
            ],
        ]);
    }

    /**
     * How the four exchange types work.
     */
    public function about(): void
    {
        $this->view('home.about', [
            'pageTitle' => 'How it works',
            'navActive' => 'about',
        ]);
    }
}
