<?php
/**
 * NexUse — one request in full.
 *
 * MVC layer: View. Member 2 · Read (detail) and the entry point for Update/Delete.
 *
 * @var array<string, mixed>      $request
 * @var bool                      $isOwner
 * @var bool                      $returnable
 * @var list<array<string, mixed>>  $photos
 * @var array<string, mixed>|null $myReview
 * @var array<string, string>     $errors
 * @var array<string, mixed>|null $dateCheck Would accepting clash? (owner, pending rental)
 * @var list<array<string, mixed>> $bookings  Other accepted bookings on this item
 */

$id     = (int) $request['request_id'];
$status = (string) $request['status'];

$otherName  = $isOwner ? $request['requester_name'] : $request['owner_name'];
$otherId    = (int) ($isOwner ? $request['requester_id'] : $request['owner_id']);
$otherEmail = $isOwner ? $request['requester_email'] : $request['owner_email'];
$otherPhone = $isOwner ? $request['requester_phone'] : $request['owner_phone'];

// Contact details are only exchanged once the owner has accepted.
$sharedContact = in_array($status, ['accepted', 'completed'], true);
?>

<nav class="breadcrumb">
  <a href="<?= url($isOwner ? '/requests/received' : '/requests/sent') ?>">
    <?= $isOwner ? 'Requests received' : 'Requests I sent' ?>
  </a> ›
  <span>#<?= $id ?></span>
</nav>

<div class="page-head">
  <div>
    <h1><?= e($request['listing_title']) ?></h1>
    <p class="subtitle">
      <?= e(request_type_label((string) $request['request_type'])) ?> request ·
      sent <?= e(time_ago((string) $request['created_at'])) ?>
    </p>
  </div>
  <?php [$statusLabel, $statusClass] = request_status($request); ?>
  <span class="badge badge-<?= e($statusClass) ?>" style="font-size:13px;padding:5px 12px;">
    <?= e($statusLabel) ?>
  </span>
</div>

<div class="card mb-2">
  <div class="card-head"><h2>Details</h2></div>

  <ul class="spec-list">
    <li>
      <span class="k">Item</span>
      <span class="v"><a href="<?= url('/listings/' . (int) $request['listing_id']) ?>"><?= e($request['listing_title']) ?></a></span>
    </li>
    <li>
      <span class="k"><?= $isOwner ? 'Requested by' : 'Owner' ?></span>
      <span class="v"><a href="<?= url('/users/' . $otherId) ?>"><?= e($otherName) ?></a></span>
    </li>
    <li>
      <span class="k">Type</span>
      <span class="v"><?= e(request_type_label((string) $request['request_type'])) ?></span>
    </li>
    <?php $qty = (int) ($request['quantity'] ?? 1); ?>
    <?php if (has_quantity((string) $request['listing_type']) && ($qty > 1 || (int) ($request['listing_quantity'] ?? 1) > 1)): ?>
      <li>
        <span class="k">Quantity</span>
        <span class="v"><?= $qty ?></span>
      </li>
    <?php endif; ?>
    <?php if (in_array($request['listing_type'], ['sell', 'rent'], true)): ?>
      <li>
        <span class="k"><?= $request['listing_type'] === 'rent' ? 'Rate' : ($qty > 1 ? 'Price each' : 'Asking price') ?></span>
        <span class="v">
          <?= e(money($request['listing_price'])) ?><?= $request['listing_type'] === 'rent' ? ' per day' : '' ?>
        </span>
      </li>
    <?php endif; ?>
    <?php if ($request['listing_type'] === 'sell' && $qty > 1): ?>
      <li class="rent-total-row">
        <span class="k">Total</span>
        <span class="v">
          <strong><?= e(money((float) $request['listing_price'] * $qty)) ?></strong>
          <span class="small muted">(<?= e(money($request['listing_price'])) ?> × <?= $qty ?>)</span>
        </span>
      </li>
    <?php endif; ?>
    <?php if ($returnable && !empty($request['start_date'])): ?>
      <li>
        <span class="k">Period</span>
        <span class="v">
          <?= e(short_date((string) $request['start_date'])) ?>
          → <?= e(short_date((string) $request['return_date'])) ?>
          <?php $days = rental_days((string) $request['start_date'], (string) $request['return_date']); ?>
          (<?= $days ?> <?= $days === 1 ? 'day' : 'days' ?>)
        </span>
      </li>
      <?php if ($request['listing_type'] === 'rent'): ?>
        <li class="rent-total-row">
          <span class="k">Total</span>
          <span class="v">
            <strong><?= e(money(rental_total($request['listing_price'], (string) $request['start_date'], (string) $request['return_date']))) ?></strong>
            <span class="small muted">(<?= e(money($request['listing_price'])) ?> × <?= $days ?> <?= $days === 1 ? 'day' : 'days' ?>)</span>
          </span>
        </li>
      <?php endif; ?>
    <?php endif; ?>
    <?php if (!empty($request['actual_return_date'])): ?>
      <li>
        <span class="k">Returned on</span>
        <span class="v"><?= e(short_date((string) $request['actual_return_date'])) ?></span>
      </li>
      <li>
        <span class="k">Condition on return</span>
        <span class="v"><?= e(return_condition_label((string) $request['return_condition'])) ?></span>
      </li>
    <?php endif; ?>
  </ul>

  <?php if (!empty($request['message'])): ?>
    <h3 class="mt-3" style="font-size:14px;">Message from <?= e(explode(' ', (string) $request['requester_name'])[0]) ?></h3>
    <p style="white-space:pre-line;color:var(--ink-2);"><?= e($request['message']) ?></p>
  <?php endif; ?>

  <?php if (!empty($request['owner_note'])): ?>
    <h3 class="mt-3" style="font-size:14px;">Note from <?= e(explode(' ', (string) $request['owner_name'])[0]) ?></h3>
    <p style="white-space:pre-line;color:var(--ink-2);"><?= e($request['owner_note']) ?></p>
  <?php endif; ?>
