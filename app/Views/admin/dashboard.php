<?php
/**
 * NexUse — admin dashboard.
 *
 * MVC layer: View. Member 4.
 *
 * A toolbar, the alert for complaints, four figure cards, two charts drawn in
 * CSS, and the newest listings, requests and open complaints as tabs. Styled
 * in app.css §39; the tabs and their filter are app.js initAdminTabs().
 *
 * @var array<string, int>         $stats
 * @var array<string, int>         $listingTypes, $requestStatus
 * @var float|null                 $averageRating
 * @var list<array<string, mixed>> $latestListings, $latestRequests, $openComplaints
 * @var int                        $memberCount, $adminCount
 * @var string                     $adminNav
 */

use App\Core\View;

$typeTotal = array_sum($listingTypes);
$typeMax   = max(1, ...array_values($listingTypes ?: [0]));

/* The bars, in the site's type colours. */
$typeBars = [
    'donate' => 'green',
    'sell'   => 'blue',
    'rent'   => 'amber',
    'share'  => 'violet',
];

$statusBars = [
    'pending'   => ['Pending',   'amber'],
    'accepted'  => ['Accepted',  'green'],
    'completed' => ['Completed', 'blue'],
    'rejected'  => ['Declined',  'red'],
    'withdrawn' => ['Withdrawn', 'slate'],
    'cancelled' => ['Cancelled', 'slate'],
    'expired'   => ['Expired',   'light'],
];
$statusMax = max(1, ...array_map(static fn (string $s): int => (int) ($requestStatus[$s] ?? 0), array_keys($statusBars)));
/* A round top for the scale: 1, 2, 5 or 10 times a power of ten. */
$scaleTop = 1;
foreach ([1, 2, 5, 10] as $step) {
    $magnitude = 10 ** max(0, (int) floor(log10($statusMax)));
    if ($step * $magnitude >= $statusMax) { $scaleTop = $step * $magnitude; break; }
}

$openRequests  = (int) ($requestStatus['pending'] ?? 0) + (int) ($requestStatus['accepted'] ?? 0);
$availablePct  = $stats['listings'] > 0 ? (int) round($stats['available'] / $stats['listings'] * 100) : 0;
$complaintRows = count($openComplaints);
?>

