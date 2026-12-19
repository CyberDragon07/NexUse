<?php
/**
 * NexUse — home page.
 *
 * MVC layer: View.
 *
 * @var array<string, int>                        $stats
 * @var array<string, list<array<string, mixed>>> $sections
 * @var list<array<string, mixed>>                $categories  Non-empty, busiest first
 * @var list<array<string, mixed>>                $cities      Where the members are
 * @var array{average: float|null, count: int}    $rating      Across the platform
 */

use App\Core\View;

$sectionMeta = [
    'sell'   => ['For sale',  'Second-hand items looking for a new owner.'],
    'rent'   => ['For rent',  'Borrow it for a few days instead of buying it.'],
    'share'  => ['To borrow', 'Free to borrow, returned when you are done.'],
    'donate' => ['Donations', 'Given away free to whoever needs them.'],
];

/* The four steps of an exchange, drawn as a strip under the hero. */
$steps = [
    ['Post what you have',   'A photo, a few words, and whether it is for sale, for rent, to borrow or a gift.'],
    ['Someone asks for it',  'They send a request with a message, and the dates if they are borrowing it.'],
    ['You agree and hand over', 'You accept or decline. Nothing is automatic, and you arrange the handover yourselves.'],
    ['You rate each other',  'Once it is done, both sides leave a review, which is what the next person relies on.'],
];
?>

<div class="hero">
 <div class="hero-copy">
  <h1>The things you stopped using are exactly what someone else needs.</h1>
  <p>
    NexUse is one place to sell, rent, lend or donate what is sitting idle in your home —
    instead of four different apps, or a cupboard nobody opens.
  </p>
  <?php /* The main way in: search across every exchange type from the front page. */ ?>
  <form class="hero-search" method="get" action="<?= url('/browse') ?>" role="search">
    <label class="sr-only" for="hero-q">What are you looking for?</label>
    <input type="search" id="hero-q" name="q" placeholder="What are you looking for? Laptop, drill, textbooks…"
           autocomplete="off" data-suggest>

    <label class="sr-only" for="hero-type">Exchange type</label>
    <select id="hero-type" name="type">
      <option value="">All types</option>
      <?php foreach (['sell', 'rent', 'share', 'donate'] as $t): ?>
        <option value="<?= e($t) ?>"><?= e(listing_type_label($t)) ?></option>
      <?php endforeach; ?>
    </select>

    <button type="submit" class="btn">Search</button>
  </form>

  <div class="hero-suggest">
    <span class="chips-label">Popular searches</span>
    <a class="chip" href="<?= url('/browse?q=laptop') ?>">laptop</a>
    <a class="chip" href="<?= url('/browse?q=bicycle') ?>">bicycle</a>
    <a class="chip" href="<?= url('/browse?q=textbooks') ?>">textbooks</a>
    <a class="chip" href="<?= url('/browse?type=donate') ?>">free donations</a>
  </div>

  <div class="btn-row">
    <a class="btn btn-lg" href="<?= url('/browse') ?>">Browse items</a>
    <?php if (is_logged_in()): ?>
      <a class="btn btn-lg btn-secondary" href="<?= url('/listings/create') ?>">Post an item</a>
    <?php else: ?>
      <a class="btn btn-lg btn-secondary" href="<?= url('/register') ?>">Create an account</a>
    <?php endif; ?>
  </div>
 </div>

  <?php /* The photo: two people opening something they found here. It fills the
           right half and fades into the banner behind the text (app.css §36);
           on a phone it sits across the top. Decorative, so screen readers
           skip it. */ ?>
  <div class="hero-photo" aria-hidden="true"></div>
</div>

<div class="stat-grid">
  <div class="stat accent-blue">
    <div class="label">Items on NexUse</div>
    <div class="value"><?= number_format($stats['listings']) ?></div>
    <div class="foot">to sell, rent, borrow or receive</div>
  </div>
  <div class="stat accent-green">
    <div class="label">Exchanges completed</div>
    <div class="value"><?= number_format($stats['exchanges']) ?></div>
    <div class="foot">items that found a second use</div>
  </div>
  <div class="stat accent-violet">
    <div class="label">Members</div>
    <div class="value"><?= number_format($stats['members']) ?></div>
    <div class="foot">across Sri Lanka</div>
  </div>
  <div class="stat accent-amber">
    <div class="label">Listed as donations</div>
    <div class="value"><?= number_format($stats['donations']) ?></div>
    <div class="foot">given away at no cost</div>
  </div>
</div>

<?php /* How an exchange runs, in four steps. The numbers are drawn by CSS, so
         the markup stays an ordered list and reads correctly without styles. */ ?>
<section class="section">
  <div class="section-head">
    <div>
      <h2>How it works</h2>
      <p class="muted small mb-0">Four steps, from a cupboard nobody opens to someone who needs it.</p>
    </div>
    <a href="<?= url('/about') ?>">The full process &rarr;</a>
  </div>

  <ol class="steps">
    <?php foreach ($steps as $i => [$title, $text]): ?>
      <li class="step">
        <span class="step-number"><?= $i + 1 ?></span>
        <h3><?= e($title) ?></h3>
        <p><?= e($text) ?></p>
      </li>
    <?php endforeach; ?>
  </ol>
