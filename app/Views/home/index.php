<?php
/**
 * NexUse — home page.
 *
 * MVC layer: View.
 *
 * Laid out as a community marketplace: a hero with the search and the photo,
 * a type and category bar over the listings, how it works, why NexUse, and
 * the platform's figures in a dark banner. Everything is styled under .hm
 * (app.css §38), so no other page is touched.
 *
 * @var array<string, int>                        $stats
 * @var array<string, int>                        $typeCounts  Browsable items per type
 * @var array<string, list<array<string, mixed>>> $sections
 * @var list<array<string, mixed>>                $categories  Non-empty, busiest first
 * @var list<array<string, mixed>>                $cities      Where the members are
 * @var array{average: float|null, count: int}    $rating      Across the platform
 */

use App\Core\View;
use App\Models\ListingImage;

$typeCounts ??= [];

$sectionMeta = [
    'sell'   => ['For sale',  'Second-hand items looking for a new owner.'],
    'rent'   => ['For rent',  'Borrow it for a few days instead of buying it.'],
    'share'  => ['To borrow', 'Free to borrow, returned when you are done.'],
    'donate' => ['Donations', 'Given away free to whoever needs them.'],
];

/* The type pills over the listings, each with its colour dot. */
$typePills = [
    'sell'   => 'For sale',
    'rent'   => 'For rent',
    'share'  => 'To borrow',
    'donate' => 'Donations',
];

/* Small line icons, drawn here so the page needs no icon library. */
$icons = [
    'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m16 16 4 4"/>',
    'arrow'    => '<path d="M7 7h10v10"/><path d="M7 17 17 7"/>',
    'plus'     => '<circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>',
    'pin'      => '<path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
    'grid'     => '<rect x="4" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.5"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.5"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.5"/>',
    'camera'   => '<path d="M4 8.5h3l1.6-2.5h6.8L17 8.5h3V19H4z"/><circle cx="12" cy="13.3" r="3.3"/>',
    'chat'     => '<path d="M5 18.5V6.5h14v9H9z"/><path d="M9 10h6M9 12.8h4"/>',
    'handshake'=> '<path d="m3 11 4-4 4 2 2-1 4 0 4 4"/><path d="m7 7 0 6 5 5 2-2 2 2 3-3-5-5"/><path d="m11 9 3 3"/>',
    'star'     => '<path d="m12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8z"/>',
    'leaf'     => '<path d="M5 19c0-8 5-13 14-14-1 9-6 14-14 14z"/><path d="M5 19 13 11"/>',
    'tag'      => '<path d="M4 12V4h8l8 8-8 8z"/><circle cx="8.5" cy="8.5" r="1.4"/>',
    /* Categories */
    'laptop'   => '<rect x="5" y="5" width="14" height="10" rx="1.5"/><path d="M3 19h18"/>',
    'chair'    => '<path d="M7 11V5h10v6"/><path d="M5 11h14v4H5z"/><path d="M7 15v4M17 15v4"/>',
    'book'     => '<path d="M4 5.5c3-1 5.5-1 8 .8 2.5-1.8 5-1.8 8-.8V19c-3-1-5.5-1-8 .8-2.5-1.8-5-1.8-8-.8z"/><path d="M12 6.3v13.5"/>',
    'wrench'   => '<path d="M14.5 5.5a4 4 0 0 0 4.9 5L12 18a2.1 2.1 0 0 1-3-3l7.5-7.4a4 4 0 0 0-2-2.1z"/>',
    'shirt'    => '<path d="m8 4-4 3 2 4 2-1v10h8V10l2 1 2-4-4-3c-.5 1.5-2 2.5-4 2.5S8.5 5.5 8 4z"/>',
    'ball'     => '<circle cx="12" cy="12" r="8"/><path d="M4.5 9.5c5 1 10 1 15 0M4.5 14.5c5-1 10-1 15 0"/>',
    'kettle'   => '<path d="M6 19h12l-1-9H7z"/><path d="M8 10c0-3 1.8-5 4-5s4 2 4 5"/><path d="M17 12.5h2.5V16H18"/>',
    'blocks'   => '<rect x="4" y="12" width="7" height="7" rx="1"/><rect x="13" y="12" width="7" height="7" rx="1"/><rect x="8.5" y="5" width="7" height="7" rx="1"/>',
    'guitar'   => '<path d="m14 10 5-5M17.5 3.5l3 3"/><circle cx="9" cy="15" r="5"/><circle cx="9" cy="15" r="1.4"/>',
    'bike'     => '<circle cx="6" cy="16" r="3.5"/><circle cx="18" cy="16" r="3.5"/><path d="M6 16l4-7h5l3 7M10 9l2 7h-6M14 6h2.5"/>',
];

