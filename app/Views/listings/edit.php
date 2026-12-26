<?php
/**
 * NexUse — edit a listing.
 *
 * MVC layer: View. Member 1 · Update.
 *
 * @var array<string, mixed>       $listing
 * @var list<array<string, mixed>> $images
 * @var list<array<string, mixed>> $categories
 * @var array<string, string>      $errors
 * @var list<array<string, mixed>> $periods  Offered rental periods
 * @var list<array<string, mixed>> $bookings Accepted bookings
 */

use App\Core\View;
use App\Models\Listing;
use App\Models\ListingImage;

$id = (int) $listing['listing_id'];

/** The resubmitted value if the form was rejected, otherwise the stored one. */
$field = static fn(string $name): string => (string) old($name, $listing[$name] ?? '');

$typeBlurbs = [
    'sell'   => ['For sale',  'Sold for a price'],
    'rent'   => ['For rent',  'Returned, for a fee'],
    'share'  => ['To borrow', 'Returned, free'],
    'donate' => ['Donation',  'Given away free'],
];
?>

<div class="page-head">
  <div>
    <h1>Edit listing</h1>
    <p class="subtitle">Changes are live as soon as you save.</p>
  </div>
  <a class="btn btn-ghost" href="<?= url('/listings/' . $id) ?>">View listing</a>
</div>

<?php if (isset($errors['form'])): ?>
  <div class="alert alert-error"><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<?php /* Why an administrator held or rejected it, so the owner knows what to change. */ ?>
<?php if (in_array($listing['moderation_status'] ?? 'clear', ['held', 'rejected'], true)): ?>
  <div class="alert alert-warning">
    <span>
      <strong><?= $listing['moderation_status'] === 'held' ? 'Waiting for review.' : 'Rejected by an administrator.' ?></strong>
      <?= e((string) ($listing['moderation_note'] ?? '')) ?>
      <?php if ($listing['moderation_status'] === 'rejected'): ?>
        Saving your changes sends it back for another review.
      <?php endif; ?>
    </span>
  </div>
<?php endif; ?>