</section>

<?php /* Picked from what this member searched for before. */ ?>
<?php if (!empty($forYou['listings'])): ?>
  <section class="section">
    <div class="section-head">
      <div>
        <h2>Picked for you</h2>
        <p class="muted small mb-0">
          Because you searched for
          <?= e(implode(', ', array_map(static fn (string $q): string => '“' . $q . '”', array_slice($forYou['queries'], 0, 3)))) ?>.
        </p>
      </div>
      <form method="post" action="<?= url('/search/history/clear') ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-ghost btn-sm">Clear my search history</button>
      </form>
    </div>
    <div class="listing-grid">
      <?php foreach ($forYou['listings'] as $item): ?>
        <?php App\Core\View::partial('partials.listing_card', ['item' => $item]); ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php foreach ($sections as $type => $items): ?>
  <?php [$heading, $blurb] = $sectionMeta[$type]; ?>

  <?php if ($type === 'donate'): ?>
    <?php /* Before the donations: a band asking for more of them. */ ?>
    <section class="photo-band photo-band-donate">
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
  <section class="section">
    <div class="section-head">
      <div>
        <h2><?= e($heading) ?></h2>
        <p class="muted small mb-0"><?= e($blurb) ?></p>
      </div>
      <a href="<?= url('/browse?type=' . $type) ?>">See all <?= e(strtolower($heading)) ?> →</a>
    </div>

    <div class="listing-grid">
      <?php foreach ($items as $item): ?>
        <?php View::partial('partials.listing_card', ['item' => $item]); ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endforeach; ?>

<?php if (empty($sections)): ?>
  <div class="empty">
    <div class="icon">📦</div>
    <h3>Nothing listed yet</h3>
    <p>Be the first to post something you no longer use.</p>
    <a class="btn" href="<?= is_logged_in() ? url('/listings/create') : url('/register') ?>">Post an item</a>
  </div>
<?php endif; ?>

<?php if (!empty($categories)): ?>
  <?php /* Categories that have something in them — an empty one would send
           someone to a page with nothing on it. */ ?>
  <section class="section">
    <div class="section-head">
      <div>
        <h2>Browse by category</h2>
        <p class="muted small mb-0">The busiest first. The number beside each one is what Browse will show you.</p>
      </div>
      <a href="<?= url('/browse') ?>">Browse everything &rarr;</a>
    </div>

    <div class="cat-grid">
      <?php foreach ($categories as $category): ?>
        <a class="cat-tile" href="<?= url('/browse?category=' . (int) $category['category_id']) ?>">
          <span class="cat-name"><?= e($category['name']) ?></span>
          <span class="cat-count"><?= number_format((int) $category['listing_count']) ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php /* Three things people ask before they sign up, answered with the
         platform's own figures where there are any. */ ?>
<section class="section">
  <div class="why-grid">

    <div class="why">
      <span class="why-icon why-blue" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
             stroke-linecap="round" stroke-linejoin="round">
          <circle cx="12" cy="12" r="9"/><path d="M15 9.5C14.2 8.6 13.2 8.2 12 8.2c-2 0-3 1-3 2.1 0 2.8 6 1.4 6 4.2 0 1.2-1.1 2.3-3 2.3-1.3 0-2.4-.5-3.1-1.4"/><path d="M12 6.6v1.6M12 15.8v1.6"/>
        </svg>
      </span>
      <h3>No fees, no commission</h3>
      <p>
        NexUse takes nothing from what you sell, rent or give away. It is paid for by
        donations, and there are no adverts anywhere on it.
      </p>
    </div>

    <div class="why">
      <span class="why-icon why-amber" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="m12 4 2.4 4.9 5.4.8-3.9 3.8.9 5.4-4.8-2.5-4.8 2.5.9-5.4-3.9-3.8 5.4-.8z"/>
        </svg>
      </span>
      <h3>A reputation you can check</h3>
      <p>
        <?php if ($rating['average'] !== null && $rating['count'] > 0): ?>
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

    <div class="why">
      <span class="why-icon why-green" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 3.5 19 6v5.6c0 4-2.9 7.3-7 8.9-4.1-1.6-7-4.9-7-8.9V6z"/><path d="m9.2 12.2 2 2 3.6-3.9"/>
        </svg>
      </span>
      <h3>You stay in control</h3>
      <p>
        Nothing is automatic. You accept or decline every request, you arrange the handover
        yourselves, and anything that goes wrong can be reported to an administrator.
      </p>
    </div>

  </div>

  <?php if (!empty($cities)): ?>
    <p class="cities">
      <span class="chips-label">Members are posting from</span>
      <?php foreach ($cities as $city): ?>
        <?php /* The count only earns its place once a town has more than one. */ ?>
        <span class="chip">
          <?= e($city['city']) ?>
          <?php if ((int) $city['members'] > 1): ?>
            <span class="cat-count"><?= (int) $city['members'] ?></span>
          <?php endif; ?>
        </span>
      <?php endforeach; ?>
    </p>
  <?php endif; ?>
</section>
