<?php
/**
 * NexUse — "close my account", opened from the profile page.
 *
 * MVC layer: View partial. Member 3.
 *
 * The same centred dialog the donation, notification and sign out pop-ups use,
 * so it inherits Escape to close, the page locked behind it and focus kept
 * inside. Without JavaScript the :target rule shows it, and the form still
 * works — it is an ordinary POST.
 *
 * The reasons come from the controller, so the list offered here and the list
 * accepted there cannot drift apart.
 */

use App\Controllers\ProfileController;
?>
<div class="modal" id="close-account" role="dialog" aria-modal="true" aria-labelledby="close-account-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel close-panel">
    <a class="modal-close" href="#" data-modal-close aria-label="Close">&times;</a>

    <h2 id="close-account-title">Close your account</h2>
    <p class="close-lead">
      Your listings, requests, reviews and messages are deleted with it, and none of it
      can be brought back. Before you go, it would help to know why.
    </p>

    <form method="post" action="<?= url('/profile/delete') ?>" class="close-form">
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="close-reason">Why are you leaving?</label>
        <select id="close-reason" name="reason" required>
          <option value="">Choose a reason…</option>
          <?php foreach (ProfileController::CLOSE_REASONS as $key => $label): ?>
            <option value="<?= e($key) ?>"><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="close-note">Anything you would like to add? <span class="optional">(optional, unless you chose "something else")</span></label>
        <textarea id="close-note" name="reason_other" rows="3" maxlength="500"></textarea>
        <p class="field-hint">This goes to the administrators, so they can act on it.</p>
      </div>

      <div class="form-group">
        <label for="close-password">Confirm with your password</label>
        <input type="password" id="close-password" name="password"
               autocomplete="current-password" required>
      </div>

      <div class="close-actions">
        <button type="submit" class="btn btn-danger"
                data-confirm="Close your account for good? This cannot be undone.">
          Close my account
        </button>
        <a class="btn btn-secondary" href="#" data-modal-close>Keep my account</a>
      </div>
    </form>
  </div>
</div>
