<?php
/**
 * NexUse — the review queue.
 *
 * MVC layer: View. Member 4.
 *
 * @var string                     $tab      'listings' or 'members'
 * @var list<array<string, mixed>> $listings Held and flagged listings.
 * @var list<array<string, mixed>> $flags    Open member flags.
 * @var list<array<string, mixed>> $resolved Recently cleared member flags.
 * @var string                     $adminNav
 */

use App\Core\View;
use App\Models\ListingImage;
use App\Models\UserFlag;
?>

<div class="page-head">
  <div>
    <h1>Review queue</h1>
    <p class="subtitle">What the automatic checks found. Nothing here was decided by the machine.</p>
  </div>
</div>

<div class="split">
  <?php View::partial('partials.admin_nav', ['adminNav' => $adminNav]); ?>

  <div>
    <div class="tabs">
      <a href="<?= url('/admin/moderation') ?>" class="<?= $tab === 'listings' ? 'active' : '' ?>">
        Listings<span class="count"><?= count($listings) ?></span>
      </a>
      <a href="<?= url('/admin/moderation?tab=members') ?>" class="<?= $tab === 'members' ? 'active' : '' ?>">
        Members<span class="count"><?= count($flags) ?></span>
      </a>
    </div>

    <?php if ($tab === 'listings'): ?>

      <?php if (empty($listings)): ?>
        <div class="empty">
          <div class="icon">✅</div>
          <h3>Nothing to review</h3>
          <p>No listing is held or flagged right now.</p>
        </div>
      <?php else: ?>
        <p class="small muted">
          <strong>Held</strong> listings are out of Browse until you decide.
          <strong>Flagged</strong> listings are still public; approving one just takes it off this list.
        </p>

        <?php foreach ($listings as $item): ?>
          <?php $thumb = ListingImage::primaryPath((int) $item['listing_id']); ?>
          <div class="card mb-2 review-item">
            <div class="review-item-head">
              <?php if ($thumb !== null): ?>
                <img src="<?= url($thumb) ?>" alt="" class="review-thumb">
              <?php else: ?>
                <span class="review-thumb placeholder" aria-hidden="true">📦</span>
              <?php endif; ?>

              <div style="flex:1;min-width:0;">
                <div class="flex flex-wrap gap-sm mb-1">
                  <span class="badge badge-<?= $item['moderation_status'] === 'held' ? 'rejected' : 'pending' ?>">
                    <?= $item['moderation_status'] === 'held' ? 'Held — not public' : 'Flagged — still public' ?>
                  </span>
                  <span class="badge badge-<?= e((string) $item['listing_type']) ?>"><?= e(listing_type_label((string) $item['listing_type'])) ?></span>
                </div>
                <h3 class="mb-0" style="font-size:16px;">
                  <a href="<?= url('/listings/' . (int) $item['listing_id']) ?>"><?= e($item['title']) ?></a>
                </h3>
                <p class="small muted mb-1">
                  by <a href="<?= url('/admin/users/' . (int) $item['user_id']) ?>"><?= e($item['owner_name']) ?></a>
                  · <?= e(time_ago((string) ($item['flagged_at'] ?? $item['created_at']))) ?>
                </p>
                <p class="small review-reason"><?= e((string) $item['moderation_note']) ?></p>
              </div>
            </div>

            <details class="mb-2">
              <summary class="small">Read the listing text</summary>
              <p class="small" style="white-space:pre-line;"><?= e((string) $item['description']) ?></p>
              <?php if (!empty($item['defects'])): ?>
                <p class="small"><strong>Defects:</strong> <?= e((string) $item['defects']) ?></p>
              <?php endif; ?>
            </details>

            <form method="post" action="<?= url('/admin/moderation/listings/' . (int) $item['listing_id']) ?>"
                  class="review-actions">
              <?= csrf_field() ?>
              <input type="text" name="note" maxlength="300"
                     placeholder="Note to the owner (needed to reject)">
              <button type="submit" name="decision" value="approve" class="btn btn-sm">Approve</button>
              <button type="submit" name="decision" value="reject" class="btn btn-danger btn-sm"
                      data-confirm="Reject this listing? The owner will see your note.">Reject</button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

    <?php else: ?>

      <?php if (empty($flags)): ?>
        <div class="empty">
          <div class="icon">✅</div>
          <h3>No member flags</h3>
          <p>Nobody shows a pattern of suspicious activity right now.</p>
        </div>
      <?php else: ?>
        <div class="table-wrap table-admin">
          <table>
            <thead>
              <tr><th>Member</th><th>Pattern</th><th>Raised</th><th>Decision</th></tr>
            </thead>
            <tbody>
              <?php foreach ($flags as $flag): ?>
                <tr>
                  <td>
                    <a href="<?= url('/users/' . (int) $flag['user_id']) ?>"><strong><?= e($flag['user_name']) ?></strong></a>
                    <div class="small muted"><?= e($flag['user_email']) ?></div>
                    <?php if ($flag['user_status'] === 'suspended'): ?>
                      <span class="badge badge-rejected">Deactivated</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <strong class="small"><?= e(UserFlag::label((string) $flag['reason'])) ?></strong>
                    <div class="small muted"><?= e($flag['detail']) ?></div>
                    <div class="small mt-1">
                      <a href="<?= url('/admin/users/' . (int) $flag['user_id']) ?>">Complaints and account</a> ·
                      <a href="<?= url('/users/' . (int) $flag['user_id']) ?>">Profile and reviews</a>
                    </div>
                  </td>
                  <td class="small muted nowrap"><?= e(time_ago((string) $flag['created_at'])) ?></td>
                  <td>
                    <form method="post" action="<?= url('/admin/moderation/flags/' . (int) $flag['flag_id']) ?>"
                          class="review-actions review-actions-stack">
                      <?= csrf_field() ?>
                      <input type="text" name="note" maxlength="500" placeholder="Note (optional)">
                      <div class="flex gap-sm">
                        <button type="submit" name="decision" value="clear" class="btn btn-secondary btn-sm">Clear</button>
                        <a class="btn btn-secondary btn-sm" href="<?= url('/admin/users/' . (int) $flag['user_id']) ?>">Review member</a>
                      </div>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>

      <div class="card mt-3">
        <div class="card-head"><h2>What is watched for</h2></div>
        <ul class="small mb-0">
          <li>Reported by <?= UserFlag::REPORTS_COUNT ?> or more different members within <?= UserFlag::REPORTS_DAYS ?> days</li>
          <li><?= UserFlag::FLAGGED_COUNT ?> or more listings caught by the content filter within <?= UserFlag::FLAGGED_DAYS ?> days</li>
          <li><?= UserFlag::BURST_COUNT ?> or more listings posted within <?= UserFlag::BURST_HOURS ?> hours</li>
          <li><?= UserFlag::OVERDUE_COUNT ?> or more rentals or loans overdue within <?= UserFlag::OVERDUE_DAYS ?> days</li>
          <li><?= UserFlag::LOW_RATING_COUNT ?> or more reviews of 1–2 stars within <?= UserFlag::LOW_RATING_DAYS ?> days</li>
          <li>A listing reported by <?= UserFlag::LISTING_REPORTS_TO_HOLD ?> different members is held automatically</li>
        </ul>
      </div>

      <?php if (!empty($resolved)): ?>
        <div class="card mt-3">
          <div class="card-head"><h2>Recently cleared</h2></div>
          <ul class="small mb-0">
            <?php foreach (array_slice($resolved, 0, 10) as $flag): ?>
              <li>
                <strong><?= e($flag['user_name']) ?></strong> — <?= e(UserFlag::label((string) $flag['reason'])) ?>
                <span class="muted">· <?= e((string) $flag['admin_note']) ?> · <?= e(time_ago((string) $flag['resolved_at'])) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

    <?php endif; ?>
  </div>
</div>
