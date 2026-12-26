<?php
/**
 * NexUse — post a new item.
 *
 * MVC layer: View. Member 1 · Create.
 *
 * @var list<array<string, mixed>> $categories
 * @var array<string, string>      $errors
 * @var array<string, mixed>       $user
 */

use App\Core\View;
use App\Models\Listing;

$typeBlurbs = [
    'sell'   => ['For sale',  'Sold for a price'],
    'rent'   => ['For rent',  'Returned, for a fee'],
    'share'  => ['To borrow', 'Returned, free'],
    'donate' => ['Donation',  'Given away free'],
];

/* A link such as /listings/create?type=donate opens with that type chosen. */
$askedType    = (string) ($_GET['type'] ?? '');
$selectedType = (string) old('listing_type', in_array($askedType, \App\Models\Listing::TYPES, true) ? $askedType : 'sell');
?>

<div class="page-head">
  <div>
    <h1>Post an item</h1>
    <p class="subtitle">Sell it, rent it out, lend it, or give it away — you choose.</p>
  </div>
  <a class="btn btn-ghost" href="<?= url('/listings') ?>">← My listings</a>
</div>

<?php if (isset($errors['form'])): ?>
  <div class="alert alert-error"><span><?= e($errors['form']) ?></span></div>
<?php endif; ?>

