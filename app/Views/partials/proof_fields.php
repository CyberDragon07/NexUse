<?php
/**
 * NexUse — proof of purchase and warranty, the optional part of a listing.
 *
 * MVC layer: View partial. Member 1.
 *
 * The receipt photo is shown only to the owner and administrators, because a
 * receipt carries a name, a shop and sometimes a card number. Other members
 * see that one is on file, not the paper itself.
 *
 * @var array<string, string>     $errors
 * @var array<string, mixed>|null $listing Null on the create form.
 */

$warranty = (string) old('warranty_info', $listing['warranty_info'] ?? '');
$proof    = $listing['proof_path'] ?? null;
?>
<div class="card mb-2">
  <div class="card-head">
    <h2>Proof of purchase and warranty <span class="muted small" style="font-weight:400;">optional</span></h2>
  </div>

  <div class="form-group">
    <label for="warranty_info">Warranty</label>
    <input type="text" id="warranty_info" name="warranty_info" maxlength="255"
           value="<?= e($warranty) ?>"
           class="<?= isset($errors['warranty_info']) ? 'has-error' : '' ?>"
           placeholder="Singer warranty until March 2027, card included">
    <?php if (isset($errors['warranty_info'])): ?>
      <p class="field-error"><?= e($errors['warranty_info']) ?></p>
    <?php else: ?>
      <p class="field-hint">Leave blank if there is no warranty left.</p>
    <?php endif; ?>
  </div>

  <?php if (!empty($proof)): ?>
    <div class="proof-current mb-2">
      <img src="<?= url((string) $proof) ?>" alt="Your proof of purchase">
      <div>
        <strong>Proof of purchase on file</strong>
        <p class="small muted mb-1">Other members see that you have one, not the photo itself.</p>
        <button type="submit" name="action" value="remove_proof" formnovalidate
                class="btn btn-ghost btn-sm" style="color:var(--red);"
                data-confirm="Remove the proof of purchase?">Remove</button>
      </div>
    </div>
  <?php endif; ?>

  <div class="form-group mb-0">
    <label for="proof"><?= empty($proof) ? 'Receipt or bill photo' : 'Replace the receipt photo' ?></label>
    <input type="file" id="proof" name="proof" accept="image/*">
    <p class="field-hint">
      Only you and NexUse administrators can see this photo. Your listing shows a
      "Proof of purchase provided" badge. Cover any card number before you photograph it.
    </p>
  </div>
</div>