</div>

<?php if ($sharedContact): ?>
<?php if ($returnable && in_array($request['status'], ['accepted', 'completed'], true)): ?>
  <?php
    $handover = App\Models\RequestPhoto::atStage($photos, 'handover');
    $returned = App\Models\RequestPhoto::atStage($photos, 'return');
  ?>
  <div class="card mb-2" id="condition">
    <div class="card-head">
      <h2>Condition evidence</h2>
      <span class="small muted">What it looked like, both ways</span>
    </div>

    <p class="small muted">
      Photographs taken at handover and at return sit side by side here. If this ends in a
      complaint they go with it — which is what settles "it was already like that".
    </p>

    <div class="evidence">
      <?php foreach ([['handover', 'At handover', $handover], ['return', 'At return', $returned]] as [$stage, $heading, $set]): ?>
        <div class="evidence-side">
          <h3><?= e($heading) ?> <span class="muted"><?= count($set) ?>/<?= App\Models\RequestPhoto::MAX_PER_STAGE ?></span></h3>

          <?php if (empty($set)): ?>
            <p class="evidence-empty">Nothing recorded<?= $stage === 'return' ? ' yet' : '' ?>.</p>
          <?php else: ?>
            <div class="evidence-grid">
              <?php foreach ($set as $photo): ?>
                <figure>
                  <img src="<?= url($photo['image_path']) ?>" alt="<?= e($heading) ?>" loading="lazy">
                  <figcaption><?= e($photo['uploader_name']) ?> · <?= e(short_date((string) $photo['created_at'])) ?></figcaption>
                </figure>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if (count($set) < App\Models\RequestPhoto::MAX_PER_STAGE): ?>
            <form method="post" action="<?= url('/requests/' . (int) $request['request_id'] . '/photos') ?>"
                  enctype="multipart/form-data" class="evidence-add">
              <?= csrf_field() ?>
              <input type="hidden" name="stage" value="<?= e($stage) ?>">
              <label class="sr-only" for="photo-<?= e($stage) ?>">Add a photograph</label>
              <input type="file" id="photo-<?= e($stage) ?>" name="photo" accept="image/*" required>
              <button type="submit" class="btn btn-secondary btn-sm">Add</button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
