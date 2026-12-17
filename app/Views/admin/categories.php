<?php
/**
 * NexUse — admin category management.
 *
 * MVC layer: View. Member 4, on Member 1's categories table.
 *
 * Adding and renaming happen in dialogs rather than in the table. The rename
 * dialog shows what the category holds before the name changes.
 *
 * Both dialogs work without JavaScript: Add is a link to #category-add, and
 * Rename reloads the page with ?edit=ID#category-edit so the server fills it
 * in. With JavaScript, app.js (initCategoryDialogs) fills the rename dialog
 * from the JSON below without reloading, previews the new slug and warns
 * about duplicates while typing.
 *
 * @var list<array<string, mixed>>      $categories
 * @var array<int, array<string, mixed>> $details
 * @var array<string, mixed>|null       $editing
 * @var array<string, string>           $errors
 * @var string                          $adminNav
 */

use App\Core\View;

/* What each category looks like to the dialog. Formatted here, once, so the
   page filled in by the server and the dialog filled in by app.js read the
   same. */
$view = static function (array $c): array {
    $id = (int) $c['category_id'];

    return $c + [
        'created'     => short_date((string) $c['created_at']),
        'latest_when' => $c['latest_at'] ? time_ago((string) $c['latest_at']) : '',
        'latest_url'  => $c['latest_id'] ? url('/listings/' . (int) $c['latest_id']) : '',
        'browse_url'  => url('/browse?category=' . $id),
        'update_url'  => url('/admin/categories/' . $id . '/update'),
    ];
};

$payload = [];
foreach ($details as $id => $c) {
    $payload[$id] = $view($c);
}

$e = $editing !== null ? $view($editing) : null;
$v = static fn(string $key): string => $e === null ? '' : e((string) $e[$key]);
$n = static fn(string $key): int => $e === null ? 0 : (int) $e[$key];
?>

<div class="page-head">
  <div>
    <h1>Categories</h1>
    <p class="subtitle">
      The list people choose from when they post an item ·
      <?= count($categories) ?> categor<?= count($categories) === 1 ? 'y' : 'ies' ?>
    </p>
  </div>
  <a class="btn" href="#category-add" data-modal-open="category-add">+ Add a category</a>
</div>

<div class="split">
  <?php View::partial('partials.admin_nav', ['adminNav' => $adminNav]); ?>

  <div>
<?php if (empty($categories)): ?>
  <div class="empty">
    <div class="icon">🏷️</div>
    <h3>No categories yet</h3>
    <p>Listings can be posted without a category, but they are harder to find.</p>
    <a class="btn" href="#category-add" data-modal-open="category-add">Add the first one</a>
  </div>
<?php else: ?>
  <div class="table-wrap table-admin">
    <table>
      <thead>
        <tr><th>Name</th><th>Slug</th><th class="num">Listings</th><th class="num">On Browse</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($categories as $category): ?>
          <?php $cid = (int) $category['category_id']; ?>
          <tr>
            <td>
              <a class="primary" href="<?= url('/admin/categories?edit=' . $cid) ?>#category-edit"
                 data-category-edit="<?= $cid ?>"><?= e($category['name']) ?></a>
              <span class="sub">Added <?= e(short_date((string) $category['created_at'])) ?></span>
            </td>
            <td class="small muted"><code><?= e($category['slug']) ?></code></td>
            <td class="num"><?= (int) $category['total'] ?></td>
            <td class="num">
              <?php if ((int) $category['on_browse'] > 0): ?>
                <a href="<?= url('/browse?category=' . $cid) ?>"><?= (int) $category['on_browse'] ?></a>
              <?php else: ?>0<?php endif; ?>
            </td>
            <td>
              <div class="table-actions">
                <a class="btn btn-secondary btn-sm" href="<?= url('/admin/categories?edit=' . $cid) ?>#category-edit"
                   data-category-edit="<?= $cid ?>">Rename</a>
                <form method="post" action="<?= url('/admin/categories/' . $cid . '/delete') ?>"
                      data-confirm="Delete “<?= e($category['name']) ?>”? <?= (int) $category['total'] ?> listing(s) will become uncategorised."
                      data-confirm-label="Delete category">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-ghost btn-sm" style="color:var(--red);">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <p class="small muted mt-2">
    Deleting a category does not delete any listings — those listings simply become
    uncategorised and can be reassigned by their owner. Renaming keeps every listing in it.
  </p>
<?php endif; ?>
  </div>
</div>

<script type="application/json" id="category-data"><?= json_encode(
    ['categories' => (object) $payload],
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE
) ?></script>

