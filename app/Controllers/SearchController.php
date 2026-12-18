<?php
/**
 * NexUse — search helpers for the browser.
 *
 * MVC layer: Controller. Member 1.
 *
 * Small JSON endpoints app.js calls while somebody types, plus clearing your
 * own search history. The pages themselves stay in ListingController.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\Search;

class SearchController extends Controller
{
    /**
     * GET /search/suggest?q=… — suggestions for the search box.
     */
    public function suggest(): void
    {
        $this->json(['suggestions' => Search::suggest(mb_substr(Request::queryString('q'), 0, 60), Auth::id())]);
    }

    /**
     * GET /search/category?title=…&description=… — the likely category for a
     * listing being written.
     */
    public function category(): void
    {
        Auth::requireLogin();

        $this->json(['guess' => Search::guessCategory(
            mb_substr(Request::queryString('title'), 0, 150),
            mb_substr(Request::queryString('description'), 0, 1000)
        )]);
    }

    /**
     * Forget my search history.
     */
    public function clearHistory(): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/');
        $this->verifyCsrf();

        Search::clear((int) $user['user_id']);

        $this->flash('success', 'Your search history is cleared.');
        $this->back('/');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function json(array $data): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data);
        exit;
    }
}