<?php endif; ?>

  <div class="card mb-2">
    <div class="card-head"><h2>Arrange the handover</h2></div>
    <p class="small muted mb-2">
      NexUse does not handle payment or delivery. Contact each other directly to agree
      a time and place.
    </p>
    <ul class="spec-list">
      <li><span class="k">Name</span><span class="v"><?= e($otherName) ?></span></li>
      <li><span class="k">Email</span><span class="v"><a href="mailto:<?= e($otherEmail) ?>"><?= e($otherEmail) ?></a></span></li>
      <li><span class="k">Phone</span><span class="v"><?= $otherPhone ? e($otherPhone) : '—' ?></span></li>
    </ul>
  </div>
<?php endif; ?>

<?php /* ---- The owner answers a pending request ---- */ ?>
<?php if ($isOwner && $status === 'pending'): ?>
  <div class="card mb-2">
    <div class="card-head"><h2>Your decision</h2></div>

    <form method="post" action="<?= url('/requests/' . $id . '/respond') ?>">
      <?= csrf_field() ?>

      <?php if ($returnable): ?>
        <?php if ($dateCheck !== null && !$dateCheck['ok']): ?>
          <div class="alert alert-warning">
            <span><strong>These dates cannot be accepted as they are.</strong> <?= e($dateCheck['reason']) ?>
              Change the dates below (talk to <?= e(explode(' ', (string) $request['requester_name'])[0]) ?> first), or decline.</span>
          </div>
        <?php elseif ($dateCheck !== null): ?>
          <p class="small history-ok mb-1">✓ These dates are free — no other accepted booking overlaps them.</p>
        <?php endif; ?>

        <?php if (!empty($bookings)): ?>
          <p class="small muted mb-1">
            Already booked:
            <?= e(implode(', ', array_map(
                static fn (array $b): string => short_date((string) $b['start_date']) . ' – ' . short_date((string) $b['return_date']),
                $bookings
            ))) ?>
          </p>
        <?php endif; ?>
        <p class="small muted mb-2">You can adjust the dates before accepting. Accepting books only these dates.</p>
        <div class="form-row">
          <div class="form-group">
            <label for="start_date">From</label>
            <input type="date" id="start_date" name="start_date"
                   value="<?= e((string) $request['start_date']) ?>">
          </div>
          <div class="form-group">
            <label for="return_date">Returning on</label>
            <input type="date" id="return_date" name="return_date"
                   value="<?= e((string) $request['return_date']) ?>">
          </div>
        </div>
        <?php if ($request['listing_type'] === 'rent'): ?>
          <?php \App\Core\View::partial('partials.rent_total', ['rate' => $request['listing_price']]); ?>
        <?php endif; ?>
      <?php else: ?>
        <?php
          /* How many are still free once other accepted requests are counted. */
          $freeForThis = \App\Models\Listing::unitsFree(
              ['listing_id' => (int) $request['listing_id'], 'quantity' => (int) ($request['listing_quantity'] ?? 1)],
              $id
          );
        ?>
        <?php if ($qty > $freeForThis): ?>
          <div class="alert alert-warning">
            <span><strong>Not enough left to accept this.</strong>
              <?= $freeForThis === 0
                  ? 'Every one is already promised to another accepted request.'
                  : 'This asks for ' . $qty . ', but only ' . $freeForThis . ' ' . ($freeForThis === 1 ? 'is' : 'are') . ' not promised to someone else.' ?>
              Decline, or wait until another request is completed or cancelled.</span>
          </div>
        <?php elseif ((int) ($request['listing_quantity'] ?? 1) > 1): ?>
          <p class="small history-ok mb-2">✓ <?= $freeForThis ?> of <?= (int) $request['listing_quantity'] ?> are free.
            Accepting holds <?= $qty ?> for <?= e(explode(' ', (string) $request['requester_name'])[0]) ?><?= $freeForThis - $qty > 0 ? ', leaving ' . ($freeForThis - $qty) . ' for others' : '' ?>.</p>
        <?php endif; ?>
      <?php endif; ?>

      <div class="form-group">
        <label for="owner_note">Note back <span class="optional">(optional)</span></label>
        <textarea id="owner_note" name="owner_note" style="min-height:80px;"
                  placeholder="When and where they can collect it, or why you are declining."></textarea>
      </div>

      <div class="form-actions">
        <button type="submit" name="decision" value="accept" class="btn btn-success">Accept request</button>
        <button type="submit" name="decision" value="reject" class="btn btn-secondary"
                data-confirm="Decline this request?">Decline</button>
      </div>
    </form>
  </div>
