<?php
/**
 * NexUse — the trust score, with its working shown.
 *
 * MVC layer: View partial. Member 3.
 *
 * A score nobody can audit is a score nobody should be asked to trust, so the
 * parts are printed as well as the total. The weights come from the model, so
 * this panel cannot drift away from the arithmetic behind it.
 *
 * @var array<string, mixed> $trust
 * @var string|null          $trustName First name, for the sentence under a band
 */

use App\Models\Trust;

$band  = (string) ($trust['band'] ?? 'new');
$score = (int) ($trust['score'] ?? 0);

$returnsDue = (int) ($trust['returns_due'] ?? 0);
$onTime     = (int) ($trust['on_time'] ?? 0);
$onTimeRate = $returnsDue > 0 ? round($onTime / $returnsDue * 100) : null;
?>
<div class="trust">
  <div class="trust-head">
    <span class="trust-band trust-<?= e($band) ?>"><?= e(Trust::label($band)) ?></span>
    <span class="trust-score"><?= $score ?><span>/100</span></span>
  </div>

  <div class="trust-bar" aria-hidden="true">
    <span style="width: <?= $score ?>%;"></span>
  </div>

  <dl class="trust-parts">
    <div>
      <dt>Returned on time</dt>
      <dd>
        <?php if ($onTimeRate === null): ?>
          <span class="muted">nothing borrowed yet</span>
        <?php else: ?>
          <?= $onTimeRate ?>% <span class="muted">(<?= $onTime ?> of <?= $returnsDue ?>)</span>
        <?php endif; ?>
      </dd>
    </div>
    <div>
      <dt>Exchanges completed</dt>
      <dd><?= (int) ($trust['completed'] ?? 0) ?></dd>
    </div>
    <div>
      <dt>Average rating</dt>
      <dd>
        <?php if ($trust['avg_rating'] === null): ?>
          <span class="muted">no reviews yet</span>
        <?php else: ?>
          <?= e(number_format((float) $trust['avg_rating'], 1)) ?> / 5
        <?php endif; ?>
      </dd>
    </div>
    <div>
      <dt>Answers requests in</dt>
      <dd>
        <?php if ($trust['response_hours'] === null): ?>
          <span class="muted">no requests yet</span>
        <?php else: ?>
          <?= e(number_format((float) $trust['response_hours'], 0)) ?> hours
        <?php endif; ?>
      </dd>
    </div>
    <?php if ((int) ($trust['disputes'] ?? 0) > 0): ?>
      <div>
        <dt>Complaints upheld or open</dt>
        <dd class="trust-bad"><?= (int) $trust['disputes'] ?></dd>
      </div>
    <?php endif; ?>
  </dl>

  <p class="trust-note">
    Worked out from what this account has actually done — returns weigh heaviest,
    because that is what a lender needs to know. Updated
    <?= e(time_ago((string) ($trust['computed_at'] ?? date('Y-m-d H:i:s')))) ?>.
  </p>
</div>