$icon = static function (string $name, string $class = 'hm-icon') use ($icons): string {
    return '<svg class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"'
         . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($icons[$name] ?? $icons['tag']) . '</svg>';
};

/* A category's icon, guessed from its name, so a new category still gets one. */
$categoryIcon = static function (string $name): string {
    $n = strtolower($name);
    foreach ([
        'electr' => 'laptop', 'furnit' => 'chair', 'book' => 'book', 'tool' => 'wrench',
        'cloth' => 'shirt', 'sport' => 'ball', 'kitchen' => 'kettle', 'home' => 'kettle',
        'baby' => 'blocks', 'kid' => 'blocks', 'toy' => 'blocks', 'music' => 'guitar',
        'vehicle' => 'bike', 'bike' => 'bike',
    ] as $needle => $iconName) {
        if (str_contains($n, $needle)) {
            return $iconName;
        }
    }

    return 'tag';
};

$price = static function (array $item): string {
    return match ((string) $item['listing_type']) {
        'sell'  => money($item['price']),
        'rent'  => money($item['price']) . ' / day',
        default => 'Free',
    };
};

/* Two real listings float over the photo: a rental and a donation where there
   are some, otherwise whatever is newest. */
$floating = [];
foreach (['rent', 'donate', 'sell', 'share'] as $t) {
    if (!empty($sections[$t][0]) && count($floating) < 2) {
        $floating[] = $sections[$t][0];
    }
}

/* The four steps of an exchange. */
$steps = [
    ['camera',    'Post what you have',      'A photo, a few words, and whether it is for sale, for rent, to borrow or a gift.'],
    ['chat',      'Someone asks for it',     'They send a request with a message, and the dates if they are borrowing it.'],
    ['handshake', 'You agree and hand over', 'You accept or decline. Nothing is automatic, and you arrange the handover yourselves.'],
    ['star',      'You rate each other',     'Once it is done, both sides leave a review, which is what the next person relies on.'],
];

$hasRating = $rating['average'] !== null && $rating['count'] > 0;
?>

<div class="hm">

