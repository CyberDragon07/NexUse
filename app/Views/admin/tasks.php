<?php
/**
 * NexUse — the automation log.
 *
 * MVC layer: View. Member 4.
 *
 * @var list<array<string, mixed>>        $runs
 * @var list<array<string, mixed>>        $actions
 * @var array<string, mixed>              $totals
 * @var list<array{0: string, 1: string}> $rules
 * @var string                            $adminNav
 */

use App\Core\View;

$taskLabels = [
    'rental_reminders' => 'Reminder',
    'overdue_rentals'  => 'Overdue',
    'escalate_overdue' => 'Escalation',
    'expire_requests'  => 'Expiry',
    'stale_listings'   => 'Stale listing',
    'trust_scores'     => 'Trust scores',
    'suspicious_activity' => 'Suspicious activity',
    'pending_reminders'   => 'Pending reminder',
    'email_outbox'        => 'Email',
    'end_deactivation'    => 'Reactivation',
];
?>

<div class="page-head">
  <div>
    <h1>Automation</h1>
    <p class="subtitle">What NexUse did without being asked.</p>
  </div>

  <form method="post" action="<?= url('/admin/tasks/run') ?>">
    <?= csrf_field() ?>
    <button type="submit" class="btn">Run the tasks now</button>
  </form>
</div>

<div class="split">
  <?php View::partial('partials.admin_nav', ['adminNav' => $adminNav]); ?>

  <div>
    <div class="stat-grid">
      <div class="stat accent-blue">
        <div class="label">Runs</div>
        <div class="value"><?= number_format((int) $totals['runs']) ?></div>
        <div class="foot">on the clock and on demand</div>
      </div>
      <div class="stat accent-green">
        <div class="label">Actions taken</div>
        <div class="value"><?= number_format((int) $totals['actions']) ?></div>
        <div class="foot">none of them clicked by a person</div>
      </div>
      <div class="stat accent-violet">
        <div class="label">Last run</div>
        <div class="value" style="font-size:18px;">
          <?= $totals['last'] !== null ? e(time_ago((string) $totals['last'])) : 'never' ?>
        </div>
        <div class="foot">hourly, through cron.php</div>
      </div>
    </div>

    <div class="card mb-2">
      <div class="card-head"><h2>What it did</h2></div>

      <?php if (empty($actions)): ?>
        <p class="muted mb-0">Nothing yet. Press <em>Run the tasks now</em> to see it work.</p>
      <?php else: ?>
        <div class="table-wrap table-admin">
          <table>
            <thead>
              <tr><th>When</th><th>Task</th><th>What it did</th><th class="num">Run</th></tr>
            </thead>
            <tbody>
              <?php foreach ($actions as $action): ?>
                <tr>
                  <td class="small muted nowrap"><?= e(time_ago((string) $action['created_at'])) ?></td>
                  <td class="nowrap">
                    <span class="badge badge-<?= e($action['task'] === 'escalate_overdue' ? 'rejected' : ($action['task'] === 'overdue_rentals' ? 'pending' : 'accepted')) ?>">
                      <?= e($taskLabels[$action['task']] ?? $action['task']) ?>
                    </span>
                  </td>
                  <td>
                    <?php if ($action['subject'] === 'request' && $action['subject_id'] !== null): ?>
                      <a href="<?= url('/requests/' . (int) $action['subject_id']) ?>"><?= e($action['note']) ?></a>
                    <?php elseif ($action['subject'] === 'listing' && $action['subject_id'] !== null): ?>
                      <a href="<?= url('/listings/' . (int) $action['subject_id']) ?>"><?= e($action['note']) ?></a>
                    <?php else: ?>
                      <?= e($action['note']) ?>
                    <?php endif; ?>
                  </td>
                  <td class="num small muted">#<?= (int) $action['run_id'] ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="grid grid-2">
      <div class="card">
        <div class="card-head"><h2>Recent runs</h2></div>

        <?php if (empty($runs)): ?>
          <p class="muted mb-0">No runs yet.</p>
        <?php else: ?>
          <div class="table-wrap table-admin">
            <table>
              <thead>
                <tr><th>Started</th><th>By</th><th class="num">Actions</th><th>Summary</th></tr>
              </thead>
              <tbody>
                <?php foreach ($runs as $run): ?>
                  <tr>
                    <td class="small nowrap"><?= e(short_date((string) $run['started_at'])) ?>
                      <span class="muted"><?= e(date('g:i a', strtotime((string) $run['started_at']))) ?></span>
                    </td>
                    <td class="small muted"><?= e($run['trigger_by']) ?></td>
                    <td class="num"><?= (int) $run['actions'] ?></td>
                    <td class="small muted"><?= e((string) ($run['summary'] ?? '—')) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="card">
        <div class="card-head"><h2>The rules it follows</h2></div>
        <table>
          <tbody>
            <?php foreach ($rules as [$what, $when]): ?>
              <tr>
                <td><strong><?= e($what) ?></strong></td>
                <td class="small muted"><?= e($when) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p class="small muted mt-2 mb-0">
          Set in <code>App\Core\TaskRunner</code>. The scheduler runs hourly through
          <code>cron.php</code>; every run and every action is recorded above.
        </p>
      </div>
    </div>
  </div>
</div>
