<?php
/**
 * NexUse — admin side navigation.
 *
 * MVC layer: View partial. Member 4.
 *
 * @var string $adminNav Key of the current admin page.
 */

$items = [
    'dashboard'  => ['Dashboard',  '/admin'],
    'users'      => ['Users',      '/admin/users'],
    'categories' => ['Categories', '/admin/categories'],
    'complaints' => ['Complaints', '/admin/complaints'],
    'moderation' => ['Review queue', '/admin/moderation'],
    'broadcast'  => ['Broadcast',  '/admin/broadcast'],
    'tasks'      => ['Automation', '/admin/tasks'],
];
?>
<nav class="side-nav">
  <div class="side-head">Administration</div>
  <?php foreach ($items as $key => [$label, $path]): ?>
    <a href="<?= url($path) ?>" class="<?= ($adminNav ?? '') === $key ? 'active' : '' ?>">
      <?= e($label) ?>
      <?php if ($key === 'moderation'): ?>
        <?php $waiting = App\Models\Listing::moderationCount() + App\Models\UserFlag::openCount(); ?>
        <?php if ($waiting > 0): ?><span class="nav-count"><?= $waiting ?></span><?php endif; ?>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
  <div class="side-head" style="margin-top:8px;">Public site</div>
  <a href="<?= url('/browse') ?>">Browse listings</a>
  <a href="<?= url('/') ?>">Home page</a>
</nav>
