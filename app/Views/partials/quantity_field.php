<?php
/**
 * NexUse — "How many?" on a request for a sale or a donation.
 *
 * Shown only when the listing has more than one free unit; with one, the
 * request is for that one and a hidden field says so. For a sale, app.js
 * keeps the total (price × how many) under the field up to date.
 *
 * @var int   $free  units nobody has been promised yet
 * @var mixed $price the price of one (0 for a donation)
 * @var string|null $error
 */
$free  = max(1, (int) $free);
$price = (float) ($price ?? 0);
$value = (int) (old('quantity', '1') ?: 1);
$value = min(max(1, $value), $free);
?>
<?php if ($free > 1): ?>
  <div class="form-group qty-field">
    <label for="quantity">How many?</label>
    <div class="qty-row">
      <input type="number" id="quantity" name="quantity" min="1" max="<?= $free ?>" step="1"
             value="<?= $value ?>" required inputmode="numeric"
             <?= !empty($error) ? 'aria-invalid="true"' : '' ?>>
      <span class="small muted"><?= $free ?> available</span>
    </div>
    <?php if (!empty($error)): ?><p class="field-error"><?= e($error) ?></p><?php endif; ?>
  </div>
  <?php if ($price > 0): ?>
    <div class="rent-total" data-sale-total data-price="<?= e((string) $price) ?>" aria-live="polite" hidden>
      <span class="rent-total-sum" data-sale-total-sum></span>
      <strong class="rent-total-amount" data-sale-total-amount></strong>
    </div>
  <?php endif; ?>
<?php else: ?>
  <input type="hidden" name="quantity" value="1">
<?php endif; ?>
