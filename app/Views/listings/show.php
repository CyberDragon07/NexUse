<?php
/**
 * NexUse — one listing in full.
 *
 * MVC layer: View. Member 1 · Read (detail).
 *
 * @var array<string, mixed>              $listing
 * @var list<array<string, mixed>>        $images
 * @var array{average: float|null, count: int} $ownerRating
 * @var bool                              $isOwner
 * @var array<string, mixed>|null         $existingRequest
 * @var list<array<string, mixed>>        $otherListings, $relatedListings
 * @var array<string, mixed>|null         $calendar      Rentals and loans only
 * @var array<string, string>             $requestErrors From a rejected request form
 */

use App\Core\View;

$type      = (string) $listing['listing_type'];
$ownerId   = (int) $listing['user_id'];
$id        = (int) $listing['listing_id'];
$condition = (string) $listing['item_condition'];
?>

<nav class="breadcrumb">
  <a href="<?= url('/browse') ?>">Browse</a> ›
  <a href="<?= url('/browse?type=' . e($type)) ?>"><?= e(listing_type_label($type)) ?></a> ›
  <span><?= e(excerpt((string) $listing['title'], 40)) ?></span>
</nav>

<?php if ((int) $listing['is_hidden'] === 1): ?>
  <div class="alert alert-warning">
    <span>
      <strong>🔒 This listing is hidden.</strong>
      It does not appear in Browse, search or the home page, and nobody can request it.
      Only you<?= $isOwner ? '' : ' and the listing owner' ?> can see this page.
    </span>
    <?php if ($isOwner): ?>
      <form method="post" action="<?= url('/listings/' . (int) $listing['listing_id'] . '/visibility') ?>"
            class="inline-form">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-sm">Show it again</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php $moderation = (string) ($listing['moderation_status'] ?? 'clear'); ?>
<?php if (in_array($moderation, ['held', 'rejected'], true)): ?>
  <div class="alert alert-warning">
    <span>
      <?php if ($moderation === 'held'): ?>
        <strong>Waiting for review.</strong> Something in this listing matched NexUse's list of
        items that are not normally allowed, so it is not in Browse yet. An administrator will
        approve or reject it.
      <?php else: ?>
        <strong>Rejected by an administrator.</strong> This listing is not shown to other members.
      <?php endif; ?>
      <?php if (!empty($listing['moderation_note'])): ?>
        <br><span class="small"><?= e((string) $listing['moderation_note']) ?></span>
      <?php endif; ?>
    </span>
    <?php if ($isOwner): ?>
      <a class="btn btn-sm" href="<?= url('/listings/' . $id . '/edit') ?>">Edit listing</a>
    <?php endif; ?>
  </div>
<?php elseif ($moderation === 'flagged' && is_admin()): ?>
  <div class="alert alert-info">
    <span><strong>Flagged for a look.</strong> <?= e((string) ($listing['moderation_note'] ?? '')) ?></span>
    <a class="btn btn-sm" href="<?= url('/admin/moderation') ?>">Review queue</a>
  </div>
<?php endif; ?>

