<?php
/**
 * NexUse — confirm your email address.
 *
 * MVC layer: View. Member 4.
 *
 * @var array<string, mixed> $user
 * @var int                  $wait   Seconds before another link may be sent.
 * @var string               $driver 'smtp' or 'log'
 */
?>

<div class="page-head">
  <div>
    <h1>Confirm your email address</h1>
    <p class="subtitle">One click, and other members can see your address is real.</p>
  </div>
</div>

<div class="card">
  <p>
    We sent a link to <strong><?= e($user['email']) ?></strong>. Open it to confirm the
    address is yours. It works for 48 hours.
  </p>

  <p class="muted small">
    Until then you can browse and look at profiles, but you cannot post an item, send a
    request or message a member. These are the things other people have to trust you for,
    so a confirmed address comes first.
  </p>

  <?php if ($driver === 'log'): ?>
    <div class="alert alert-warning">
      <span>
        Email is in <strong>log mode</strong> on this server, so nothing was really sent.
        The message is saved as an .eml file in <code>storage/mail/</code>. To send real
        email, set up Gmail in <code>config/config.local.php</code>.
      </span>
    </div>
  <?php endif; ?>

  <form method="post" action="<?= url('/email/resend') ?>" class="flex flex-wrap gap-sm" style="align-items:center;">
    <?= csrf_field() ?>
    <button type="submit" class="btn" <?= $wait > 0 ? 'disabled' : '' ?>>Send a new link</button>
    <?php if ($wait > 0): ?>
      <span class="small muted">You can ask again in <?= (int) $wait ?> seconds.</span>
    <?php else: ?>
      <span class="small muted">Nothing arrived? Check your spam folder first.</span>
    <?php endif; ?>
  </form>
</div>
