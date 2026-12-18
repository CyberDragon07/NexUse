<?php
/**
 * NexUse — a member's transaction history.
 *
 * MVC layer: View partial. Member 3. Shown on both profile pages.
 *
 * Read from completed requests, so it updates itself the moment an exchange
 * is completed. Each row says what happened in the member's own terms (sold,
 * borrowed, lent…), with whom, and, for loans and rentals, whether the item
 * came back on time.
 *
 * @var list<array<string, mixed>> $history
 * @var int                        $userId  Whose history this is.
 * @var int                        $total   Completed exchanges in all.
 */

$verbs = [
    // request_type => [as the owner, as the requester]
    'buy'      => ['Sold',       'Bought'],
    'rent'     => ['Rented out', 'Rented'],
    'borrow'   => ['Lent',       'Borrowed'],
    'donation' => ['Donated',    'Received'],
];
?>
<?php if (empty($history)): ?>
  <p class="muted small mb-0">No completed exchanges yet.</p>
<?php else: ?>
  <div class="table-wrap">
    <table class="history-table">
      <thead>
        <tr><th>Exchange</th><th>With</th><th>Return</th><th>Rating</th><th>When</th></tr>
      </thead>
      <tbody>
        <?php foreach ($history as $row): ?>
          <?php
            $asOwner = (int) $row['owner_id'] === $userId;
            $verb    = $verbs[$row['request_type']][$asOwner ? 0 : 1] ?? 'Exchanged';
            $loan    = in_array($row['request_type'], ['rent', 'borrow'], true);
            $late    = $loan && !empty($row['return_date']) && !empty($row['actual_return_date'])
                       && $row['actual_return_date'] > $row['return_date'];
          ?>
          <tr>
            <td>
              <span class="small muted"><?= e($verb) ?></span>
              <a href="<?= url('/listings/' . (int) $row['listing_id']) ?>"><?= e(excerpt((string) $row['listing_title'], 40)) ?></a>
            </td>
            <td class="small"><a href="<?= url('/users/' . (int) $row['other_id']) ?>"><?= e($row['other_name']) ?></a></td>
            <td class="small nowrap">
              <?php if (!$loan): ?>
                <span class="muted">—</span>
              <?php elseif ($late): ?>
                <span class="trust-bad">Late</span>
              <?php elseif (!empty($row['actual_return_date'])): ?>
                <span class="history-ok">On time</span>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
              <?php if (!empty($row['return_condition']) && $row['return_condition'] !== 'as_given'): ?>
                <div class="muted"><?= e(return_condition_label((string) $row['return_condition'])) ?></div>
              <?php endif; ?>
            </td>
            <td class="small nowrap">
              <?php if ($row['rating_received'] !== null): ?>
                <span class="rating-stars"><?= e(stars((int) $row['rating_received'])) ?></span>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
            <td class="small muted nowrap"><?= e(short_date((string) $row['updated_at'])) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total > count($history)): ?>
    <p class="small muted mt-1 mb-0">The <?= count($history) ?> most recent of <?= (int) $total ?> completed exchanges.</p>
  <?php endif; ?>
<?php endif; ?>