<?php /* ------------------------------------------------------------ hero -- */ ?>
<section class="hm-hero">
  <?php /* The soft colour glows, clipped in their own layer so the search
           suggestions can still drop below the banner. */ ?>
  <span class="hm-hero-bg" aria-hidden="true"><span class="hm-glow hm-glow-a"></span><span class="hm-glow hm-glow-b"></span></span>

  <div class="hm-hero-copy">
    <p class="hm-kicker"><span class="hm-pulse" aria-hidden="true"></span>A circular marketplace for Sri Lanka</p>

    <h1>The things you stopped using are <span class="hm-accent">exactly what someone else needs.</span></h1>

    <p class="hm-lead">
      NexUse is one place to sell, rent, lend or donate what is sitting idle in your home —
      instead of four different apps, or a cupboard nobody opens.
    </p>

    <?php /* The main way in: search across every exchange type. */ ?>
    <form class="hm-search" method="get" action="<?= url('/browse') ?>" role="search">
      <label class="sr-only" for="hero-type">Exchange type</label>
      <select id="hero-type" name="type">
        <option value="">All types</option>
        <?php foreach ($typePills as $t => $label): ?>
          <option value="<?= e($t) ?>"><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>

      <label class="sr-only" for="hero-q">What are you looking for?</label>
      <input type="search" id="hero-q" name="q" placeholder="Laptop, drill, textbooks, free items…"
             autocomplete="off" data-suggest>

      <button type="submit" aria-label="Search"><?= $icon('search') ?></button>
    </form>

    <div class="hm-popular">
      <span>Popular:</span>
      <a href="<?= url('/browse?q=laptop') ?>">laptop</a>
      <a href="<?= url('/browse?q=bicycle') ?>">bicycle</a>
      <a href="<?= url('/browse?q=textbooks') ?>">textbooks</a>
      <a href="<?= url('/browse?type=donate') ?>">free donations</a>
    </div>

    <div class="hm-ctas">
      <a class="hm-btn hm-btn-primary" href="#marketplace">Explore the marketplace <?= $icon('arrow') ?></a>
      <?php if (is_logged_in()): ?>
        <a class="hm-btn hm-btn-light" href="<?= url('/listings/create') ?>"><?= $icon('plus') ?> Post an item</a>
      <?php else: ?>
        <a class="hm-btn hm-btn-light" href="<?= url('/register') ?>"><?= $icon('plus') ?> Create an account</a>
      <?php endif; ?>
    </div>

    <dl class="hm-trust">
      <div>
        <dt>Items on NexUse</dt>
        <dd><?= number_format($stats['listings']) ?></dd>
      </div>
      <?php if ($hasRating): ?>
        <div>
          <dt>Member rating</dt>
          <dd class="hm-green"><?= e(number_format((float) $rating['average'], 1)) ?>/5</dd>
        </div>
      <?php else: ?>
        <div>
          <dt>Exchanges completed</dt>
          <dd class="hm-green"><?= number_format($stats['exchanges']) ?></dd>
        </div>
      <?php endif; ?>
      <div>
        <dt>Listed as donations</dt>
        <dd><?= number_format($stats['donations']) ?></dd>
      </div>
    </dl>
  </div>

  <?php /* The photo: two people opening something they found here, with two
           real listings floating over it. */ ?>
  <div class="hm-hero-visual">
    <div class="hm-photo">
      <img src="<?= e(asset('img/photos/home-exchange.jpg')) ?>" alt="" width="1400" height="910">
    </div>

    <?php foreach ($floating as $i => $item): ?>
      <?php $thumb = ListingImage::primaryPath((int) $item['listing_id']); ?>
      <a class="hm-float hm-float-<?= $i + 1 ?>" href="<?= url('/listings/' . (int) $item['listing_id']) ?>">
        <span class="hm-float-thumb hm-tint-<?= e($item['listing_type']) ?>">
          <?php if ($thumb !== null): ?>
            <img src="<?= url($thumb) ?>" alt="">
          <?php else: ?>
            <?= $icon($categoryIcon((string) ($item['category_name'] ?? ''))) ?>
          <?php endif; ?>
        </span>
        <span class="hm-float-text">
          <span class="hm-type hm-type-<?= e($item['listing_type']) ?>"><?= e(listing_type_label((string) $item['listing_type'])) ?></span>
          <strong><?= e(excerpt((string) $item['title'], 30)) ?></strong>
          <span class="hm-float-price"><?= e($price($item)) ?></span>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
</section>

