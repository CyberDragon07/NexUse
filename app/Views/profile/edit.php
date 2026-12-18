<?php
/**
 * NexUse — edit profile.
 *
 * MVC layer: View. Member 3.
 *
 * @var array<string, mixed>  $user
 * @var array<string, string> $errors
 */

$field = static fn(string $name): string => (string) old($name, $user[$name] ?? '');
?>

<div class="card">
  <div class="card-head"><h1 style="font-size:20px;margin:0;">Edit your profile</h1></div>

  <?php /* enctype matters: without it the browser sends only the field names
           and the picture never arrives. */ ?>
  <form method="post" action="<?= url('/profile/edit') ?>" enctype="multipart/form-data" novalidate>
    <?= csrf_field() ?>

    <div class="form-group">
      <label>Profile picture</label>
      <div class="avatar-edit">
        <?= avatar($user, 'avatar-lg') ?>

        <div class="avatar-edit-controls">
          <input type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/gif,image/webp"
                 data-avatar-input>
          <p class="field-hint">JPG, PNG, GIF or WEBP, up to 2 MB. Square pictures look best.</p>

          <?php if (!empty($user['avatar_path'])): ?>
            <label class="checkbox-line">
              <input type="checkbox" name="remove_avatar" value="1">
              Remove my current picture and go back to initials
            </label>
          <?php endif; ?>
        </div>
      </div>
      <?php if (isset($errors['avatar'])): ?>
        <p class="field-error"><?= e($errors['avatar']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label for="name">Full name</label>
      <input type="text" id="name" name="name" value="<?= e($field('name')) ?>"
             class="<?= isset($errors['name']) ? 'has-error' : '' ?>" required>
      <?php if (isset($errors['name'])): ?>
        <p class="field-error"><?= e($errors['name']) ?></p>
      <?php endif; ?>
    </div>

    <?php /* Shown, but fixed: the address is what you sign in with and what
             every exchange is traced to. There is no name attribute, so nothing
             about it is submitted, and the controller ignores the field even if
             a request carries one. */ ?>
    <div class="form-group">
      <label for="email">Email address</label>
      <input type="email" id="email" value="<?= e($field('email')) ?>"
             readonly aria-describedby="email-fixed">
      <p class="field-hint" id="email-fixed">
        You sign in with this address, so it cannot be changed here. Ask an
        administrator through <a href="<?= url('/contact') ?>">contact us</a> if it has to change.
      </p>
    </div>

    <div class="form-row">
      <div class="form-group">
        <label for="phone">Phone <span class="optional">(optional)</span></label>
        <input type="tel" id="phone" name="phone" value="<?= e($field('phone')) ?>"
               class="<?= isset($errors['phone']) ? 'has-error' : '' ?>"
               inputmode="numeric" data-digits maxlength="16"
               pattern="\+?[0-9]{7,15}"
               title="Digits only, 7 to 15 of them. A leading + is allowed.">
        <?php if (isset($errors['phone'])): ?>
          <p class="field-error"><?= e($errors['phone']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group">
        <label for="city">City <span class="optional">(optional)</span></label>
        <input type="text" id="city" name="city" value="<?= e($field('city')) ?>">
      </div>
    </div>

    <div class="form-group">
      <label for="bio">About you <span class="optional">(optional)</span></label>
      <textarea id="bio" name="bio" style="min-height:90px;"
                class="<?= isset($errors['bio']) ? 'has-error' : '' ?>"
                placeholder="A line or two about what you tend to list or look for."><?= e($field('bio')) ?></textarea>
      <?php if (isset($errors['bio'])): ?>
        <p class="field-error"><?= e($errors['bio']) ?></p>
      <?php else: ?>
        <p class="field-hint">Shown on your public profile. Up to 500 characters.</p>
      <?php endif; ?>
    </div>

    <div class="form-group">
      <label class="check">
        <input type="checkbox" name="email_notifications" value="1"
               <?= (int) old('email_notifications', $user['email_notifications'] ?? 1) === 1 ? 'checked' : '' ?>>
        <span>Email me about requests, decisions, return reminders and new listings from people I follow</span>
      </label>
      <p class="field-hint">Everything still appears under Notifications here; this only stops the emails.</p>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn">Save changes</button>
      <a class="btn btn-ghost" href="<?= url('/profile') ?>">Cancel</a>
    </div>
  </form>
</div>
