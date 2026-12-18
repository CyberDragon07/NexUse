<?php
/**
 * NexUse — the condition report fields of a listing form.
 *
 * MVC layer: View partial. Member 1. Shared by create and edit so the two
 * forms ask the same questions in the same words.
 *
 * @var array<string, string>            $errors
 * @var callable(string, string): string $value  The value to redraw a field with.
 */

use App\Models\Listing;
?>
<div class="card mb-2">
  <div class="card-head">
    <h2>Condition report</h2>
  </div>
  <p class="small muted">
    These answers make up the condition summary shown on your listing. Honest answers
    are what let somebody say yes to a stranger's item.
  </p>

  <div class="form-group">
    <label for="defects">Existing defects <span class="required-tag">required</span></label>
    <textarea id="defects" name="defects" rows="3" maxlength="1000"
              class="<?= isset($errors['defects']) ? 'has-error' : '' ?>"
              placeholder="Scratch on the left side, charger missing, battery lasts about 2 hours. Or: None that I know of."
              required><?= e($value('defects')) ?></textarea>
    <?php if (isset($errors['defects'])): ?>
      <p class="field-error"><?= e($errors['defects']) ?></p>
    <?php else: ?>
      <p class="field-hint">
        Faults, damage, wear and missing parts. If there are none, say so. For Fair or Poor
        items, describe the faults.
      </p>
    <?php endif; ?>
  </div>

  <div class="form-row">
    <div class="form-group">
      <label for="item_age">How old is it?</label>
      <select id="item_age" name="item_age" class="<?= isset($errors['item_age']) ? 'has-error' : '' ?>" required>
        <option value="">Choose…</option>
        <?php foreach (Listing::AGES as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $value('item_age') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['item_age'])): ?>
        <p class="field-error"><?= e($errors['item_age']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="usage_level">How much has it been used?</label>
      <select id="usage_level" name="usage_level" class="<?= isset($errors['usage_level']) ? 'has-error' : '' ?>" required>
        <option value="">Choose…</option>
        <?php foreach (Listing::USAGE as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $value('usage_level') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
      <?php if (isset($errors['usage_level'])): ?>
        <p class="field-error"><?= e($errors['usage_level']) ?></p>
      <?php endif; ?>
    </div>
  </div>
</div>