<!-- ------------------------------------------------------------ Add -- -->
<div class="modal" id="category-add" role="dialog" aria-modal="true" aria-labelledby="category-add-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel cat-panel">
    <a class="modal-close" href="#" data-modal-close aria-label="Close">&times;</a>

    <p class="cat-eyebrow">New category</p>
    <h2 id="category-add-title">Add a category</h2>
    <p class="cat-lead">It appears straight away in the list members choose from when they post an item.</p>

    <form method="post" action="<?= url('/admin/categories/create') ?>" novalidate data-cat-form="add">
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="cat-add-name">Name</label>
        <input type="text" id="cat-add-name" name="name" maxlength="80" autocomplete="off"
               value="<?= isset($errors['name']) ? e((string) old('name')) : '' ?>" placeholder="Garden &amp; Outdoor"
               class="<?= isset($errors['name']) ? 'has-error' : '' ?>" data-cat-name>
        <p class="field-error" data-cat-warning <?= isset($errors['name']) ? '' : 'hidden' ?>><?= e($errors['name'] ?? '') ?></p>
        <p class="field-hint">Address name: <code data-cat-slug-new><?= isset($errors['name']) ? (e(\App\Models\Category::slugify((string) old('name'))) ?: '—') : '—' ?></code></p>
      </div>

      <?php if (!empty($categories)): ?>
        <div class="cat-existing">
          <span class="small muted">Already there:</span>
          <?php foreach ($categories as $category): ?>
            <span class="cat-chip"><?= e($category['name']) ?></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="cat-actions">
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn">Add category</button>
      </div>
    </form>
  </div>
</div>

<!-- --------------------------------------------------- Rename + details -- -->
<div class="modal" id="category-edit" role="dialog" aria-modal="true" aria-labelledby="category-edit-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel cat-panel">
    <a class="modal-close" href="#" data-modal-close aria-label="Close">&times;</a>

    <p class="cat-eyebrow">Category #<span data-cat="category_id"><?= $v('category_id') ?></span> · added <span data-cat="created"><?= $v('created') ?></span></p>
    <h2 id="category-edit-title" data-cat="name"><?= $e === null ? 'Choose a category' : $v('name') ?></h2>
    <p class="cat-lead">Slug <code data-cat="slug"><?= $v('slug') ?></code></p>

    <div class="cat-stats">
      <div class="cat-stat"><strong data-cat="total"><?= $n('total') ?></strong><span>Listings</span></div>
      <div class="cat-stat"><strong data-cat="on_browse"><?= $n('on_browse') ?></strong><span>On Browse now</span></div>
      <div class="cat-stat"><strong data-cat="members"><?= $n('members') ?></strong><span>Members posting</span></div>
      <div class="cat-stat"><strong data-cat="requests"><?= $n('requests') ?></strong><span>Requests made</span></div>
    </div>

    <dl class="cat-breakdown">
      <div>
        <dt>By status</dt>
        <dd>
          <span class="cat-chip">Available <b data-cat="available"><?= $n('available') ?></b></span>
          <span class="cat-chip">Reserved <b data-cat="reserved"><?= $n('reserved') ?></b></span>
          <span class="cat-chip">Completed <b data-cat="completed"><?= $n('completed') ?></b></span>
          <span class="cat-chip">Removed <b data-cat="removed"><?= $n('removed') ?></b></span>
          <span class="cat-chip">Hidden <b data-cat="hidden"><?= $n('hidden') ?></b></span>
          <span class="cat-chip">In review <b data-cat="in_review"><?= $n('in_review') ?></b></span>
        </dd>
      </div>
      <div>
        <dt>By type</dt>
        <dd>
          <span class="cat-chip">Sell <b data-cat="type_sell"><?= $n('type_sell') ?></b></span>
          <span class="cat-chip">Rent <b data-cat="type_rent"><?= $n('type_rent') ?></b></span>
          <span class="cat-chip">Share <b data-cat="type_share"><?= $n('type_share') ?></b></span>
          <span class="cat-chip">Donate <b data-cat="type_donate"><?= $n('type_donate') ?></b></span>
        </dd>
      </div>
      <div>
        <dt>Newest listing</dt>
        <dd>
          <span data-cat-when-empty="latest_url" <?= $e !== null && $e['latest_url'] !== '' ? 'hidden' : '' ?>>None yet</span>
          <span data-cat-when-set="latest_url" <?= $e === null || $e['latest_url'] === '' ? 'hidden' : '' ?>>
            <a href="<?= $v('latest_url') ?>" data-cat-href="latest_url" data-cat="latest_title"><?= $v('latest_title') ?></a>
            <span class="muted small">· <span data-cat="latest_when"><?= $v('latest_when') ?></span></span>
          </span>
        </dd>
      </div>
    </dl>

    <form method="post" action="<?= $v('update_url') ?>" novalidate data-cat-form="edit">
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="cat-edit-name">New name</label>
        <input type="text" id="cat-edit-name" name="name" maxlength="80" autocomplete="off"
               value="<?= e(isset($errors['rename']) ? (string) old('name') : (string) ($e['name'] ?? '')) ?>"
               class="<?= isset($errors['rename']) ? 'has-error' : '' ?>" data-cat-name>
        <p class="field-error" data-cat-warning <?= isset($errors['rename']) ? '' : 'hidden' ?>><?= e($errors['rename'] ?? '') ?></p>
        <p class="field-hint">
          Address name: <code data-cat="slug"><?= $v('slug') ?></code> →
          <code data-cat-slug-new><?= e(\App\Models\Category::slugify(isset($errors['rename']) ? (string) old('name') : (string) ($e['name'] ?? ''))) ?></code>.
          Listings stay in the category; only its name changes.
        </p>
      </div>

      <div class="cat-actions">
        <a class="btn btn-ghost cat-browse" href="<?= $v('browse_url') ?>" data-cat-href="browse_url">View on Browse</a>
        <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
        <button type="submit" class="btn">Save name</button>
      </div>
    </form>
  </div>
</div>
