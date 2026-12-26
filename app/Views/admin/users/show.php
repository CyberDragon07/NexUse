<?php
/**
 * NexUse — one account, as an administrator sees it.
 *
 * MVC layer: View. Member 4 · Read one, Deactivate, Lift.
 *
 * Read-only: administrators do not change a member's details or delete the
 * account. The one action here is a temporary deactivation, tied to a
 * complaint that concerns the member.
 *
 * @var array<string, mixed>       $target
 * @var bool                       $isSelf
 * @var array<string, string>      $errors
 * @var array<string, mixed>|null  $current
 * @var list<array<string, mixed>> $history
 * @var list<array<string, mixed>> $complaints
 * @var int|null                   $preselect
 * @var array{average: float|null, count: int} $rating
 * @var array<string, int>         $activity
 * @var string                     $adminNav
 */

use App\Core\View;
use App\Models\AccountSuspension;

$id        = (int) $target['user_id'];
$suspended = $target['status'] === 'suspended';
$usable    = array_values(array_filter(
    $complaints,
    static fn(array $c): bool => in_array($c['status'], AccountSuspension::SUPPORTING_STATUSES, true)
));
$chosen    = (int) old('complaint_id', (string) ($preselect ?? ''));
$when      = static fn(?string $at): string => $at ? date('j M Y, g:i a', (int) strtotime($at)) : '—';
?>

<nav class="breadcrumb">
  <a href="<?= url('/admin') ?>">Admin</a> ›
  <a href="<?= url('/admin/users') ?>">Users</a> ›
  <span><?= e($target['name']) ?></span>
</nav>

<div class="split">
  <?php View::partial('partials.admin_nav', ['adminNav' => $adminNav]); ?>

  <div class="admin-form">

<div class="card mb-2">
  <div class="card-head">
    <div class="flex gap-sm">
      <?= avatar($target, 'avatar-sm') ?>
      <h1 style="font-size:20px;margin:0;"><?= e($target['name']) ?></h1>
    </div>
    <span class="badge badge-<?= e($target['status']) ?>"><?= $suspended ? 'Deactivated' : 'Active' ?></span>
  </div>

  <ul class="spec-list mb-2">
    <li><span class="k">Email</span><span class="v"><?= e($target['email']) ?><?= is_verified($target) ? ' · verified' : ' · not verified' ?></span></li>
    <li><span class="k">Phone</span><span class="v"><?= e((string) ($target['phone'] ?: '—')) ?></span></li>
    <li><span class="k">City</span><span class="v"><?= e((string) ($target['city'] ?: '—')) ?></span></li>
    <li><span class="k">Role</span><span class="v"><?= e(ucfirst((string) $target['role'])) ?></span></li>
    <li><span class="k">Joined</span><span class="v"><?= e(short_date((string) $target['created_at'])) ?></span></li>
    <li><span class="k">Listings</span><span class="v"><?= (int) $activity['listings'] ?></span></li>
    <li><span class="k">Requests involved in</span><span class="v"><?= (int) $activity['requests'] ?></span></li>
    <li>
      <span class="k">Rating</span>
      <span class="v"><?= $rating['average'] !== null ? e((string) $rating['average']) . ' ★ from ' . (int) $rating['count'] . ' review' . ($rating['count'] === 1 ? '' : 's') : 'No reviews yet' ?></span>
    </li>
  </ul>

  <p class="small muted mb-0">
    Account details belong to the member and are changed from their own profile.
    <?php if (!$suspended && $target['role'] === 'member'): ?>
      <a href="<?= url('/users/' . $id) ?>">View public profile</a>
    <?php endif; ?>
  </p>
</div>

