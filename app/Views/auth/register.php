<?php
/**
 * NexUse — create account form.
 *
 * MVC layer: View. Criterion 1.
 *
 * @var array<string, string> $errors
 */

use App\Core\View;
?>

<div class="auth-split auth-form-right">

<div class="auth-form">

<div class="auth-intro">
  <h1>Let's get you started</h1>
  <p>One account covers everything — selling, renting, borrowing and donating.</p>
</div>

<div class="card">

  <?php if (isset($errors['form'])): ?>
    <div class="alert alert-error"><span><?= e($errors['form']) ?></span></div>
  <?php endif; ?>

  <form method="post" action="<?= url('/register') ?>" novalidate>
    <?= csrf_field() ?>

    <div class="form-group field-icon icon-name">
      <label for="name">Full name</label>
      <input type="text" id="name" name="name" value="<?= e(old('name')) ?>"
             class="<?= isset($errors['name']) ? 'has-error' : '' ?>"
             autocomplete="name" required>
      <?php if (isset($errors['name'])): ?>
        <p class="field-error"><?= e($errors['name']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-group field-icon icon-mail">
      <label for="email">Email address</label>
      <input type="email" id="email" name="email" value="<?= e(old('email')) ?>"
             class="<?= isset($errors['email']) ? 'has-error' : '' ?>"
             autocomplete="email" required>
      <?php if (isset($errors['email'])): ?>
        <p class="field-error"><?= e($errors['email']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-row">
      <div class="form-group field-icon icon-phone">
        <label for="phone">Phone <span class="optional">(optional)</span></label>
        <input type="tel" id="phone" name="phone" value="<?= e(old('phone')) ?>"
               class="<?= isset($errors['phone']) ? 'has-error' : '' ?>"
               inputmode="numeric" data-digits maxlength="16"
               pattern="\+?[0-9]{7,15}"
               title="Digits only, 7 to 15 of them. A leading + is allowed."
               autocomplete="tel">
        <?php if (isset($errors['phone'])): ?>
          <p class="field-error"><?= e($errors['phone']) ?></p>
        <?php endif; ?>
      </div>

      <div class="form-group field-icon icon-city">
        <label for="city">City <span class="optional">(optional)</span></label>
        <input type="text" id="city" name="city" value="<?= e(old('city')) ?>"
               autocomplete="address-level2">
      </div>
    </div>

    <div class="form-group field-icon icon-lock">
      <label for="password">Password</label>
      <input type="password" id="password" name="password"
             class="<?= isset($errors['password']) ? 'has-error' : '' ?>"
             minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password" required>
      <?php if (isset($errors['password'])): ?>
        <p class="field-error"><?= e($errors['password']) ?></p>
      <?php else: ?>
        <p class="field-hint">At least <?= PASSWORD_MIN ?> characters.</p>
      <?php endif; ?>
    </div>

    <div class="form-group field-icon icon-lock">
      <label for="password_confirm">Confirm password</label>
      <input type="password" id="password_confirm" name="password_confirm"
             class="<?= isset($errors['password_confirm']) ? 'has-error' : '' ?>"
             minlength="<?= PASSWORD_MIN ?>" autocomplete="new-password" required>
      <?php if (isset($errors['password_confirm'])): ?>
        <p class="field-error"><?= e($errors['password_confirm']) ?></p>
      <?php endif; ?>
    </div>

    <div class="form-actions">
      <button type="submit" class="btn btn-block">Create account</button>
    </div>
  </form>

  <p class="center small muted mt-2 mb-0">
    Already have an account? <a href="<?= url('/login') ?>">Sign in</a>
  </p>
</div>
</div>

<?php View::partial('partials.auth_art'); ?>

</div>
