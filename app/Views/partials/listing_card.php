<?php
/**
 * NexUse — one listing card.
 *
 * MVC layer: View partial. Shared by home, browse, profile and my-listings so a
 * listing looks identical everywhere it appears.
 *
 * Browse can also lay these out as rows rather than a grid (app.css §26); the
 * markup is the same either way, so the choice stays a matter of styling.
 *
 * @var array<string, mixed> $item
 */

use App\Models\ListingImage;

$cardImage = ListingImage::primaryPath((int) $item['listing_id']);
$cardType  = (string) $item['listing_type'];
$cardCond  = (string) ($item['item_condition'] ?? '');
$cardUrl   = url('/listings/' . (int) $item['listing_id']);

/* Reserved items stay in Browse — somebody may still want to queue behind the
   accepted request — but saying so saves a click. */
$isReserved = (string) ($item['status'] ?? '') === 'reserved';
?>
<article class="listing-card<?= $isReserved ? ' is-reserved' : '' ?>">

  <div class="listing-thumb">
    <a href="<?= $cardUrl ?>">
      <?php if ($cardImage !== null): ?>
        <img src="<?= url($cardImage) ?>" alt="<?= e($item['title']) ?>" loading="lazy">
      <?php else: ?>
        <span class="placeholder" aria-hidden="true">📦</span>
      <?php endif; ?>
    </a>
    <span class="badge badge-<?= e($cardType) ?> type-badge"><?= e(listing_type_label($cardType)) ?></span>

    <?php /* New or used, stated on the thumbnail for sale items — a buyer should
             not have to open the listing to find out what they are paying for. */ ?>
    <?php if ($cardCond !== '' && shows_condition_flag($cardType)): ?>
      <span class="condition-flag condition-<?= e(condition_flag($cardCond) === 'New' ? 'new' : 'used') ?>"
            title="<?= e(condition_label($cardCond)) ?>">
        <?= e(condition_flag($cardCond)) ?>
      </span>
    <?php endif; ?>

    <?php if ($isReserved): ?>
      <span class="reserved-flag">Reserved</span>
    <?php endif; ?>
  </div>

  <div class="listing-body">
    <?php if (!empty($item['category_name']) || !empty($item['created_at'])): ?>
      <p class="listing-kicker">
        <?php if (!empty($item['category_name'])): ?>
          <span class="kicker-cat"><?= e($item['category_name']) ?></span>
        <?php endif; ?>
        <?php if (!empty($item['created_at'])): ?>
          <span class="kicker-age"><?= e(time_ago((string) $item['created_at'])) ?></span>
        <?php endif; ?>
      </p>
    <?php endif; ?>

    <h3>
      <a href="<?= $cardUrl ?>"><?= e($item['title']) ?></a>
    </h3>

    <p class="desc"><?= e(excerpt((string) $item['description'], 76)) ?></p>

    <?php /* The condition summary, on every card, so condition is compared
             before anything is clicked. */ ?>
    <?php if ($cardCond !== ''): ?>
      <p class="listing-condition" title="<?= e(condition_meaning($cardCond)) ?>">
        <span class="cond-dot cond-<?= e($cardCond) ?>" aria-hidden="true"></span>
        <?= e(condition_summary($item)) ?>
      </p>
    <?php endif; ?>

    <div class="listing-meta">
      <?php if ($cardType === 'sell'): ?>
        <span class="listing-price"><?= e(money($item['price'])) ?><?php if ((int) ($item['quantity'] ?? 1) > 1): ?><span class="per"> each</span><?php endif; ?></span>
      <?php elseif ($cardType === 'rent'): ?>
        <span class="listing-price"><?= e(money($item['price'])) ?><span class="per"> / day</span></span>
      <?php else: ?>
        <span class="listing-price free">Free</span>
      <?php endif; ?>

      <span><?= location_or_prompt($item['location'] ?? null) ?></span>
    </div>
    <?php if (has_quantity($cardType) && (int) ($item['quantity'] ?? 1) > 1): ?>
      <p class="listing-stock"><?= (int) $item['quantity'] ?> in stock</p>
    <?php endif; ?>

    <?php if (!empty($item['owner_name'])): ?>
      <p class="listing-owner">
        <span class="sr-only">Listed by </span><?= e($item['owner_name']) ?>
      </p>
    <?php endif; ?>
  </div>

</article>
