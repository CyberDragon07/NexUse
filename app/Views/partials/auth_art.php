<?php
/**
 * NexUse — the illustration panel beside the sign in and create account forms.
 *
 * MVC layer: View partial. The first slide carries "is-active" so the panel
 * shows something even with JavaScript switched off; app.js then moves to the
 * next one every five seconds.
 */

$slides = [
    [
        'file'  => 'img/auth/shopping-list.svg',
        'title' => 'Sell what you no longer use',
        'text'  => 'List it once and reach buyers across Sri Lanka.',
    ],
    [
        'file'  => 'img/auth/furniture-store.svg',
        'title' => 'Find what you need for less',
        'text'  => 'Furniture, tools and gear from people nearby.',
    ],
    [
        'file'  => 'img/auth/online-selling.svg',
        'title' => 'Give it to someone who needs it',
        'text'  => 'Books, clothes and school things get a second life.',
    ],
];
?>

<aside class="auth-art">
  <div class="auth-art-stage">
    <?php foreach ($slides as $i => $slide): ?>
      <figure class="auth-art-slide<?= $i === 0 ? ' is-active' : '' ?>">
        <img src="<?= asset($slide['file']) ?>" alt="" width="520" height="340">
        <figcaption>
          <strong><?= e($slide['title']) ?></strong>
          <span><?= e($slide['text']) ?></span>
        </figcaption>
      </figure>
    <?php endforeach; ?>
  </div>

  <div class="auth-art-dots" aria-hidden="true">
    <?php foreach ($slides as $i => $slide): ?>
      <span class="<?= $i === 0 ? 'is-active' : '' ?>"></span>
    <?php endforeach; ?>
  </div>
</aside>