<form method="post" action="<?= url('/listings/create') ?>" enctype="multipart/form-data" novalidate
      data-listing-form data-existing-images="0">
  <?= csrf_field() ?>

  <div class="card mb-2">
    <div class="card-head"><h2>How are you offering it?</h2></div>

    <div class="radio-cards">
      <?php foreach ($typeBlurbs as $value => [$label, $blurb]): ?>
        <label class="radio-card">
          <input type="radio" name="listing_type" value="<?= e($value) ?>"
                 <?= $selectedType === $value ? 'checked' : '' ?>>
          <strong><?= e($label) ?></strong>
          <span><?= e($blurb) ?></span>
        </label>
      <?php endforeach; ?>
    </div>

    <?php if (isset($errors['listing_type'])): ?>
      <p class="field-error"><?= e($errors['listing_type']) ?></p>
    <?php endif; ?>
  </div>

  <div class="card mb-2">
    <div class="card-head"><h2>About the item</h2></div>

    <div class="form-group">
      <label for="title">Title</label>
      <input type="text" id="title" name="title" value="<?= e(old('title')) ?>"
             class="<?= isset($errors['title']) ? 'has-error' : '' ?>"
             placeholder="Bosch rotary hammer drill" required>
      <?php if (isset($errors['title'])): ?>
        <p class="field-error"><?= e($errors['title']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="description">Description</label>
      <textarea id="description" name="description"
                class="<?= isset($errors['description']) ? 'has-error' : '' ?>"
                placeholder="What is it, what condition is it in, what is included, and anything the other person should know."
                required><?= e(old('description')) ?></textarea>
      <?php if (isset($errors['description'])): ?>
        <p class="field-error"><?= e($errors['description']) ?></p>
      <?php else: ?>
        <p class="field-hint">What it is, what is included, and why you are passing it on.</p>
      <?php endif; ?>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="category_id">Category</label>
        <select id="category_id" name="category_id" class="<?= isset($errors['category_id']) ? 'has-error' : '' ?>"
                data-category-guess data-guess-url="<?= e(url('/search/category')) ?>">
          <option value="">Choose a category…</option>
          <?php foreach ($categories as $category): ?>
            <option value="<?= (int) $category['category_id'] ?>"
                    <?= (string) old('category_id') === (string) $category['category_id'] ? 'selected' : '' ?>>
              <?= e($category['name']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (isset($errors['category_id'])): ?>
          <p class="field-error"><?= e($errors['category_id']) ?></p>
        <?php endif; ?>
        <p class="field-hint" data-category-hint hidden></p>
      </div>

      <div class="form-group">
        <label for="item_condition">Condition</label>
        <select id="item_condition" name="item_condition">
          <?php foreach (Listing::CONDITIONS as $c): ?>
            <option value="<?= e($c) ?>" <?= (string) old('item_condition', 'good') === $c ? 'selected' : '' ?>>
              <?= e(condition_label($c)) ?> — <?= e(condition_meaning($c)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>

  <?php View::partial('partials.condition_fields', [
      'errors' => $errors,
      'value'  => static fn(string $name, string $default = ''): string => (string) old($name, $default),
  ]); ?>

  <div class="card mb-2">
    <div class="card-head"><h2>Price and place</h2></div>

    <div class="form-row">
      <div class="form-group" id="price-group">
        <label for="price">Price (Rs)</label>
        <input type="number" id="price" name="price" min="0" step="0.01"
               value="<?= e(old('price')) ?>"
               class="<?= isset($errors['price']) ? 'has-error' : '' ?>">
        <?php if (isset($errors['price'])): ?>
          <p class="field-error"><?= e($errors['price']) ?></p>
        <?php endif; ?>
      </div>

      <?php /* Sales and donations only — app.js hides this for rentals and loans,
               which are always one item. */ ?>
      <div class="form-group" id="quantity-group" data-quantity-only>
        <label for="quantity">How many do you have?</label>
        <input type="number" id="quantity" name="quantity" min="1" max="<?= \App\Models\Listing::MAX_QUANTITY ?>" step="1"
               value="<?= e((string) old('quantity', '1')) ?>" inputmode="numeric"
               class="<?= isset($errors['quantity']) ? 'has-error' : '' ?>">
        <?php if (isset($errors['quantity'])): ?>
          <p class="field-error"><?= e($errors['quantity']) ?></p>
        <?php else: ?>
          <p class="field-hint">Identical items, all in the same condition. People can ask for several.</p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="location">Location</label>
        <input type="text" id="location" name="location"
               value="<?= e(old('location', $user['city'] ?? '')) ?>" placeholder="Colombo">
        <p class="field-hint">Where the item can be collected.</p>
      </div>
    </div>

    <?php /* Rentals and loans only — app.js hides this for the other types. */ ?>
    <div data-returnable-only>
      <div class="form-row">
        <div class="form-group">
          <label for="available_from">Available from <span class="optional">(optional)</span></label>
          <input type="date" id="available_from" name="available_from" min="<?= date('Y-m-d') ?>"
                 value="<?= e(old('available_from')) ?>"
                 class="<?= isset($errors['available_from']) ? 'has-error' : '' ?>">
        </div>
        <div class="form-group">
          <label for="available_to">Available until</label>
          <input type="date" id="available_to" name="available_to" min="<?= date('Y-m-d') ?>"
                 value="<?= e(old('available_to')) ?>">
        </div>
      </div>
      <?php if (isset($errors['available_from'])): ?>
        <p class="field-error"><?= e($errors['available_from']) ?></p>
      <?php else: ?>
        <p class="field-hint">
          The dates people can rent or borrow it. Leave blank to offer it any time. You can
          add more periods later from Edit listing.
        </p>
      <?php endif; ?>
    </div>
  </div>

  <div class="card mb-2">
    <div class="card-head"><h2>Photos <span class="required-tag">required</span></h2></div>

    <div class="form-group">
      <label for="images">Upload 1 to 5 photos of the item itself</label>
      <input type="file" id="images" name="images[]" accept="image/*" multiple data-preview-input
             class="<?= isset($errors['images']) ? 'has-error' : '' ?>">
      <?php if (isset($errors['images'])): ?>
        <p class="field-error"><?= e($errors['images']) ?></p>
      <?php else: ?>
        <p class="field-hint">
          JPG, PNG, GIF or WEBP, up to 2 MB each. The first becomes the main photo.
          Photograph any faults you listed, too. Your own photos, not pictures from the internet.
        </p>
      <?php endif; ?>
    </div>

    <div id="image-preview" class="flex flex-wrap gap-sm"></div>
  </div>

  <?php View::partial('partials.proof_fields', ['errors' => $errors, 'listing' => null]); ?>

  <p class="small muted" data-form-problems hidden></p>

  <div class="form-actions">
    <button type="submit" class="btn btn-lg">Post item</button>
    <a class="btn btn-ghost" href="<?= url('/listings') ?>">Cancel</a>
  </div>
</form>