<?php endif; ?>

<?php /* ---- The owner completes an accepted request ---- */ ?>
<?php if ($isOwner && $status === 'accepted'): ?>
  <div class="card mb-2">
    <div class="card-head"><h2><?= $returnable ? 'Has it come back?' : 'Is it handed over?' ?></h2></div>
    <p class="small muted mb-2">
      <?= $returnable
          ? 'Once the item is returned, record its condition to close the exchange.'
          : 'Once the item has changed hands, mark the exchange complete.' ?>
      Both of you can leave a review afterwards.
    </p>
    <a class="btn btn-success" href="<?= url('/requests/' . $id . '/return') ?>">
      <?= $returnable ? 'Confirm return' : 'Mark completed' ?>
    </a>

    <details class="mt-2">
      <summary class="small">Need to cancel instead?</summary>
      <form method="post" action="<?= url('/requests/' . $id . '/cancel') ?>" class="mt-1">
        <?= csrf_field() ?>
        <div class="form-group">
          <label for="cancel_note">Why are you cancelling?</label>
          <textarea id="cancel_note" name="owner_note" style="min-height:70px;" required
                    placeholder="The item broke, or plans changed. <?= e(explode(' ', (string) $request['requester_name'])[0]) ?> will read this."></textarea>
        </div>
        <button type="submit" class="btn btn-danger btn-sm"
                data-confirm="Cancel this accepted request? The other person will be told."
                data-confirm-label="Yes, cancel it"
                data-confirm-dismiss="Keep it">Cancel this request</button>
      </form>
    </details>
  </div>
<?php endif; ?>

<?php /* ---- The requester withdraws ---- */ ?>
<?php if (!$isOwner && in_array($status, ['pending', 'accepted'], true)): ?>
  <div class="card mb-2">
    <div class="card-head"><h2>Changed your mind?</h2></div>
    <p class="small muted mb-2">
      Cancelling tells the owner you no longer need the item
      <?= $status === 'accepted' ? ' and frees it for someone else.' : '.' ?>
    </p>
    <form method="post" action="<?= url('/requests/' . $id . '/withdraw') ?>">
      <?= csrf_field() ?>
      <button type="submit" class="btn btn-secondary"
              data-confirm="<?= e(explode(' ', (string) $otherName)[0]) ?> will be told you no longer need “<?= e($request['listing_title']) ?>”<?= $status === 'accepted' ? ', and the item will be free for someone else' : '' ?>. This cannot be undone."
              data-confirm-title="Cancel this request?"
              data-confirm-label="Yes, cancel it"
              data-confirm-dismiss="Keep my request">Cancel my request</button>
    </form>
  </div>
<?php endif; ?>

<?php /* ---- Review, once completed ---- */ ?>
<?php if ($status === 'completed'): ?>
  <div class="card">
    <div class="card-head"><h2>Review</h2></div>
    <?php if ($myReview !== null): ?>
      <p class="mb-1">
        You rated <?= e($otherName) ?>
        <span class="rating-stars"><?= e(stars((int) $myReview['rating'])) ?></span>
      </p>
      <?php if (!empty($myReview['comment'])): ?>
        <p class="small muted" style="white-space:pre-line;"><?= e($myReview['comment']) ?></p>
      <?php endif; ?>
      <div class="btn-row mt-2">
        <a class="btn btn-secondary btn-sm" href="<?= url('/reviews/' . (int) $myReview['review_id'] . '/edit') ?>">Edit review</a>
      </div>
    <?php else: ?>
      <p class="small muted mb-2">
        This exchange is complete. Leaving a review helps everyone else judge who to deal with.
      </p>
      <a class="btn" href="<?= url('/reviews/write/' . $id) ?>">Review <?= e($otherName) ?></a>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (in_array($status, ['accepted', 'completed'], true)): ?>
  <p class="small muted center mt-3">
    Something went wrong with this exchange?
    <a href="<?= url('/complaints/report?user=' . $otherId . '&listing=' . (int) $request['listing_id']) ?>">
      Report a problem
    </a>
  </p>
<?php endif; ?>


