<?php
/**
 * NexUse — the confirmation dialog.
 *
 * MVC layer: View partial. Rendered once by the layout, for every page.
 *
 * Anything carrying data-confirm — withdraw a complaint, delete a listing, take
 * a message back — opens this instead of the browser's own confirm() box, which
 * cannot be styled and says "localhost:8000 says" above the question.
 *
 * app.js fills in the question and remembers what asked, so one dialog serves
 * the whole site. Without JavaScript nothing is intercepted and the action goes
 * straight through, exactly as it did before.
 */
?>
<div class="modal" id="confirm" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel confirm-panel">
    <div class="confirm-icon" aria-hidden="true">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
           stroke-linecap="round" stroke-linejoin="round">
        <path d="M12 4.2 2.6 20h18.8z"/><path d="M12 10v4.2"/><path d="M12 17.2h.01"/>
      </svg>
    </div>

    <h2 id="confirm-title">Are you sure?</h2>
    <p class="confirm-question" data-confirm-question></p>

    <div class="confirm-actions">
      <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
      <button type="button" class="btn btn-danger" data-confirm-go>Yes, continue</button>
    </div>
  </div>
</div>
