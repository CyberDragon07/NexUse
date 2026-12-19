<?php
/**
 * NexUse — browse and search listings.
 *
 * MVC layer: View. Member 1 · Read.
 *
 * Laid out like a shop rather than a form: a search box, the four exchange
 * types as tabs, one row of filter buttons, then the items as photo tiles
 * across the full width. Each filter button is a <details> element, so it
 * opens and closes without JavaScript; app.js (initShopFilters) only adds
 * "one open at a time", Escape, and tidier URLs. The whole row is one GET
 * form, so applying any one filter keeps all the others.
 *
 * The tiles are the shared listing card (partials/listing_card.php), restyled
 * inside .shop only (app.css §33), so other pages keep their fuller cards.
 *
 * @var list<array<string, mixed>>  $listings
 * @var list<array<string, mixed>>  $categories
 * @var array<string, mixed>        $filters
 * @var string                      $sort
 * @var int                         $total, $page, $pages
 * @var bool                        $hasFilters
 */

use App\Core\View;
use App\Models\Listing;

/** Rebuild the current query string with some values replaced. */
$browseUrl = static function (array $overrides = []) use ($filters, $sort): string {
    $query = array_filter([
        'q'         => $filters['keyword'],
        'type'      => $filters['type'],
        'category'  => $filters['category'],
        'condition' => $filters['condition'],
        'newness'   => $filters['newness'],
        'location'  => $filters['location'],
        'min_price' => $filters['min_price'],
        'max_price' => $filters['max_price'],
        'from'      => $filters['from'],
        'to'        => $filters['to'],
        'sort'      => $sort === 'newest' ? '' : $sort,
    ], static fn($v) => $v !== '' && $v !== null);

    $query = array_filter(array_merge($query, $overrides), static fn($v) => $v !== '' && $v !== null);

    return url('/browse' . (empty($query) ? '' : '?' . http_build_query($query)));
};

$categoryNames = [];
foreach ($categories as $c) {
    $categoryNames[(int) $c['category_id']] = (string) $c['name'];
}

$categoryName = !empty($filters['category']) ? ($categoryNames[(int) $filters['category']] ?? null) : null;
$rs = static fn($value): string => 'Rs ' . number_format((float) $value);

/* The heading says what is on screen: a search, a category, a type, or all. */
if ($filters['keyword'] !== '') {
    $heading = '“' . $filters['keyword'] . '”';
    $kicker  = 'Search results';
} elseif ($categoryName !== null) {
    $heading = $categoryName;
    $kicker  = $filters['type'] !== '' ? listing_type_label($filters['type']) : 'Category';
} elseif ($filters['type'] !== '') {
    $heading = listing_type_label($filters['type']);
    $kicker  = 'Browse';
} else {
    $heading = 'Browse items';
    $kicker  = 'Sell · rent · borrow · donate';
}

/* What each filter button says: its current value, or its name. */
$label = [
    'category'  => $categoryName ?? 'Category',
    'condition' => $filters['condition'] !== ''
        ? condition_label($filters['condition'])
        : ($filters['newness'] !== '' ? ucfirst($filters['newness']) . ' only' : 'Condition'),
    'price'     => match (true) {
        $filters['min_price'] !== '' && $filters['max_price'] !== '' => $rs($filters['min_price']) . ' – ' . $rs($filters['max_price']),
        $filters['min_price'] !== ''                                  => 'From ' . $rs($filters['min_price']),
        $filters['max_price'] !== ''                                  => 'Up to ' . $rs($filters['max_price']),
        default                                                       => 'Price',
    },
    'dates'     => $filters['from'] !== '' && $filters['to'] !== ''
        ? date('j M', (int) strtotime($filters['from'])) . ' – ' . date('j M', (int) strtotime($filters['to']))
        : 'Dates',
    'location'  => $filters['location'] !== '' ? 'In ' . $filters['location'] : 'Location',
];

$sorts = [];
if ($filters['keyword'] !== '') {
    $sorts['relevance'] = 'Best match';
}
$sorts += [
    'newest'     => 'Newest first',
    'oldest'     => 'Oldest first',
    'price_low'  => 'Price: low to high',
    'price_high' => 'Price: high to low',
    'rating'     => 'Owner rating',
    'title'      => 'Title A–Z',
];

/* Dates only mean something for items that come back. */
$showDates = $filters['type'] === '' || is_returnable($filters['type']);