<?php /* -------------------------------------------- marketplace: the bar -- */ ?>
<div id="marketplace" class="hm-market">
  <div class="hm-bar">
    <nav class="hm-pills" aria-label="Exchange types">
      <a class="hm-pill is-active" href="<?= url('/browse') ?>">All items</a>
      <?php foreach ($typePills as $t => $label): ?>
        <a class="hm-pill" href="<?= url('/browse?type=' . $t) ?>">
          <span class="hm-dot hm-dot-<?= e($t) ?>" aria-hidden="true"></span><?= e($label) ?>
          <?php if (isset($typeCounts[$t])): ?>
            <span class="hm-pill-count"><?= number_format((int) $typeCounts[$t]) ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <a class="hm-bar-link" href="<?= url('/browse') ?>">Browse all <?= number_format($stats['listings']) ?> items &rarr;</a>
  </div>

  <?php if (!empty($categories)): ?>
    <?php /* Categories that have something in them, busiest first — an empty
             one would send someone to a page with nothing on it. */ ?>
    <nav class="hm-cats" aria-label="Categories">
      <a class="hm-cat is-active" href="<?= url('/browse') ?>"><?= $icon('grid') ?>All</a>
      <?php foreach ($categories as $category): ?>
        <a class="hm-cat" href="<?= url('/browse?category=' . (int) $category['category_id']) ?>">
          <?= $icon($categoryIcon((string) $category['name'])) ?>
          <?= e($category['name']) ?>
          <span class="hm-cat-count"><?= number_format((int) $category['listing_count']) ?></span>
        </a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>

  <?php /* Picked from what this member searched for before. */ ?>
  <?php if (!empty($forYou['listings'])): ?>
    <section class="hm-section">
      <div class="hm-section-head">
        <div>
          <h2>Picked for you</h2>
          <p>
            Because you searched for
            <?= e(implode(', ', array_map(static fn (string $q): string => '“' . $q . '”', array_slice($forYou['queries'], 0, 3)))) ?>.
          </p>
        </div>
        <form method="post" action="<?= url('/search/history/clear') ?>">
          <?= csrf_field() ?>
          <button type="submit" class="hm-link-btn">Clear my search history</button>
        </form>
      </div>
      <div class="listing-grid">
        <?php foreach ($forYou['listings'] as $item): ?>
          <?php View::partial('partials.listing_card', ['item' => $item]); ?>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>

  <?php foreach ($sections as $type => $items): ?>
    <?php [$heading, $blurb] = $sectionMeta[$type]; ?>

    <?php if ($type === 'donate'): ?>
      <?php /* Before the donations: a band asking for more of them. */ ?>
      <section class="photo-band photo-band-donate hm-band">
        <div class="photo-band-text">
          <p class="photo-band-kicker">Donate</p>
          <h2>Too good to throw away?</h2>
          <p>Give it to someone nearby who needs it. Post it as a donation — it takes a minute, and it costs nothing.</p>
          <div class="btn-row">
            <a class="btn" href="<?= is_logged_in() ? url('/listings/create?type=donate') : url('/register') ?>">Donate an item</a>
            <a class="btn btn-light" href="<?= url('/browse?type=donate') ?>">See what is being given away</a>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <section class="hm-section">
      <div class="hm-section-head">
        <div>
          <h2><span class="hm-dot hm-dot-<?= e($type) ?>" aria-hidden="true"></span><?= e($heading) ?></h2>
          <p><?= e($blurb) ?></p>
        </div>
        <a href="<?= url('/browse?type=' . $type) ?>">See all <?= e(strtolower($heading)) ?> &rarr;</a>
      </div>

      <div class="listing-grid">
        <?php foreach ($items as $item): ?>
          <?php View::partial('partials.listing_card', ['item' => $item]); ?>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>

  <?php if (empty($sections)): ?>
    <div class="hm-empty">
      <span class="hm-empty-icon"><?= $icon('search') ?></span>
      <h3>Nothing listed yet</h3>
      <p>Be the first to post something you no longer use.</p>
      <a class="hm-btn hm-btn-primary" href="<?= is_logged_in() ? url('/listings/create') : url('/register') ?>">Post an item</a>
    </div>
  <?php endif; ?>
</div>

<?php /* ---------------------------------------------------- how it works -- */ ?>
<section class="hm-panel">
  <div class="hm-panel-head">
    <span class="hm-eyebrow">Simple &amp; local</span>
    <h2>How NexUse works</h2>
    <p>Four steps, from a cupboard nobody opens to someone who needs it.
       <a href="<?= url('/about') ?>">The full process &rarr;</a></p>
  </div>

  <ol class="hm-steps">
    <?php foreach ($steps as $i => [$iconName, $title, $text]): ?>
      <li class="hm-step hm-step-<?= $i + 1 ?>">
        <span class="hm-step-icon"><?= $icon($iconName) ?></span>
        <span class="hm-step-no" aria-hidden="true"><?= sprintf('%02d', $i + 1) ?></span>
        <h3><?= e($title) ?></h3>
        <p><?= e($text) ?></p>
      </li>
    <?php endforeach; ?>
  </ol>