<div class="split">
  <?php View::partial('partials.admin_nav', ['adminNav' => $adminNav]); ?>

  <div class="adm-main">

    <?php /* The toolbar: find a member, tell everyone something, or post. */ ?>
    <div class="adm-toolbar">
      <form class="adm-search" method="get" action="<?= url('/admin/users') ?>" role="search">
        <?= admin_icon('search') ?>
        <label class="sr-only" for="adm-q">Search users</label>
        <input type="search" id="adm-q" name="q" placeholder="Search users by name or email…">
      </form>
      <div class="adm-toolbar-actions">
        <a class="adm-btn adm-btn-light" href="<?= url('/admin/broadcast') ?>" data-modal-open="adm-broadcast">
          <?= admin_icon('send') ?><span>Send a notification</span>
        </a>
        <a class="adm-btn adm-btn-blue" href="<?= url('/listings/create') ?>">
          <?= admin_icon('plus') ?><span>Post an item</span>
        </a>
      </div>
    </div>

    <div class="adm-title">
      <div>
        <h1>Admin dashboard</h1>
        <p>Everything happening on NexUse at a glance.</p>
      </div>
      <p class="adm-asof"><span class="adm-live" aria-hidden="true"></span>Figures as of <?= e(date('j M Y, g.i a')) ?></p>
    </div>

    <?php if ($stats['complaints'] > 0): ?>
      <div class="adm-alert" role="status">
        <span class="adm-alert-icon"><?= admin_icon('warning') ?></span>
        <p>
          <strong><?= (int) $stats['complaints'] ?></strong>
          complaint<?= $stats['complaints'] === 1 ? ' needs' : 's need' ?> attention from the moderation team.
        </p>
        <a class="adm-btn adm-btn-amber" href="<?= url('/admin/complaints') ?>">Review now <?= admin_icon('arrow') ?></a>
      </div>
    <?php endif; ?>

    <?php /* ------------------------------------------------ the figures -- */ ?>
    <section class="adm-kpis" aria-label="Figures">
      <div class="adm-kpi">
        <div class="adm-kpi-head"><span>Users</span><span class="adm-kpi-icon adm-c-blue"><?= admin_icon('users') ?></span></div>
        <div class="adm-kpi-value">
          <strong><?= number_format($stats['users']) ?></strong>
          <span class="adm-chip adm-chip-green"><?= admin_icon('up') ?><?= (int) $stats['members'] ?> members</span>
        </div>
        <p><?= $stats['suspended'] > 0 ? (int) $stats['suspended'] . ' deactivated for now' : 'Every account is active' ?></p>
      </div>

      <div class="adm-kpi">
        <div class="adm-kpi-head"><span>Listings</span><span class="adm-kpi-icon adm-c-green"><?= admin_icon('package') ?></span></div>
        <div class="adm-kpi-value">
          <strong><?= number_format($stats['listings']) ?></strong>
          <span class="adm-chip adm-chip-green"><?= $availablePct ?>% available</span>
        </div>
        <p><?= (int) $stats['available'] ?> available right now</p>
      </div>

      <div class="adm-kpi">
        <div class="adm-kpi-head"><span>Requests</span><span class="adm-kpi-icon adm-c-violet"><?= admin_icon('swap') ?></span></div>
        <div class="adm-kpi-value">
          <strong><?= number_format($stats['requests']) ?></strong>
          <span class="adm-chip adm-chip-blue"><?= (int) $stats['completed'] ?> completed</span>
        </div>
        <p><?= $openRequests ?> open — waiting or in progress</p>
      </div>

      <div class="adm-kpi">
        <div class="adm-kpi-head"><span>Reviews</span><span class="adm-kpi-icon adm-c-amber"><?= admin_icon('star') ?></span></div>
        <div class="adm-kpi-value">
          <strong><?= number_format($stats['reviews']) ?></strong>
          <?php if ($averageRating !== null): ?>
            <span class="adm-chip adm-chip-amber"><?= e((string) $averageRating) ?> / 5</span>
          <?php endif; ?>
        </div>
        <p><?= $averageRating !== null ? 'Average community rating' : 'No reviews yet' ?></p>
      </div>
    </section>

    <?php /* ------------------------------------------------- the charts -- */ ?>
    <section class="adm-charts">
      <div class="adm-card">
        <div class="adm-card-head">
          <div>
            <h2>Listings by type</h2>
            <p>How the items on NexUse are offered</p>
          </div>
          <span class="adm-pill"><?= number_format($typeTotal) ?> total</span>
        </div>
        <div class="adm-hbars">
          <?php foreach ($typeBars as $type => $colour): ?>
            <?php $count = (int) ($listingTypes[$type] ?? 0); ?>
            <div class="adm-hbar">
              <span class="adm-hbar-label"><?= e(listing_type_label($type)) ?></span>
              <span class="adm-hbar-track">
                <span class="adm-hbar-fill adm-bg-<?= $colour ?>" style="width:<?= round($count / $typeMax * 100, 1) ?>%"></span>
              </span>
              <span class="adm-hbar-value"><?= $count ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="adm-card">
        <div class="adm-card-head">
          <div>
            <h2>Requests by status</h2>
            <p>Where every member request has got to</p>
          </div>
          <span class="adm-pill">All time</span>
        </div>
        <div class="adm-vbars" style="--scale-top:<?= $scaleTop ?>;">
          <div class="adm-vbars-axis" aria-hidden="true">
            <span><?= $scaleTop ?></span><span><?= $scaleTop / 2 ?></span><span>0</span>
          </div>
          <div class="adm-vbars-plot">
            <?php foreach ($statusBars as $status => [$label, $colour]): ?>
              <?php $count = (int) ($requestStatus[$status] ?? 0); ?>
              <div class="adm-vbar" title="<?= e($label) ?>: <?= $count ?>">
                <span class="adm-vbar-col">
                  <span class="adm-vbar-fill adm-bg-<?= $colour ?>" style="height:<?= round($count / $scaleTop * 100, 1) ?>%">
                    <span class="adm-vbar-value"><?= $count ?></span>
                  </span>
                </span>
                <span class="adm-vbar-label"><?= e($label) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </section>

    <?php /* ------------------------------------- newest, as three tabs -- */ ?>
    <section id="activity" class="adm-card adm-tables" data-adm-tabs>
      <div class="adm-tables-head">
        <div class="adm-tabs" role="tablist" aria-label="Newest activity">
          <button type="button" class="adm-tab is-active" role="tab" aria-selected="true" aria-controls="tab-listings" data-tab="tab-listings">Newest listings</button>
          <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-requests" data-tab="tab-requests">Newest requests</button>
          <button type="button" class="adm-tab" role="tab" aria-selected="false" aria-controls="tab-complaints" data-tab="tab-complaints">
            Open complaints
            <?php if ($complaintRows > 0): ?><span class="adm-count adm-count-amber"><?= $complaintRows ?></span><?php endif; ?>
          </button>
        </div>
        <label class="adm-filter">
          <?= admin_icon('filter') ?>
          <span class="sr-only">Filter the rows</span>
          <input type="search" placeholder="Filter table rows…" data-adm-filter>
        </label>
      </div>

      <div class="adm-panel" id="tab-listings" role="tabpanel">
        <h2 class="adm-panel-title">Newest listings <a href="<?= url('/browse') ?>">Browse all →</a></h2>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead><tr><th>Item</th><th>Owner</th><th>Type</th><th>Status</th><th class="right">Posted</th></tr></thead>
            <tbody>
              <?php foreach ($latestListings as $l): ?>
                <tr>
                  <td><a href="<?= url('/listings/' . (int) $l['listing_id']) ?>" class="primary"><?= e($l['title']) ?></a></td>
                  <td><?= e($l['owner_name']) ?></td>
                  <td><span class="badge badge-<?= e($l['listing_type']) ?>"><?= e(listing_type_label((string) $l['listing_type'])) ?></span></td>
                  <td><span class="badge badge-<?= e($l['status']) ?>"><?= e(ucfirst((string) $l['status'])) ?></span></td>
                  <td class="right adm-when"><?= e(time_ago((string) $l['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($latestListings)): ?>
                <tr class="adm-none"><td colspan="5">No listings yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="adm-panel" id="tab-requests" role="tabpanel">
        <h2 class="adm-panel-title">Newest requests</h2>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead><tr><th>Item</th><th>From</th><th>To</th><th>Status</th><th class="right">Sent</th></tr></thead>
            <tbody>
              <?php foreach ($latestRequests as $r): ?>
                <tr>
                  <td class="primary"><?= e($r['listing_title']) ?></td>
                  <td><?= e($r['requester_name']) ?></td>
                  <td><?= e($r['owner_name']) ?></td>
                  <td><span class="badge badge-<?= e($r['status']) ?>">
                    <?= e($r['status'] === 'rejected' ? 'Declined' : ucfirst((string) $r['status'])) ?>
                  </span></td>
                  <td class="right adm-when"><?= e(time_ago((string) $r['created_at'])) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($latestRequests)): ?>
                <tr class="adm-none"><td colspan="5">No requests yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="adm-panel" id="tab-complaints" role="tabpanel">
        <h2 class="adm-panel-title">Open complaints <a href="<?= url('/admin/complaints') ?>">All complaints →</a></h2>
        <div class="adm-table-wrap">
          <table class="adm-table">
            <thead><tr><th>Subject</th><th>From</th><th>Against</th><th>Filed</th><th class="right">Action</th></tr></thead>
            <tbody>
              <?php foreach ($openComplaints as $c): ?>
                <tr>
                  <td class="primary"><?= e($c['subject']) ?></td>
                  <td><?= e($c['complainant_name']) ?></td>
                  <td><?= e($c['against_name'] ?? '—') ?></td>
                  <td class="adm-when"><?= e(time_ago((string) $c['created_at'])) ?></td>
                  <td class="right">
                    <a class="adm-review" href="<?= url('/admin/complaints/' . (int) $c['complaint_id']) ?>">Review</a>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (empty($openComplaints)): ?>
                <tr class="adm-none"><td colspan="5">No open complaints. Nothing needs you here.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="adm-empty" data-adm-empty hidden>
        <span><?= admin_icon('inbox') ?></span>
        <strong>No matching rows</strong>
        <p>Try a different word in the filter.</p>
      </div>
    </section>
  </div>
</div>

<?php /* Send a notification without leaving the dashboard. It posts to the
         same place as the Broadcast page, which still works on its own. */ ?>
<div class="modal" id="adm-broadcast" role="dialog" aria-modal="true" aria-labelledby="adm-broadcast-title">
  <a class="modal-backdrop" href="#" data-modal-close tabindex="-1" aria-hidden="true"></a>

  <div class="modal-panel adm-modal">
    <a class="modal-close" href="#" data-modal-close aria-label="Close">&times;</a>

    <div class="adm-modal-head">
      <span class="adm-kpi-icon adm-c-blue"><?= admin_icon('megaphone') ?></span>
      <div>
        <h2 id="adm-broadcast-title">Send a notification</h2>
        <p>It appears in the bell of everyone you choose.</p>
      </div>
    </div>

    <form method="post" action="<?= url('/admin/broadcast') ?>" novalidate>
      <?= csrf_field() ?>

      <div class="form-group">
        <label for="adm-audience">Who receives it?</label>
        <select id="adm-audience" name="audience">
          <option value="all">Everyone (<?= $memberCount + $adminCount ?> active accounts)</option>
          <option value="member">Members only (<?= $memberCount ?>)</option>
          <option value="admin">Administrators (<?= $adminCount ?>)</option>
        </select>
      </div>

      <div class="form-group">
        <label for="adm-title">Title</label>
        <input type="text" id="adm-title" name="title" maxlength="150" required
               placeholder="Scheduled maintenance this Sunday">
      </div>

      <div class="form-group">
        <label for="adm-message">Message <span class="optional">(optional)</span></label>
        <textarea id="adm-message" name="message" maxlength="500" rows="3"
                  placeholder="NexUse will be briefly unavailable on Sunday morning."></textarea>
        <p class="field-hint">Up to 500 characters. Nobody can reply to a broadcast.</p>
      </div>

      <div class="adm-modal-actions">
        <a class="adm-btn adm-btn-light" href="#" data-modal-close>Cancel</a>
        <button type="submit" class="adm-btn adm-btn-blue"><?= admin_icon('send') ?>Send notification</button>
      </div>
    </form>
  </div>
</div>