/* One removable chip per filter in use. The type is left out: the tabs show it. */
$chips = [];
if ($filters['keyword'] !== '')   { $chips[] = ['q',         'Search: “' . $filters['keyword'] . '”']; }
if ($categoryName !== null)       { $chips[] = ['category',  $categoryName]; }
if ($filters['newness'] !== '')   { $chips[] = ['newness',   ucfirst($filters['newness']) . ' only']; }
if ($filters['condition'] !== '') { $chips[] = ['condition', condition_label($filters['condition'])]; }
if ($filters['location'] !== '')  { $chips[] = ['location',  'In ' . $filters['location']]; }
if ($filters['min_price'] !== '') { $chips[] = ['min_price', 'From ' . $rs($filters['min_price'])]; }
if ($filters['max_price'] !== '') { $chips[] = ['max_price', 'Up to ' . $rs($filters['max_price'])]; }
if ($filters['from'] !== '')      { $chips[] = ['from',      'Free ' . short_date($filters['from']) . ' – ' . short_date($filters['to'])]; }

$chevron = '<svg class="fpill-chev" viewBox="0 0 12 12" aria-hidden="true" fill="none" stroke="currentColor"'
         . ' stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4.5 6 7.5l3-3"/></svg>';
?>

<div class="shop">

  <?php /* The banner: heading and search over a darkened photo — parcels being
           packed, or a volunteer with donations on the Donation tab (app.css
           §34, img/photos). The search
           box sits outside the filter form but belongs to it through
           form="shop-filters", so searching keeps every filter in use. */ ?>
  <section class="shop-hero<?= $filters['type'] === 'donate' ? ' shop-hero-donate' : '' ?>">
  <div class="shop-hero-text">
  <header class="shop-head">
    <div class="shop-title">
      <p class="shop-kicker"><?= e($kicker) ?></p>
      <h1><?= e($heading) ?></h1>
      <p class="shop-count" aria-live="polite">
        <?= $total === 0 ? 'No items' : number_format($total) . ' item' . ($total === 1 ? '' : 's') ?>
      </p>
    </div>
    <?php if (is_logged_in()): ?>
      <a class="btn shop-post" href="<?= url('/listings/create') ?>">+ Post an item</a>
    <?php endif; ?>
  </header>

    <div class="shop-search" role="search">
      <div class="shop-search-field">
        <svg class="shop-search-icon" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor"
             stroke-width="1.8" stroke-linecap="round"><circle cx="8.5" cy="8.5" r="5.75"/><path d="m13 13 4.5 4.5"/></svg>
        <label for="q" class="sr-only">Search items</label>
        <input type="search" id="q" name="q" form="shop-filters" value="<?= e($filters['keyword']) ?>"
               placeholder="Search for anything — a drill, a pram, textbooks…" autocomplete="off" data-suggest>
      </div>
      <button type="submit" form="shop-filters" class="btn shop-search-go">Search</button>
    </div>
  </div>
  </section>

  <form id="shop-filters" class="shop-filters" method="get" action="<?= url('/browse') ?>" data-shop-filters>
    <?php if ($filters['type'] !== ''): ?>
      <input type="hidden" name="type" value="<?= e($filters['type']) ?>">
    <?php endif; ?>

    <nav class="shop-types" aria-label="Exchange type">
      <a href="<?= $browseUrl(['type' => null, 'page' => null]) ?>"
         class="<?= $filters['type'] === '' ? 'is-on' : '' ?>" <?= $filters['type'] === '' ? 'aria-current="page"' : '' ?>>All</a>
      <?php foreach (Listing::TYPES as $t): ?>
        <?php /* Dates only apply to items that come back, so they are dropped
                 when switching to For sale or Donation. */ ?>
        <a href="<?= $browseUrl(['type' => $t, 'page' => null] + (is_returnable($t) ? [] : ['from' => null, 'to' => null])) ?>"
           class="<?= $filters['type'] === $t ? 'is-on' : '' ?>" <?= $filters['type'] === $t ? 'aria-current="page"' : '' ?>>
          <?= e(listing_type_label($t)) ?>
        </a>
      <?php endforeach; ?>
    </nav>

    <div class="shop-bar">

      <?php /* ----------------------------------------------- Category -- */ ?>
      <details class="fpill<?= $categoryName !== null ? ' is-set' : '' ?>">
        <summary><?= e($label['category']) ?><?= $chevron ?></summary>
        <div class="fpill-panel" role="group" aria-label="Category">
          <p class="fpill-title">Category</p>
          <div class="fopt-list">
            <label class="fopt">
              <input type="radio" name="category" value="" data-auto-submit <?= empty($filters['category']) ? 'checked' : '' ?>>
              <span>All categories</span>
            </label>
            <?php foreach ($categories as $c): ?>
              <label class="fopt">
                <input type="radio" name="category" value="<?= (int) $c['category_id'] ?>" data-auto-submit
                       <?= (int) $filters['category'] === (int) $c['category_id'] ? 'checked' : '' ?>>
                <span><?= e($c['name']) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="fpill-foot no-js-only"><button type="submit" class="btn btn-sm">Apply</button></div>
        </div>
      </details>

      <?php /* ---------------------------------------------- Condition -- */ ?>
      <details class="fpill<?= $filters['condition'] !== '' || $filters['newness'] !== '' ? ' is-set' : '' ?>">
        <summary><?= e($label['condition']) ?><?= $chevron ?></summary>
        <div class="fpill-panel" role="group" aria-label="Condition">
          <p class="fpill-title">New or used</p>
          <div class="fopt-row">
            <?php foreach (['' => 'Either', 'new' => 'New', 'used' => 'Used'] as $value => $text): ?>
              <label class="fopt fopt-seg">
                <input type="radio" name="newness" value="<?= e($value) ?>" data-auto-submit
                       <?= $filters['newness'] === $value ? 'checked' : '' ?>>
                <span><?= e($text) ?></span>
              </label>
            <?php endforeach; ?>
          </div>

          <p class="fpill-title">Condition</p>
          <div class="fopt-list">
            <label class="fopt">
              <input type="radio" name="condition" value="" data-auto-submit <?= $filters['condition'] === '' ? 'checked' : '' ?>>
              <span>Any condition</span>
            </label>
            <?php foreach (Listing::CONDITIONS as $cond): ?>
              <label class="fopt">
                <input type="radio" name="condition" value="<?= e($cond) ?>" data-auto-submit
                       <?= $filters['condition'] === $cond ? 'checked' : '' ?>>
                <span>
                  <span class="cond-dot cond-<?= e($cond) ?>" aria-hidden="true"></span>
                  <?= e(condition_label($cond)) ?>
                  <small><?= e(condition_meaning($cond)) ?></small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="fpill-foot no-js-only"><button type="submit" class="btn btn-sm">Apply</button></div>
        </div>
      </details>

      <?php /* -------------------------------------------------- Price -- */ ?>
      <details class="fpill<?= $filters['min_price'] !== '' || $filters['max_price'] !== '' ? ' is-set' : '' ?>">
        <summary><?= e($label['price']) ?><?= $chevron ?></summary>
        <div class="fpill-panel" role="group" aria-label="Price">
          <p class="fpill-title">Price (Rs)</p>
          <div class="fpill-pair">
            <div>
              <label for="min_price">Min</label>
              <input type="number" id="min_price" name="min_price" min="0" step="100" inputmode="numeric"
                     value="<?= e($filters['min_price']) ?>" placeholder="0">
            </div>
            <span class="fpill-dash" aria-hidden="true">–</span>
            <div>
              <label for="max_price">Max</label>
              <input type="number" id="max_price" name="max_price" min="0" step="100" inputmode="numeric"
                     value="<?= e($filters['max_price']) ?>" placeholder="Any">
            </div>
          </div>
          <p class="fpill-hint">Free items (borrow and donate) have no price, so a price filter leaves them out.</p>
          <div class="fpill-foot">
            <?php if ($filters['min_price'] !== '' || $filters['max_price'] !== ''): ?>
              <a class="fpill-clear" href="<?= $browseUrl(['min_price' => null, 'max_price' => null, 'page' => null]) ?>">Clear</a>
            <?php endif; ?>
            <button type="submit" class="btn btn-sm">Show items</button>
          </div>
        </div>
      </details>

      <?php /* -------------------------------------------------- Dates -- */ ?>
      <?php if ($showDates): ?>
        <details class="fpill<?= $filters['from'] !== '' ? ' is-set' : '' ?>">
          <summary><?= e($label['dates']) ?><?= $chevron ?></summary>
          <div class="fpill-panel" role="group" aria-label="Dates">
            <p class="fpill-title">Free on these dates</p>
            <div class="fpill-stack">
              <div>
                <label for="from">From</label>
                <input type="date" id="from" name="from" min="<?= date('Y-m-d') ?>" value="<?= e($filters['from']) ?>">
              </div>
              <div>
                <label for="to">Until</label>
                <input type="date" id="to" name="to" min="<?= date('Y-m-d') ?>" value="<?= e($filters['to']) ?>">
              </div>
            </div>
            <p class="fpill-hint">Shows only rentals and loans with nothing booked on those dates.</p>
            <div class="fpill-foot">
              <?php if ($filters['from'] !== ''): ?>
                <a class="fpill-clear" href="<?= $browseUrl(['from' => null, 'to' => null, 'page' => null]) ?>">Clear</a>
              <?php endif; ?>
              <button type="submit" class="btn btn-sm">Show items</button>
            </div>
          </div>
        </details>
      <?php endif; ?>

      <?php /* ----------------------------------------------- Location -- */ ?>
      <?php /* Guests do not see item locations, so they cannot search by one
               either — otherwise the filter would give away what the page hides. */ ?>
      <?php if (is_logged_in()): ?>
        <details class="fpill<?= $filters['location'] !== '' ? ' is-set' : '' ?>">
          <summary><?= e($label['location']) ?><?= $chevron ?></summary>
          <div class="fpill-panel" role="group" aria-label="Location">
            <p class="fpill-title">Location</p>
            <label for="location" class="sr-only">Town or city</label>
            <input type="text" id="location" name="location" value="<?= e($filters['location']) ?>" placeholder="Colombo">
            <div class="fpill-foot">
              <?php if ($filters['location'] !== ''): ?>
                <a class="fpill-clear" href="<?= $browseUrl(['location' => null, 'page' => null]) ?>">Clear</a>
              <?php endif; ?>
              <button type="submit" class="btn btn-sm">Show items</button>
            </div>
          </div>
        </details>
      <?php else: ?>
        <a class="fpill-link" href="<?= url('/login') ?>" title="Sign in to search by area">
          <svg viewBox="0 0 16 16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3.5" y="7" width="9" height="6.5" rx="1.3"/><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2"/></svg>
          Location
        </a>
      <?php endif; ?>

      <?php /* --------------------------------------------------- Sort -- */ ?>
      <details class="fpill fpill-sort">
        <summary><span class="fpill-sort-k">Sort:</span> <?= e($sorts[$sort] ?? 'Newest first') ?><?= $chevron ?></summary>
        <div class="fpill-panel" role="group" aria-label="Sort by">
          <p class="fpill-title">Sort by</p>
          <div class="fopt-list">
            <?php foreach ($sorts as $value => $text): ?>
              <label class="fopt">
                <input type="radio" name="sort" value="<?= e($value) ?>" data-auto-submit <?= $sort === $value ? 'checked' : '' ?>>
                <span><?= e($text) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="fpill-foot no-js-only"><button type="submit" class="btn btn-sm">Apply</button></div>
        </div>
      </details>
    </div>
  </form>

  <?php if (!empty($chips)): ?>
    <div class="shop-chips">
      <?php foreach ($chips as [$key, $text]): ?>
        <?php $remove = $key === 'from' ? ['from' => null, 'to' => null] : [$key => null]; ?>
        <a class="shop-chip" href="<?= $browseUrl($remove + ['page' => null]) ?>">
          <?= e($text) ?><span class="shop-chip-x" aria-hidden="true">×</span>
          <span class="sr-only">Remove this filter</span>
        </a>
      <?php endforeach; ?>
      <a class="shop-chip-clear" href="<?= $browseUrl(['q' => null, 'category' => null, 'newness' => null, 'condition' => null,
                                                        'location' => null, 'min_price' => null, 'max_price' => null,
                                                        'from' => null, 'to' => null, 'page' => null]) ?>">Clear all</a>
    </div>
  <?php endif; ?>

  <?php if (empty($listings)): ?>
    <div class="shop-empty">
      <img src="<?= e(asset('img/browse/empty-search.svg')) ?>" alt="" width="220" height="170">
      <h2>Nothing matches that</h2>
      <p>Try a broader search, or remove a filter to see more.</p>
      <a class="btn btn-secondary" href="<?= url('/browse') ?>">See everything</a>
    </div>
  <?php else: ?>
    <div class="listing-grid shop-grid">
      <?php foreach ($listings as $item): ?>
        <?php View::partial('partials.listing_card', ['item' => $item]); ?>
      <?php endforeach; ?>
    </div>

    <?php if ($pages > 1): ?>
      <nav class="pagination shop-pages" aria-label="Pages">
        <?php if ($page > 1): ?>
          <a href="<?= $browseUrl(['page' => $page - 1]) ?>" rel="prev">← Previous</a>
        <?php else: ?>
          <span class="disabled">← Previous</span>
        <?php endif; ?>

        <?php for ($p = 1; $p <= $pages; $p++): ?>
          <?php if ($p === $page): ?>
            <span class="current" aria-current="page"><?= $p ?></span>
          <?php else: ?>
            <a href="<?= $browseUrl(['page' => $p]) ?>"><?= $p ?></a>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $pages): ?>
          <a href="<?= $browseUrl(['page' => $page + 1]) ?>" rel="next">Next →</a>
        <?php else: ?>
          <span class="disabled">Next →</span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>

</div>