<div class="card mb-2">
  <div class="card-head"><h2>Complaints about this member</h2></div>

  <?php if (empty($complaints)): ?>
    <p class="muted mb-0">None. An account can only be deactivated when a complaint concerns the member.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>Complaint</th><th>Filed by</th><th>Status</th><th>Filed</th></tr></thead>
        <tbody>
          <?php foreach ($complaints as $c): ?>
            <tr>
              <td>
                <a class="primary" href="<?= url('/admin/complaints/' . (int) $c['complaint_id']) ?>">#<?= (int) $c['complaint_id'] ?> <?= e($c['subject']) ?></a>
                <?php if (!empty($c['listing_title'])): ?><span class="sub">About “<?= e($c['listing_title']) ?>”</span><?php endif; ?>
              </td>
              <td><?= e($c['complainant_name']) ?></td>
              <td><span class="badge badge-<?= e($c['status']) ?>"><?= e(ucfirst((string) $c['status'])) ?></span></td>
              <td class="small muted nowrap"><?= e(short_date((string) $c['created_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($isSelf || $target['role'] === 'admin'): ?>
  <div class="alert alert-info mb-2">
    <span>
      <?= $isSelf ? 'This is your own account.' : 'This is an administrator account.' ?>
      Administrators cannot deactivate, change or delete another administrator's account,
      and cannot close their own.
    </span>
  </div>
<?php elseif ($suspended): ?>
  <div class="card mb-2">
    <div class="card-head"><h2>Deactivated</h2></div>

    <?php if ($current !== null): ?>
      <ul class="spec-list mb-2">
        <li><span class="k">Since</span><span class="v"><?= e($when($current['starts_at'])) ?></span></li>
        <li><span class="k">Ends</span><span class="v"><?= $current['ends_at'] ? e($when($current['ends_at'])) . ' (automatically)' : 'When an administrator lifts it' ?></span></li>
        <li><span class="k">Reason</span><span class="v"><?= e($current['reason']) ?></span></li>
        <li><span class="k">Complaint</span><span class="v"><?= $current['complaint_subject'] ? e($current['complaint_subject']) : '—' ?></span></li>
        <li><span class="k">By</span><span class="v"><?= e((string) ($current['admin_name'] ?? '—')) ?></span></li>
      </ul>
    <?php endif; ?>

    <form method="post" action="<?= url('/admin/users/' . $id . '/reactivate') ?>"
          data-confirm="Make <?= e($target['name']) ?>'s account active again now?">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="note">Note <span class="optional">(optional, kept in the history)</span></label>
        <input type="text" id="note" name="note" maxlength="500" placeholder="Why it is being lifted early">
      </div>
      <button type="submit" class="btn">Reactivate now</button>
    </form>
  </div>
<?php else: ?>
  <div class="card mb-2">
    <div class="card-head"><h2>Deactivate temporarily</h2></div>

    <p class="small muted mb-2">
      Nothing is deleted. While deactivated, <?= e($target['name']) ?> cannot sign in, their listings
      are hidden, nobody can send them requests or messages, and their pending requests are closed
      (the other members are told). Accepted requests stay. They are emailed the reason, and the
      account comes back by itself at the end.
    </p>

    <?php if (empty($usable)): ?>
      <p class="mb-0"><strong>Not available.</strong> There is no open, reviewing or resolved complaint about this member.</p>
    <?php else: ?>
      <form method="post" action="<?= url('/admin/users/' . $id . '/deactivate') ?>" novalidate
            data-confirm="Deactivate <?= e($target['name']) ?>'s account?">
        <?= csrf_field() ?>

        <div class="form-group">
          <label for="complaint_id">Complaint</label>
          <select id="complaint_id" name="complaint_id" class="<?= isset($errors['complaint_id']) ? 'has-error' : '' ?>">
            <option value="">Choose…</option>
            <?php foreach ($usable as $c): ?>
              <option value="<?= (int) $c['complaint_id'] ?>" <?= $chosen === (int) $c['complaint_id'] ? 'selected' : '' ?>>
                #<?= (int) $c['complaint_id'] ?> <?= e($c['subject']) ?> (<?= e($c['status']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($errors['complaint_id'])): ?><p class="field-error"><?= e($errors['complaint_id']) ?></p><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="days">For how long</label>
          <select id="days" name="days" class="<?= isset($errors['days']) ? 'has-error' : '' ?>">
            <?php foreach (AccountSuspension::DURATIONS as $d => $label): ?>
              <option value="<?= (int) $d ?>" <?= (string) old('days', '7') === (string) $d ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (isset($errors['days'])): ?><p class="field-error"><?= e($errors['days']) ?></p><?php endif; ?>
        </div>

        <div class="form-group">
          <label for="reason">Reason <span class="optional">(sent to the member)</span></label>
          <textarea id="reason" name="reason" maxlength="500" style="min-height:80px;"
                    class="<?= isset($errors['reason']) ? 'has-error' : '' ?>"><?= e((string) old('reason')) ?></textarea>
          <?php if (isset($errors['reason'])): ?><p class="field-error"><?= e($errors['reason']) ?></p><?php endif; ?>
        </div>

        <button type="submit" class="btn btn-danger">Deactivate account</button>
      </form>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if (!empty($history)): ?>
  <div class="card">
    <div class="card-head"><h2>Deactivation history</h2></div>
    <div class="table-wrap">
      <table>
        <thead><tr><th>From</th><th>To</th><th>Reason</th><th>Ended</th></tr></thead>
        <tbody>
          <?php foreach ($history as $h): ?>
            <tr>
              <td class="small nowrap"><?= e($when($h['starts_at'])) ?><span class="sub">by <?= e((string) ($h['admin_name'] ?? '—')) ?></span></td>
              <td class="small nowrap"><?= $h['ends_at'] ? e($when($h['ends_at'])) : 'Until lifted' ?></td>
              <td class="small"><?= e($h['reason']) ?><?php if ($h['complaint_subject']): ?><span class="sub">Complaint: <?= e($h['complaint_subject']) ?></span><?php endif; ?></td>
              <td class="small">
                <?php if ($h['lifted_at'] === null): ?>
                  <span class="badge badge-suspended">In force</span>
                <?php else: ?>
                  <?= e($when($h['lifted_at'])) ?>
                  <span class="sub"><?= $h['lifted_by_name'] ? 'Lifted by ' . e($h['lifted_by_name']) : 'Ended on schedule' ?><?= $h['lift_note'] ? ' · ' . e($h['lift_note']) : '' ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

  </div>
</div>
