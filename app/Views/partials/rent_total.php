<?php
/**
 * NexUse — the running total under a rental's date fields.
 *
 * app.js fills it in from the form's start_date and return_date as they
 * change, counting both the first and the return day (as rental_days() does).
 * Hidden until both dates are picked.
 *
 * @var mixed $rate the daily rate
 */
?>
<div class="rent-total" data-rent-total data-rate="<?= e((string) (float) $rate) ?>" aria-live="polite" hidden>
  <span class="rent-total-sum" data-rent-total-sum></span>
  <strong class="rent-total-amount" data-rent-total-amount></strong>
</div>