<form method="post" action="<?= url('/listings/' . $id . '/edit') ?>" enctype="multipart/form-data" novalidate
      data-listing-form data-existing-images="<?= count($images) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="image_id" id="image-id-field" value="">

  <div class="card mb-2">
    <div class="card-head"><h2>How are you offering it?</h2></div>

    <div class="radio-cards">
      <?php foreach ($typeBlurbs as $value => [$label, $blurb]): ?>
        <label class="radio-card">
          <input type="radio" name="listing_type" value="<?= e($value) ?>"
                 <?= $field('listing_type') === $value ? 'checked' : '' ?>>
          <strong><?= e($label) ?></strong>
          <span><?= e($blurb) ?></span>
        </label>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="card mb-2">
    <div class="card-head"><h2>About the item</h2></div>

    <div class="form-group">
      <label for="title">Title</label>
      <input type="text" id="title" name="title" value="<?= e($field('title')) ?>"
             class="<?= isset($errors['title']) ? 'has-error' : '' ?>" required>
      <?php if (isset($errors['title'])): ?>
        <p class="field-error"><?= e($errors['title']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description"
                class="<?= isset($errors['description']) ? 'has-error' : '' ?>"
                required><?= e($field('description')) ?></textarea>
      <?php if (isset($errors['description'])): ?>
        <p class="field-error"><?= e($errors['description']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id">
          <option value="">Choose a category…</option>
          <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['category_id'] ?>"
                    <?= $field('category_id') === (string) $category['category_id'] ? 'selected' : '' ?>>
              <?= e($category['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="item_condition">Condition</label>
        <select id="item_condition" name="item_condition">
          <?php foreach (Listing::CONDITIONS as $c): ?>
            <option value="<?= e($c) ?>" <?= $field('item_condition') === $c ? 'selected' : '' ?>>
              <?= e(condition_label($c)) ?> — <?= e(condition_meaning($c)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <?php View::partial('partials.condition_fields', [
      'errors' => $errors,
      'value'  => static fn(string $name, string $default = ''): string => $field($name),
  ]); ?>

  <div class="card mb-2">
    <div class="card-head"><h2>Price, place and availability</h2></div>

    <div class="form-row">
      <div class="form-group" id="price-group">
        <label for="price">Price (Rs)</label>
        <input type="number" id="price" name="price" min="0" step="0.01"
               value="<?= e($field('price')) ?>"
               class="<?= isset($errors['price']) ? 'has-error' : '' ?>">
        <?php if (isset($errors['price'])): ?>
          <p class="field-error"><?= e($errors['price']) ?></p>
        <?php endif; ?>
      </div>

      <?php /* Sales and donations only — app.js hides this for rentals and loans,
               which are always one item. */ ?>
      <div class="form-group" id="quantity-group" data-quantity-only>
        <label for="quantity">How many do you have?</label>
        <input type="number" id="quantity" name="quantity" min="0" max="<?= \App\Models\Listing::MAX_QUANTITY ?>" step="1"
               value="<?= e((string) $field('quantity')) ?>" inputmode="numeric"
               class="<?= isset($errors['quantity']) ? 'has-error' : '' ?>">
        <?php if (isset($errors['quantity'])): ?>
          <p class="field-error"><?= e($errors['quantity']) ?></p>
        <?php else: ?>
          <p class="field-hint">Identical items, all in the same condition. People can ask for several.</p>
        <?php endif; ?>
        <?php $held = \App\Models\Listing::unitsHeld((int) $listing['listing_id']); ?>
        <?php if ($held > 0): ?>
          <p class="field-hint"><?= $held ?> promised to accepted requests — it cannot go lower than that.</p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="location">Location</label>
        <input type="text" id="location" name="location" value="<?= e($field('location')) ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="status">Availability</label>
      <select id="status" name="status">
        <option value="available" <?= $field('status') === 'available' ? 'selected' : '' ?>>Available — accepting requests</option>
        <option value="reserved"  <?= $field('status') === 'reserved'  ? 'selected' : '' ?>>Reserved — promised to someone</option>
        <option value="completed" <?= $field('status') === 'completed' ? 'selected' : '' ?>>Completed — gone</option>
      </select>
      <p class="field-hint">Only available items appear in browse results.</p>
    </div>

    <div class="form-group mb-0">
      <label class="check">
        <input type="checkbox" name="is_hidden" value="1"
               <?= (int) old('is_hidden', $listing['is_hidden']) === 1 ? 'checked' : '' ?>>
        <span>Hide from Browse — keep the listing, but stop showing it to other members</span>
      </label>
      <p class="field-hint">
        Nothing is lost: photos, requests and reviews stay as they are, and you can show it
        again whenever you like. Hiding is the gentler alternative to deleting.
      </p>
    </div>
  </div>

  <div class="card mb-2">
    <div class="card-head"><h2>Photos <span class="required-tag">at least one</span></h2></div>

    <?php if (isset($errors['images'])): ?>
      <p class="field-error mb-2"><?= e($errors['images']) ?></p>
    <?php endif; ?>

    <?php if (!empty($images)): ?>
      <div class="flex flex-wrap mb-2" style="gap:12px;">
        <?php foreach ($images as $image): ?>
          <div style="width:132px;">
            <img src="<?= url((string) $image['image_path']) ?>" alt=""
                 style="width:132px;height:100px;object-fit:cover;border-radius:5px;border:2px solid <?= $image['is_primary'] ? 'var(--blue)' : 'var(--border)' ?>;">
            <div class="flex gap-sm mt-1" style="justify-content:space-between;">
              <?php if ((int) $image['is_primary'] === 1): ?>
                <span class="badge badge-sell">Main</span>
              <?php else: ?>
                <button type="submit" name="action" value="make_primary" formnovalidate
                        class="btn btn-ghost btn-sm"
                        onclick="document.getElementById('image-id-field').value='<?= (int) $image['image_id'] ?>';">
                  Make main
                </button>
              <?php endif; ?>

              <button type="submit" name="action" value="remove_image" formnovalidate
                      class="btn btn-ghost btn-sm" style="color:var(--red);"
                      data-confirm="Remove this image?"
                      onclick="document.getElementById('image-id-field').value='<?= (int) $image['image_id'] ?>';">
                Remove
              </button>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <p class="muted small">
        No photos yet. Listings now need at least one, so add a photo before you save.
      </p>
    <?php endif; ?>

    <?php if (count($images) < ListingImage::MAX_PER_LISTING): ?>
      <?php $room = ListingImage::MAX_PER_LISTING - count($images); ?>
      <div class="form-group">
        <label for="images">Add more images</label>
        <input type="file" id="images" name="images[]" accept="image/*" multiple data-preview-input>
        <p class="field-hint">Up to <?= ListingImage::MAX_PER_LISTING ?> in total — <?= $room ?> slot<?= $room === 1 ? '' : 's' ?> left.</p>
      </div>
      <div id="image-preview" class="flex flex-wrap gap-sm"></div>
    <?php endif; ?>
  </div>

  <?php View::partial('partials.proof_fields', ['errors' => $errors, 'listing' => $listing]); ?>

  <p class="small muted" data-form-problems hidden></p>

  <div class="form-actions">
    <button type="submit" name="action" value="save" class="btn btn-lg">Save changes</button>
    <a class="btn btn-ghost" href="<?= url('/listings/' . $id) ?>">Cancel</a>
    <a class="btn btn-danger btn-sm" style="margin-left:auto;"
       href="<?= url('/listings/' . $id . '/delete') ?>">Delete listing</a>
  </div>
</form>

<?php /* The availability calendar's owner side. Its own forms, so it sits
         outside the main form above (forms cannot nest). */ ?>
<?php if (is_returnable((string) $listing['listing_type'])): ?>
  <div class="card mt-3" id="availability">
    <div class="card-head"><h2>Available dates</h2></div>
    <p class="small muted">
      When people can rent or borrow this. With no periods it is offered on any date.
      Accepted requests book their dates automatically, so you never need to block them here.
    </p>

    <?php if (empty($periods)): ?>
      <p class="small"><strong>Offered any time.</strong></p>
    <?php else: ?>
      <ul class="period-list">
        <?php foreach ($periods as $period): ?>
          <li>
            <span><?= e(short_date((string) $period['start_date'])) ?> – <?= e(short_date((string) $period['end_date'])) ?></span>
            <form method="post" action="<?= url('/listings/' . $id . '/periods') ?>" class="inline-form">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="remove">
              <input type="hidden" name="period_id" value="<?= (int) $period['period_id'] ?>">
              <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);"
                      data-confirm="Remove this period?">Remove</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <form method="post" action="<?= url('/listings/' . $id . '/periods') ?>" class="flex flex-wrap gap-sm" style="align-items:flex-end;">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <div class="form-group mb-0">
        <label for="period_start">From</label>
        <input type="date" id="period_start" name="start_date" min="<?= date('Y-m-d') ?>" required>
      </div>
      <div class="form-group mb-0">
        <label for="period_end">Until</label>
        <input type="date" id="period_end" name="end_date" min="<?= date('Y-m-d') ?>" required>
      </div>
      <button type="submit" class="btn btn-secondary">Add period</button>
    </form>

    <?php if (!empty($bookings)): ?>
      <h3 class="mt-3" style="font-size:14px;">Booked</h3>
      <ul class="small mb-0">
        <?php foreach ($bookings as $booking): ?>
          <li>
            <a href="<?= url('/requests/' . (int) $booking['request_id']) ?>">
              <?= e(short_date((string) $booking['start_date'])) ?> – <?= e(short_date((string) $booking['return_date'])) ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
<?php endif; ?>
