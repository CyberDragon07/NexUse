<?php
/**
 * NexUse — the sign out confirmation, opened from the account menu.
 *
 * MVC layer: View partial. Rendered once by the layout, for signed-in members.
 *
 * The same centred dialog as the donation and notification ones. Works with
 * JavaScript off: the menu item is a link to #signout and CSS :target shows
 * this overlay, so the form below is always reachable.
 */
?>
<div class="modal" id="signout" role="dialog" aria-modal="true" aria-labelledby="signout-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel signout-panel">
    <a class="modal-close" href="#" data-modal-close aria-label="Close">&times;</a>

    <div class="signout-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M14.5 4.5h3a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2h-3"/>
        <path d="M10 8l-4 4 4 4"/>
        <path d="M6 12h9"/>
      </svg>
    </div>

    <h2 id="signout-title">Sign out of NexUse?</h2>
    <p class="signout-lead">
      You will need your email and password to get back in. Nothing you have
      posted is affected.
    </p>

    <div class="signout-actions">
      <form method="post" action="<?= url('/logout') ?>">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-danger">Sign out</button>
      </form>
      <a class="btn btn-secondary" href="#" data-modal-close>Stay signed in</a>
    </div>
  </div>
</div>