<div class="listing-detail">

  <div>
    <div class="gallery-main">
      <?php if (!empty($images)): ?>
        <img id="gallery-main-image" src="<?= url((string) $images[0]['image_path']) ?>"
             alt="<?= e($listing['title']) ?>">
      <?php else: ?>
        <span aria-hidden="true"
              style="display:flex;align-items:center;justify-content:center;height:100%;font-size:52px;color:var(--faint);">📦</span>
      <?php endif; ?>
    </div>

    <?php if (count($images) > 1): ?>
      <div class="gallery-thumbs">
        <?php foreach ($images as $i => $image): ?>
          <button type="button" class="<?= $i === 0 ? 'active' : '' ?>"
                  data-gallery-thumb="<?= url((string) $image['image_path']) ?>"
                  aria-label="View image <?= $i + 1 ?>">
            <img src="<?= url((string) $image['image_path']) ?>" alt="">
          </button>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($calendar !== null): ?>
      <?php /* The availability calendar. Drawn by app.js from the data below;
               without JavaScript the plain list underneath says the same. */ ?>
      <div class="card mt-3" id="availability">
        <h3>Availability</h3>
        <div class="calendar" data-calendar></div>
        <script type="application/json" data-calendar-data><?= json_encode($calendar, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
        <div class="cal-legend small">
          <span><i class="cal-key cal-free"></i> Available</span>
          <span><i class="cal-key cal-booked"></i> Booked</span>
          <span><i class="cal-key cal-off"></i> Not offered</span>
          <span><i class="cal-key cal-pick"></i> Your dates</span>
        </div>
        <noscript>
          <p class="small mb-1"><strong>Offered:</strong>
            <?= empty($calendar['periods']) ? 'any date' : e(implode(', ', array_map(
                static fn (array $p): string => short_date((string) $p['start']) . ' – ' . short_date((string) $p['end']),
                $calendar['periods']
            ))) ?></p>
          <p class="small mb-0"><strong>Booked:</strong>
            <?= empty($calendar['booked']) ? 'nothing yet' : e(implode(', ', array_map(
                static fn (array $b): string => short_date((string) $b['start']) . ' – ' . short_date((string) $b['end']),
                $calendar['booked']
            ))) ?></p>
        </noscript>
      </div>
    <?php endif; ?>

    <?php /* The condition report: the same five facts on every listing, in the
             same order, so two items can be compared without reading two essays. */ ?>
    <div class="card mt-3 condition-report">
      <h3>Condition report</h3>

      <div class="condition-grade condition-grade-<?= e($condition) ?>">
        <strong><?= e(condition_label($condition)) ?></strong>
        <span><?= e(condition_meaning($condition)) ?></span>
      </div>

      <dl class="condition-facts">
        <div><dt>Age</dt><dd><?= e(item_age_label($listing['item_age'] ?? null)) ?></dd></div>
        <div><dt>Usage</dt><dd><?= e(usage_label($listing['usage_level'] ?? null)) ?></dd></div>
        <div>
          <dt>Warranty</dt>
          <dd><?= !empty($listing['warranty_info']) ? e((string) $listing['warranty_info']) : 'None stated' ?></dd>
        </div>
        <div>
          <dt>Proof of purchase</dt>
          <dd>
            <?php if (!empty($listing['proof_path'])): ?>
              <span class="proof-badge">✓ Provided</span>
              <?php if ($isOwner || is_admin()): ?>
                <a class="small" href="<?= url((string) $listing['proof_path']) ?>" target="_blank" rel="noopener">view</a>
                <span class="small muted">(only you<?= $isOwner ? '' : ', the owner,' ?> and admins see this)</span>
              <?php endif; ?>
            <?php else: ?>
              Not provided
            <?php endif; ?>
          </dd>
        </div>
      </dl>

      <div class="condition-defects">
        <h4>Existing defects</h4>
        <?php if (!empty($listing['defects'])): ?>
          <p><?= e((string) $listing['defects']) ?></p>
        <?php else: ?>
          <p class="muted">Not stated. This listing was posted before NexUse asked for defects. Ask the owner before you commit.</p>
        <?php endif; ?>
      </div>
    </div>

    <div class="card mt-3">
      <h3>Description</h3>
      <p style="white-space:pre-line;color:var(--ink-2);"><?= e($listing['description']) ?></p>
    </div>
  </div>

  <div>
    <div class="card">
      <div class="flex flex-wrap mb-1">
        <span class="badge badge-<?= e($type) ?>"><?= e(listing_type_label($type)) ?></span>
        <span class="badge badge-<?= e($listing['status']) ?>"><?= e(ucfirst((string) $listing['status'])) ?></span>
      </div>

      <h1 style="font-size:23px;"><?= e($listing['title']) ?></h1>

      <?php
        /* Several of one item: how many are left, and how many of those are
           already promised to accepted requests. */
        $stock    = (int) ($listing['quantity'] ?? 1);
        $multi    = has_quantity($type) && $stock > 1;
        $freeNow  = has_quantity($type) ? \App\Models\Listing::unitsFree($listing) : 1;
      ?>

      <div class="mb-2">
        <?php if ($type === 'sell'): ?>
          <span class="listing-price" style="font-size:26px;"><?= e(money($listing['price'])) ?><?php if ($multi): ?><span class="per"> each</span><?php endif; ?></span>
          <?php /* A buyer's first question about a second-hand sale is always
                   "new or used?" — so it sits next to the price, not buried in
                   the spec list below. */ ?>
          <span class="condition-flag condition-<?= $condition === 'new' ? 'new' : 'used' ?> flag-inline">
            <?= e(condition_flag($condition)) ?>
          </span>
        <?php elseif ($type === 'rent'): ?>
          <span class="listing-price" style="font-size:26px;"><?= e(money($listing['price'])) ?><span class="per"> per day</span></span>
        <?php else: ?>
          <span class="listing-price free" style="font-size:26px;">Free</span>
        <?php endif; ?>
      </div>

      <ul class="spec-list mb-2">
        <li>
          <span class="k">Condition</span>
          <span class="v">
            <?= e(condition_label($condition)) ?>
            <?php if ($condition !== 'new'): ?><span class="muted">(used)</span><?php endif; ?>
          </span>
        </li>
        <?php if (has_quantity($type) && ($stock > 1 || $freeNow < $stock)): ?>
          <li>
            <span class="k">Quantity</span>
            <span class="v">
              <?= $freeNow ?> available
              <?php if ($stock - $freeNow > 0): ?>
                <span class="muted">(<?= $stock - $freeNow ?> promised to accepted requests)</span>
              <?php endif; ?>
            </span>
          </li>
        <?php endif; ?>
        <li><span class="k">Category</span><span class="v"><?= e($listing['category_name'] ?? 'Uncategorised') ?></span></li>
        <li><span class="k">Location</span><span class="v"><?= location_or_prompt($listing['location'] ?? null, '—') ?></span></li>
        <li><span class="k">Listed</span><span class="v"><?= e(time_ago((string) $listing['created_at'])) ?></span></li>
      </ul>

      <?php if ($isOwner): ?>
        <div class="alert alert-info mb-2"><span>This is your listing.</span></div>
        <a class="btn btn-secondary btn-block" href="<?= url('/listings/' . $id . '/edit') ?>">Edit listing</a>
        <form method="post" action="<?= url('/listings/' . $id . '/visibility') ?>" class="mt-1">
          <?= csrf_field() ?>
          <button type="submit" class="btn btn-ghost btn-block">
            <?= (int) $listing['is_hidden'] === 1 ? 'Show in Browse again' : '🔒 Hide from Browse' ?>
          </button>
        </form>
        <a class="btn btn-ghost btn-block mt-1" href="<?= url('/requests/received') ?>">View requests received</a>

      <?php elseif ($listing['status'] !== 'available'): ?>
        <div class="alert alert-warning mb-0">
          <span><?= $listing['status'] === 'completed'
              ? 'This item is no longer available — it has gone to another member.'
              : ($multi ? 'Every one of these is currently promised to someone. Check back later, or browse similar items.'
                        : 'This item is currently reserved. Check back later, or browse similar items.') ?></span>
        </div>

      <?php elseif ($existingRequest !== null): ?>
        <div class="alert alert-success mb-2">
          <span>You already have a <strong><?= e($existingRequest['status']) ?></strong> request on this item.</span>
        </div>
        <a class="btn btn-secondary btn-block"
           href="<?= url('/requests/' . (int) $existingRequest['request_id']) ?>">View my request</a>

      <?php elseif (!is_logged_in()): ?>
        <a class="btn btn-block btn-lg" href="<?= url('/login') ?>">Sign in to request this</a>
        <p class="small muted center mt-1 mb-0">
          <a href="<?= url('/register') ?>">Create an account</a> — it takes a minute.
        </p>

      <?php else: ?>
        <?php /* One click makes the request: no second page. The owner is
                 notified straight away, and decides — nothing is accepted
                 automatically. */ ?>
        <form method="post" action="<?= url('/requests/send/' . $id) ?>" id="request" class="request-inline"
              <?= $calendar !== null ? 'data-request-dates data-check-url="' . e(url('/listings/' . $id . '/availability')) . '"' : '' ?>>
          <?= csrf_field() ?>
          <input type="hidden" name="origin" value="listing">

          <?php if (!empty($requestErrors)): ?>
            <div class="alert alert-error"><span><?= e(implode(' ', $requestErrors)) ?></span></div>
          <?php endif; ?>

          <?php if ($calendar !== null): ?>
            <div class="form-row">
              <div class="form-group">
                <label for="start_date">From</label>
                <input type="date" id="start_date" name="start_date" min="<?= date('Y-m-d') ?>"
                       value="<?= e(old('start_date')) ?>" required data-cal-start>
              </div>
              <div class="form-group">
                <label for="return_date">Return on</label>
                <input type="date" id="return_date" name="return_date" min="<?= date('Y-m-d') ?>"
                       value="<?= e(old('return_date')) ?>" required data-cal-end>
              </div>
            </div>
            <p class="small cal-result" data-cal-result aria-live="polite">
              Pick dates here or on the calendar to check they are free.
            </p>
            <?php if ($type === 'rent'): ?>
              <?php View::partial('partials.rent_total', ['rate' => $listing['price']]); ?>
            <?php endif; ?>
          <?php endif; ?>

          <?php if (has_quantity($type)): ?>
            <?php View::partial('partials.quantity_field', [
                'free'  => $freeNow,
                'price' => $type === 'sell' ? $listing['price'] : 0,
                'error' => null,   /* already in the alert above */
            ]); ?>
          <?php endif; ?>

          <details class="mb-1" <?= old('message') !== '' ? 'open' : '' ?>>
            <summary class="small">Add a message <span class="muted">(optional)</span></summary>
            <textarea name="message" maxlength="1000" style="min-height:70px;"
                      placeholder="Introduce yourself and say when you could collect it."><?= e(old('message')) ?></textarea>
          </details>

          <button type="submit" class="btn btn-block btn-lg" data-request-submit>
            <?= match ($type) {
                'sell'  => 'Request to buy',
                'rent'  => 'Request to rent',
                'share' => 'Ask to borrow',
                default => 'Request this donation',
            } ?>
          </button>
          <p class="small muted center mt-1 mb-0">
            The owner is notified at once and accepts or declines — nothing is automatic.
          </p>
        </form>
      <?php endif; ?>

      <?php /* Chat is open to any signed-in member who does not own the item,
               whatever the listing status — questions are useful before and after. */ ?>
      <?php if (is_logged_in() && !$isOwner): ?>
        <a class="btn btn-secondary btn-block mt-1" href="<?= url('/messages/start/' . $id) ?>">
          💬 Message the <?= e(match ($type) {
              'rent', 'share' => 'lender',
              'donate'        => 'donor',
              default         => 'seller',
          }) ?>
        </a>
      <?php endif; ?>
    </div>

    <div class="card mt-2">
      <h3 style="font-size:14px;color:var(--muted);text-transform:uppercase;letter-spacing:.06em;">Listed by</h3>

      <div class="flex mb-1">
        <?= avatar(['name' => $listing['owner_name'], 'avatar_path' => $listing['owner_avatar'] ?? null]) ?>
        <div>
          <?php /* The owner's profile page is members-only, so a guest is offered
                   the sign-in route rather than a link that would bounce them. */ ?>
          <?php if (is_logged_in()): ?>
            <a href="<?= url('/users/' . $ownerId) ?>" style="font-weight:600;"><?= e($listing['owner_name']) ?></a>
          <?php else: ?>
            <span style="font-weight:600;"><?= e($listing['owner_name']) ?></span>
          <?php endif; ?>
          <div class="small muted"><?= location_or_prompt($listing['owner_city'] ?? null) ?></div>
          <?php if (!empty($listing['owner_verified_at'])): ?>
            <span class="verified-badge" title="This member confirmed their email address">✓ Email verified</span>
          <?php else: ?>
            <span class="small muted">Email not verified</span>
          <?php endif; ?>
        </div>
      </div>

      <?php if (!is_logged_in()): ?>
        <p class="small muted mt-1 mb-0">
          <a href="<?= url('/login') ?>">Sign in</a> to see this member's full profile,
          their other items and where they are based.
        </p>
      <?php endif; ?>

      <div class="rating-line">
        <?php if ($ownerRating['average'] !== null): ?>
          <span class="rating-stars"><?= e(stars($ownerRating['average'])) ?></span>
          <span><?= e((string) $ownerRating['average']) ?> from <?= (int) $ownerRating['count'] ?> review<?= $ownerRating['count'] === 1 ? '' : 's' ?></span>
        <?php else: ?>
          <span class="muted small">No reviews yet</span>
        <?php endif; ?>
      </div>

      <?php if (is_logged_in() && !$isOwner): ?>
        <div class="mt-2">
          <a class="small muted" href="<?= url('/complaints/report?user=' . $ownerId . '&listing=' . $id) ?>">
            Report this listing or user
          </a>
        </div>
      <?php endif; ?>
    </div>
  </div>

</div>

<?php if (!empty($relatedListings)): ?>
  <section class="section mt-3">
    <div class="section-head">
      <div>
        <h2>Related items</h2>
        <p class="muted small mb-0">
          Similar category, exchange type or location — from across NexUse.
        </p>
      </div>
      <a href="<?= url('/browse?category=' . (int) ($listing['category_id'] ?? 0)) ?>">
        More like this →
      </a>
    </div>
    <div class="listing-grid">
      <?php foreach ($relatedListings as $item): ?>
        <?php View::partial('partials.listing_card', ['item' => $item]); ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if (!empty($otherListings)): ?>
  <section class="section mt-3">
    <div class="section-head">
      <h2>More from <?= e(explode(' ', (string) $listing['owner_name'])[0]) ?></h2>
      <?php /* Their profile is members-only, so a guest is not offered a link
               that would only bounce them to the sign-in page. */ ?>
      <?php if (is_logged_in()): ?>
        <a href="<?= url('/users/' . $ownerId) ?>">View profile →</a>
      <?php else: ?>
        <a href="<?= url('/login') ?>">Sign in to view profile →</a>
      <?php endif; ?>
    </div>
    <div class="listing-grid">
      <?php foreach ($otherListings as $item): ?>
        <?php View::partial('partials.listing_card', ['item' => $item]); ?>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
