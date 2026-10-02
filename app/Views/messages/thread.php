<?php
/**
 * NexUse — one conversation.
 *
 * MVC layer: View. Member 2 · messaging.
 *
 * @var array<string, mixed>       $conversation
 * @var list<array<string, mixed>> $messages
 * @var int                        $me
 * @var string                     $otherName
 * @var int                        $otherId
 * @var int|null                   $editing   Message being corrected, from ?edit=
 */

use App\Models\Message;

$cid       = (int) $conversation['conversation_id'];
$listingId = (int) $conversation['listing_id'];
$isBuyer   = (int) $conversation['buyer_id'] === $me;
$type      = (string) $conversation['listing_type'];

$ownerWord = match ($type) {
    'rent'   => 'lender',
    'share'  => 'lender',
    'donate' => 'donor',
    default  => 'seller',
};
?>

<nav class="breadcrumb">
  <a href="<?= url('/messages') ?>">Messages</a> ›
  <span><?= e($otherName) ?></span>
</nav>

<?php /* The thread is one panel: a header bar, the messages, and the box you
         write in — the shape a messaging app has, rather than three cards. */ ?>
<div class="chat-panel">

  <header class="chat-header">
    <a class="chat-back" href="<?= url('/messages') ?>" aria-label="Back to messages">&#8592;</a>

    <?= avatar([
          'name'        => $otherName,
          'avatar_path' => $isBuyer ? ($conversation['owner_avatar'] ?? null)
                                    : ($conversation['buyer_avatar'] ?? null),
        ]) ?>

    <div class="chat-who">
      <a href="<?= url('/users/' . $otherId) ?>"><?= e($otherName) ?></a>
      <span><?= $isBuyer ? 'The ' . e($ownerWord) : 'Interested in your item' ?></span>
    </div>

    <a class="chat-item" href="<?= url('/listings/' . $listingId) ?>">
      <span class="badge badge-<?= e($type) ?>"><?= e(listing_type_label($type)) ?></span>
      <span class="chat-item-title"><?= e($conversation['listing_title']) ?></span>
      <?php if (in_array($type, ['sell', 'rent'], true)): ?>
        <span class="chat-item-price"><?= e(money($conversation['listing_price'])) ?><?= $type === 'rent' ? ' / day' : '' ?></span>
      <?php else: ?>
        <span class="chat-item-price free">Free</span>
      <?php endif; ?>
    </a>
  </header>

  <div class="chat" id="chat-scroll">
  <?php if (empty($messages)): ?>
    <div class="chat-empty">
      <p class="mb-0">
        No messages yet. Introduce yourself and ask what you need to know —
        when you could collect it, what condition it is in, anything the listing does
        not cover.
      </p>
    </div>
  <?php else: ?>
    <?php foreach ($messages as $i => $m): ?>
      <?php
      $mine = (int) $m['sender_id'] === $me;
      $day  = date('Y-m-d', strtotime((string) $m['created_at']));

      /* Consecutive messages from the same person on the same day are one
         group: they sit close together and only the last one carries a tail
         and a time, the way a messaging app stacks them. */
      $previous  = $messages[$i - 1] ?? null;
      $next      = $messages[$i + 1] ?? null;
      $sameAsPrev = $previous !== null
          && (int) $previous['sender_id'] === (int) $m['sender_id']
          && date('Y-m-d', strtotime((string) $previous['created_at'])) === $day;
      $sameAsNext = $next !== null
          && (int) $next['sender_id'] === (int) $m['sender_id']
          && date('Y-m-d', strtotime((string) $next['created_at'])) === $day;
      ?>

      <?php
      $mid       = (int) $m['message_id'];
      $withdrawn = $m['deleted_at'] !== null;
      $editable  = Message::canEdit($m, $me);
      $removable = Message::canDelete($m, $me);
      ?>

      <div class="bubble-row <?= $mine ? 'mine' : 'theirs' ?><?= $sameAsPrev ? ' grouped' : '' ?>">
        <div class="bubble<?= $withdrawn ? ' bubble-gone' : '' ?>">

          <?php if ($withdrawn): ?>
            <p class="bubble-withdrawn">
              <?= $mine ? 'You deleted this message.' : 'This message was deleted.' ?>
            </p>

          <?php elseif ($editing === $mid && $editable): ?>
            <?php /* The bubble becomes a form in place. */ ?>
            <form class="bubble-edit" method="post"
                  action="<?= url('/messages/message/' . $mid . '/edit') ?>">
              <?= csrf_field() ?>
              <label class="sr-only" for="edit-<?= $mid ?>">Edit your message</label>
              <textarea id="edit-<?= $mid ?>" name="body" rows="3"
                        maxlength="<?= Message::MAX_LENGTH ?>" required><?= e($m['body']) ?></textarea>
              <div class="bubble-edit-actions">
                <button type="submit" class="btn btn-sm">Save</button>
                <a class="btn btn-ghost btn-sm" href="<?= url('/messages/' . $cid) ?>">Cancel</a>
              </div>
            </form>

          <?php else: ?>
            <p><?= nl2br(e($m['body'])) ?></p>
          <?php endif; ?>

        </div>

        <?php /* The time sits under the bubble rather than inside it, with the
                 sender's own controls beside it while the rules still allow
                 them. A <div>, not a <p>: the delete control is a form, and a
                 form inside a paragraph makes the parser close the paragraph
                 early — which pushed the button out of its own container. */ ?>
        <div class="bubble-stamp">
          <?= e(chat_time((string) $m['created_at'])) ?>
          <?php if (!$withdrawn && $m['edited_at'] !== null): ?>
            <span class="bubble-edited">edited</span>
          <?php endif; ?>

          <?php if ($mine && !$withdrawn): ?>
            <?php /* One tick sent, two ticks read — the convention everybody
                     already knows, with the words behind it for a reader. */ ?>
            <span class="ticks<?= (int) $m['is_read'] === 1 ? ' seen' : '' ?>" aria-hidden="true">
              <?= (int) $m['is_read'] === 1 ? '&#10003;&#10003;' : '&#10003;' ?>
            </span>
            <span class="sr-only"><?= (int) $m['is_read'] === 1 ? 'Read' : 'Sent' ?></span>
          <?php endif; ?>

          <?php if (($editable || $removable) && $editing !== $mid): ?>
            <span class="bubble-tools">
              <?php if ($editable): ?>
                <a href="<?= url('/messages/' . $cid . '?edit=' . $mid) ?>">Edit</a>
              <?php endif; ?>

              <?php if ($removable): ?>
                <form method="post" action="<?= url('/messages/message/' . $mid . '/delete') ?>"
                      class="inline-form" data-confirm="Delete this message? The other person will see that a message was deleted.">
                  <?= csrf_field() ?>
                  <button type="submit">Delete</button>
                </form>
              <?php endif; ?>
            </span>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
    <?php endif; ?>
  </div>

  <form method="post" action="<?= url('/messages/' . $cid) ?>" class="chat-compose">
    <?= csrf_field() ?>
    <label class="sr-only" for="chat-body">Write a message</label>
    <textarea id="chat-body" name="body" rows="1" maxlength="<?= Message::MAX_LENGTH ?>"
              placeholder="Message <?= e(explode(' ', $otherName)[0]) ?>…" required></textarea>
    <button type="submit" class="chat-send" aria-label="Send">
      <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
        <path d="M3.4 20.4 21 12 3.4 3.6 3.4 10.1 15.6 12 3.4 13.9z"/>
      </svg>
    </button>
  </form>
</div>

<?php if ($isBuyer && $conversation['listing_status'] === 'available'): ?>
  <div class="card mt-2 center">
    <p class="small muted mb-2">Ready to go ahead? A message is not a request.</p>
    <a class="btn" href="<?= url('/requests/send/' . $listingId) ?>">Send a formal request</a>
  </div>
<?php endif; ?>