</section>

<?php /* ------------------------------------------------------- why NexUse -- */ ?>
<section class="hm-why">
  <div class="hm-why-card">
    <span class="hm-why-icon hm-why-blue">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
           stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="12" cy="12" r="9"/><path d="M15 9.5C14.2 8.6 13.2 8.2 12 8.2c-2 0-3 1-3 2.1 0 2.8 6 1.4 6 4.2 0 1.2-1.1 2.3-3 2.3-1.3 0-2.4-.5-3.1-1.4"/><path d="M12 6.6v1.6M12 15.8v1.6"/>
      </svg>
    </span>
    <h3>No fees, no commission</h3>
    <p>
      NexUse takes nothing from what you sell, rent or give away. It is paid for by
      donations, and there are no adverts anywhere on it.
    </p>
  </div>

  <div class="hm-why-card">
    <span class="hm-why-icon hm-why-amber"><?= $icon('star', '') ?></span>
    <h3>A reputation you can check</h3>
    <p>
      <?php if ($hasRating): ?>
        Both sides review each other once an exchange is finished —
        <strong><?= e(number_format((float) $rating['average'], 1)) ?> out of 5</strong>
        across <?= number_format((int) $rating['count']) ?> reviews so far. Every member's
        rating is on their profile before you agree to anything.
      <?php else: ?>
        Both sides review each other once an exchange is finished, and every member's
        rating sits on their profile before you agree to anything.
      <?php endif; ?>
    </p>
  </div>

  <div class="hm-why-card">
    <span class="hm-why-icon hm-why-green">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
           stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M12 3.5 19 6v5.6c0 4-2.9 7.3-7 8.9-4.1-1.6-7-4.9-7-8.9V6z"/><path d="m9.2 12.2 2 2 3.6-3.9"/>
      </svg>
    </span>
    <h3>You stay in control</h3>
    <p>
      Nothing is automatic. You accept or decline every request, you arrange the handover
      yourselves, and anything that goes wrong can be reported to an administrator.
    </p>
  </div>
</section>

<?php if (!empty($cities)): ?>
  <p class="hm-cities">
    <span class="hm-cities-label"><?= $icon('pin') ?>Members are posting from</span>
    <?php foreach ($cities as $city): ?>
      <span class="hm-city">
        <?= e($city['city']) ?>
        <?php /* The count only earns its place once a town has more than one. */ ?>
        <?php if ((int) $city['members'] > 1): ?>
          <span class="hm-cat-count"><?= (int) $city['members'] ?></span>
        <?php endif; ?>
      </span>
    <?php endforeach; ?>
  </p>
<?php endif; ?>

<?php /* --------------------------------------------------------- impact -- */ ?>
<section class="hm-impact">
  <span class="hm-impact-glow" aria-hidden="true"></span>
  <div class="hm-impact-copy">
    <span class="hm-impact-kicker"><?= $icon('leaf') ?>What NexUse has done so far</span>
    <h2>Keeping good things in use, across Sri Lanka</h2>
    <p>
      Every item sold, rented, lent or given away here stays in someone's home
      instead of a cupboard, or a landfill.
    </p>
    <a class="hm-btn hm-btn-primary" href="<?= is_logged_in() ? url('/listings/create') : url('/register') ?>">
      <?= is_logged_in() ? 'Post an item' : 'Join NexUse' ?> <?= $icon('arrow') ?>
    </a>
  </div>

  <div class="hm-impact-stats">
    <div class="hm-impact-stat">
      <strong class="hm-c-green"><?= number_format($stats['exchanges']) ?></strong>
      <span>Exchanges completed</span>
    </div>
    <div class="hm-impact-stat">
      <strong class="hm-c-teal"><?= number_format($stats['members']) ?></strong>
      <span>Active members</span>
    </div>
    <div class="hm-impact-stat">
      <strong><?= number_format((int) $rating['count']) ?></strong>
      <span>Reviews written</span>
    </div>
  </div>
</section>

</div>
