<?php
/**
 * NexUse — admin side navigation.
 *
 * MVC layer: View partial. Member 4.
 *
 * The admin console's sidebar: the admin pages with icons and the counts that
 * need someone, the public site, and who is signed in. On a wide screen it
 * runs down the left of every admin page (app.css §39); on a phone it becomes
 * a strip of links across the top.
 *
 * @var string $adminNav Key of the current admin page.
 */

$openComplaints = App\Models\Complaint::openCount();
$waiting        = App\Models\Listing::moderationCount() + App\Models\UserFlag::openCount();

$items = [
    'dashboard'  => ['Dashboard',    '/admin',            'dashboard', 0],
    'users'      => ['Users',        '/admin/users',      'users',     0],
    'categories' => ['Categories',   '/admin/categories', 'tags',      0],
    'complaints' => ['Complaints',   '/admin/complaints', 'alert',     $openComplaints],
    'moderation' => ['Review queue', '/admin/moderation', 'check',     $waiting],
    'broadcast'  => ['Broadcast',    '/admin/broadcast',  'megaphone', 0],
    'tasks'      => ['Automation',   '/admin/tasks',      'zap',       0],
];

$me = auth_user();
$initials = '';
foreach (array_slice(preg_split('/\s+/', trim((string) ($me['name'] ?? ''))) ?: [], 0, 2) as $part) {
    $initials .= mb_strtoupper(mb_substr($part, 0, 1));
}
?>
<aside class="side-nav adm-side" aria-label="Administration">
  <div class="adm-side-brand">
    <span class="adm-wordmark">Nex<span>Use</span></span>
    <span class="adm-tag">Admin</span>
  </div>

  <nav class="adm-side-nav">
    <div class="adm-side-group">
      <div class="side-head">Administration</div>
      <?php foreach ($items as $key => [$label, $path, $icon, $count]): ?>
        <?php $active = ($adminNav ?? '') === $key; ?>
        <a href="<?= url($path) ?>" class="<?= $active ? 'active' : '' ?>"<?= $active ? ' aria-current="page"' : '' ?>>
          <?= admin_icon($icon) ?>
          <span class="adm-side-label"><?= e($label) ?></span>
          <?php if ($count > 0): ?>
            <span class="nav-count adm-count<?= $key === 'complaints' ? ' adm-count-amber' : '' ?>"><?= (int) $count ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <div class="adm-side-group">
      <div class="side-head">Public site</div>
      <a href="<?= url('/browse') ?>">
        <?= admin_icon('compass') ?><span class="adm-side-label">Browse listings</span><?= admin_icon('external', 'adm-icon adm-ext') ?>
      </a>
      <a href="<?= url('/') ?>">
        <?= admin_icon('home') ?><span class="adm-side-label">Home page</span><?= admin_icon('external', 'adm-icon adm-ext') ?>
      </a>
    </div>
  </nav>

  <?php if ($me !== null): ?>
    <a class="adm-me" href="<?= url('/profile') ?>" title="Your profile">
      <span class="adm-me-avatar"><?= e($initials ?: 'A') ?></span>
      <span class="adm-me-text">
        <strong><?= e($me['name']) ?></strong>
        <span><?= e($me['email']) ?></span>
      </span>
      <?= admin_icon('chevrons', 'adm-icon adm-me-icon') ?>
    </a>
  <?php endif; ?>
</aside>
