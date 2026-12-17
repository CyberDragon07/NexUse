<?php
/**
 * NexUse — the scheduled task runner.
 *
 * MVC layer: Core. Member 4.
 *
 * This is the part of NexUse that acts without being clicked. Everything else
 * in the system happens because somebody submitted a form; these tasks happen
 * because the clock moved.
 *
 * It is deliberately a plain PHP class with no dependencies, driven from
 * public/../cron.php on a schedule, or from the administrator's "Run now"
 * button. Each run is recorded in task_runs, and every individual action in
 * task_actions, so what the machine did is auditable rather than invisible.
 *
 * Each task is written to be safe to run again: the state it changes is also
 * the state it checks, so running twice in the same hour does nothing twice.
 */

declare(strict_types=1);

namespace App\Core;

use App\Models\AccountSuspension;
use App\Models\Complaint;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\Notification;
use App\Models\Trust;
use App\Models\UserFlag;

final class TaskRunner
{
    /** How many days before the return date the first reminder goes out. */
    public const REMIND_BEFORE_DAYS = 1;

    /** How long after the return date before a rental is escalated to a dispute.
     *  One day — the grace period our survey respondents preferred. */
    public const GRACE_DAYS = 1;

    /** A pending request nobody answered expires after this many days. */
    public const REQUEST_EXPIRY_DAYS = 7;

    /** A request unanswered this many hours earns the owner one reminder. */
    public const PENDING_REMIND_HOURS = 48;

    /** A listing untouched for this long is queried with its owner. */
    public const STALE_LISTING_DAYS = 60;

    /** @var list<array{task: string, subject: string, subject_id: int|null, note: string}> */
    private array $actions = [];

    /**
     * Run every task and record what happened.
     *
     * @param  string $trigger schedule · manual · web
     * @return array{run_id: int, actions: int, summary: string, lines: list<string>}
     */
    public static function run(string $trigger = 'schedule'): array
    {
        $runner = new self();

        Database::run(
            'INSERT INTO task_runs (trigger_by, started_at) VALUES (?, NOW())',
            [in_array($trigger, ['schedule', 'manual', 'web'], true) ? $trigger : 'schedule']
        );

        $runId = Database::lastId();

        $runner->endSuspensions();
        $runner->remindBeforeDue();
        $runner->remindOnDueDay();
        $runner->markOverdue();
        $runner->escalateOverdue();
        $runner->remindPendingRequests();
        $runner->expireStaleRequests();
        $runner->queryStaleListings();
        $runner->refreshTrustScores();
        $runner->flagSuspiciousActivity();
        $runner->sendQueuedEmails();

        $lines = [];

        foreach ($runner->actions as $action) {
            Database::run(
                'INSERT INTO task_actions (run_id, task, subject, subject_id, note)
                 VALUES (?, ?, ?, ?, ?)',
                [$runId, $action['task'], $action['subject'], $action['subject_id'], $action['note']]
            );

            $lines[] = $action['task'] . ': ' . $action['note'];
        }

        $summary = $runner->summarise();

        Database::run(
            'UPDATE task_runs SET finished_at = NOW(), actions = ?, summary = ? WHERE run_id = ?',
            [count($runner->actions), $summary, $runId]
        );

        return [
            'run_id'  => $runId,
            'actions' => count($runner->actions),
            'summary' => $summary,
            'lines'   => $lines,
        ];
    }

    /**
     * The hour before it is due: a nudge, once.
     */
    private function remindBeforeDue(): void
    {
        $due = Database::all(
            "SELECT r.*, l.title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE r.status = 'accepted'
               AND r.return_date IS NOT NULL
               AND r.actual_return_date IS NULL
               AND r.reminder_stage = 'none'
               AND r.return_date = DATE_ADD(CURDATE(), INTERVAL ? DAY)",
            [self::REMIND_BEFORE_DAYS]
        );

        foreach ($due as $request) {
            $id = (int) $request['request_id'];

            Notification::raise(
                (int) $request['requester_id'],
                'reminder',
                'Due back tomorrow',
                '"' . $request['title'] . '" is due back on '
                    . short_date((string) $request['return_date']) . '.',
                '/requests/' . $id
            );

            ItemRequest::update($id, ['reminder_stage' => 'due_soon']);

            $this->record('rental_reminders', 'request', $id,
                'Reminded the renter that "' . excerpt((string) $request['title'], 40)
                . '" is due back tomorrow');
        }
    }

    /**
     * On the day itself, both sides hear about it.
     */
    private function remindOnDueDay(): void
    {
        $due = Database::all(
            "SELECT r.*, l.title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE r.status = 'accepted'
               AND r.return_date IS NOT NULL
               AND r.actual_return_date IS NULL
               AND r.reminder_stage IN ('none', 'due_soon')
               AND r.return_date = CURDATE()"
        );

        foreach ($due as $request) {
            $id = (int) $request['request_id'];

            Notification::raise(
                (int) $request['requester_id'],
                'reminder',
                'Due back today',
                'Please return "' . $request['title'] . '" today.',
                '/requests/' . $id
            );

            Notification::raise(
                (int) $request['owner_id'],
                'reminder',
                'Expected back today',
                '"' . $request['title'] . '" is due back from '
                    . $this->nameOf((int) $request['requester_id']) . ' today.',
                '/requests/' . $id
            );

            ItemRequest::update($id, ['reminder_stage' => 'due_today']);

            $this->record('rental_reminders', 'request', $id,
                'Told both sides that "' . excerpt((string) $request['title'], 40)
                . '" is due back today');
        }
    }

    /**
     * Past the date and not back: the request is marked overdue, which is what
     * the trust score and the listing page both read.
     */
    private function markOverdue(): void
    {
        $late = Database::all(
            "SELECT r.*, l.title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE r.status = 'accepted'
               AND r.return_date IS NOT NULL
               AND r.actual_return_date IS NULL
               AND r.reminder_stage <> 'overdue'
               AND r.reminder_stage <> 'escalated'
               AND r.return_date < CURDATE()"
        );

        foreach ($late as $request) {
            $id   = (int) $request['request_id'];
            $days = (int) ((time() - strtotime((string) $request['return_date'])) / 86400);

            Notification::raise(
                (int) $request['requester_id'],
                'reminder',
                'Overdue: ' . $request['title'],
                'This was due back on ' . short_date((string) $request['return_date'])
                    . '. Please return it or tell the owner when you can.',
                '/requests/' . $id
            );

            Notification::raise(
                (int) $request['owner_id'],
                'reminder',
                'Not returned yet',
                '"' . $request['title'] . '" is ' . $days . ' day' . ($days === 1 ? '' : 's')
                    . ' overdue. We have reminded ' . $this->nameOf((int) $request['requester_id']) . '.',
                '/requests/' . $id
            );

            ItemRequest::update($id, [
                'reminder_stage' => 'overdue',
                'overdue_at'     => date('Y-m-d H:i:s'),
            ]);

            $this->record('overdue_rentals', 'request', $id,
                'Marked "' . excerpt((string) $request['title'], 40) . '" overdue by '
                . $days . ' day' . ($days === 1 ? '' : 's'));
        }
    }

    /**
     * Still not back after the grace period: the system raises the complaint
     * itself, so the lender does not have to decide whether to make a fuss.
     */
    private function escalateOverdue(): void
    {
        $stuck = Database::all(
            "SELECT r.*, l.title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE r.status = 'accepted'
               AND r.actual_return_date IS NULL
               AND r.reminder_stage = 'overdue'
               AND r.overdue_at IS NOT NULL
               AND r.overdue_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [self::GRACE_DAYS]
        );

        foreach ($stuck as $request) {
            $id = (int) $request['request_id'];

            Complaint::create([
                'complainant_id'  => (int) $request['owner_id'],
                'against_user_id' => (int) $request['requester_id'],
                'listing_id'      => (int) $request['listing_id'],
                'subject'         => 'Item not returned: ' . excerpt((string) $request['title'], 60),
                'description'     => 'Raised automatically by NexUse. "' . $request['title']
                    . '" was due back on ' . short_date((string) $request['return_date'])
                    . ' and has not been marked returned after a grace period of '
                    . self::GRACE_DAYS . ' day' . (self::GRACE_DAYS === 1 ? '' : 's')
                    . '. Request #' . $id . '.',
                'status'          => 'open',
            ]);

            Notification::raise(
                (int) $request['owner_id'],
                'complaint',
                'A complaint was opened for you',
                'We have raised "' . excerpt((string) $request['title'], 40)
                    . '" with an administrator, because it is still not back.',
                '/complaints'
            );

            ItemRequest::update($id, ['reminder_stage' => 'escalated']);

            Notification::notifyAdmins(
                'Item not returned: ' . excerpt((string) $request['title'], 60),
                '"' . $request['title'] . '" is overdue past the grace period. NexUse opened a complaint '
                    . 'for the owner against ' . $this->nameOf((int) $request['requester_id']) . '.',
                '/admin/complaints'
            );

            $this->record('escalate_overdue', 'request', $id,
                'Opened a complaint for "' . excerpt((string) $request['title'], 40)
                . '" after the grace period');
        }
    }

    /**
     * Somebody has been waiting two days for an answer: remind the owner,
     * once. The owner still decides — this only makes sure they know.
     */
    private function remindPendingRequests(): void
    {
        $waiting = Database::all(
            "SELECT r.*, l.title, u.name AS requester_name
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             JOIN users u ON u.user_id = r.requester_id
             WHERE r.status = 'pending'
               AND r.pending_reminded_at IS NULL
               AND r.created_at < DATE_SUB(NOW(), INTERVAL ? HOUR)",
            [self::PENDING_REMIND_HOURS]
        );

        foreach ($waiting as $request) {
            $id       = (int) $request['request_id'];
            $daysLeft = max(1, self::REQUEST_EXPIRY_DAYS
                - (int) floor((time() - strtotime((string) $request['created_at'])) / 86400));

            Notification::raise(
                (int) $request['owner_id'],
                'reminder',
                'A request is waiting for your answer',
                $request['requester_name'] . ' asked for "' . $request['title'] . '" '
                    . time_ago((string) $request['created_at']) . '. Accept or decline it — it closes by itself in about '
                    . $daysLeft . ' day' . ($daysLeft === 1 ? '' : 's') . ' if nobody answers.',
                '/requests/' . $id
            );

            ItemRequest::update($id, ['pending_reminded_at' => date('Y-m-d H:i:s')]);

            $this->record('pending_reminders', 'request', $id,
                'Reminded the owner about an unanswered request for "' . excerpt((string) $request['title'], 40) . '"');
        }
    }

    /**
     * Emails left in the outbox — announcements to followers — go out here.
     */
    private function sendQueuedEmails(): void
    {
        $result = Mailer::flushQueue();

        if ($result['sent'] > 0 || $result['failed'] > 0) {
            $this->record('email_outbox', 'email', null,
                'Sent ' . $result['sent'] . ' queued email' . ($result['sent'] === 1 ? '' : 's')
                . ($result['failed'] > 0 ? ', ' . $result['failed'] . ' failed (will retry)' : ''));
        }
    }

    /**
     * A request nobody answered holds up the item and the person waiting.
     */
    private function expireStaleRequests(): void
    {
        $old = Database::all(
            "SELECT r.*, l.title
             FROM requests r
             JOIN listings l ON l.listing_id = r.listing_id
             WHERE r.status = 'pending'
               AND r.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)",
            [self::REQUEST_EXPIRY_DAYS]
        );

        foreach ($old as $request) {
            $id = (int) $request['request_id'];

            ItemRequest::update($id, ['status' => 'expired']);

            Notification::raise(
                (int) $request['requester_id'],
                'request',
                'Your request expired',
                'Nobody answered your request for "' . $request['title'] . '" within '
                    . self::REQUEST_EXPIRY_DAYS . ' days, so it has been closed. You can ask again.',
                '/requests/sent'
            );

            $this->record('expire_requests', 'request', $id,
                'Expired an unanswered request for "' . excerpt((string) $request['title'], 40) . '"');
        }
    }

    /**
     * A catalogue full of things that went years ago is worse than a small one.
     */
    private function queryStaleListings(): void
    {
        $stale = Database::all(
            "SELECT l.*
             FROM listings l
             WHERE l.status = 'available'
               AND l.is_hidden = 0
               AND l.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
               AND (l.stale_notified_at IS NULL
                    OR l.stale_notified_at < DATE_SUB(NOW(), INTERVAL ? DAY))",
            [self::STALE_LISTING_DAYS, self::STALE_LISTING_DAYS]
        );

        foreach ($stale as $listing) {
            $id = (int) $listing['listing_id'];

            Notification::raise(
                (int) $listing['user_id'],
                'system',
                'Is this still available?',
                '"' . $listing['title'] . '" has been listed for '
                    . self::STALE_LISTING_DAYS . ' days. Please update it or hide it if it has gone.',
                '/listings/' . $id
            );

            Listing::update($id, ['stale_notified_at' => date('Y-m-d H:i:s')]);

            $this->record('stale_listings', 'listing', $id,
                'Asked the owner whether "' . excerpt((string) $listing['title'], 40)
                . '" is still available');
        }
    }

    /**
     * Trust scores follow behaviour, so they are recalculated on the clock as
     * well as when an exchange finishes.
     */
    private function refreshTrustScores(): void
    {
        $changed = Trust::refreshAll();

        if ($changed > 0) {
            $this->record('trust_scores', 'user', null,
                'Recalculated ' . $changed . ' trust score' . ($changed === 1 ? '' : 's'));
        }
    }

    /**
     * Patterns that build up slowly — repeated late returns, a run of reports —
     * are caught here as well as at the moment they happen.
     */
    private function flagSuspiciousActivity(): void
    {
        foreach (UserFlag::checkAll() as $flag) {
            $this->record('suspicious_activity', 'user', (int) $flag['user_id'],
                'Flagged ' . $this->nameOf((int) $flag['user_id']) . ' for review: '
                . excerpt(UserFlag::label((string) $flag['reason']), 80));
        }
    }

    /**
     * A temporary deactivation whose end date has passed is lifted, and the
     * member told. Runs first, so the rest of this run sees them as active.
     */
    private function endSuspensions(): void
    {
        foreach (AccountSuspension::due() as $row) {
            AccountSuspension::reactivate((int) $row['user_id'], null, 'Ended on schedule.');

            $this->record('end_deactivation', 'user', (int) $row['user_id'],
                'Reactivated ' . $row['name'] . ' — the deactivation period ended');
        }
    }

    private function record(string $task, string $subject, ?int $subjectId, string $note): void
    {
        $this->actions[] = [
            'task'       => $task,
            'subject'    => $subject,
            'subject_id' => $subjectId,
            'note'       => $note,
        ];
    }

    private function summarise(): string
    {
        if (empty($this->actions)) {
            return 'Nothing was due.';
        }

        $counts = [];

        foreach ($this->actions as $action) {
            $counts[$action['task']] = ($counts[$action['task']] ?? 0) + 1;
        }

        $parts = [];

        foreach ($counts as $task => $count) {
            $parts[] = str_replace('_', ' ', $task) . ' ×' . $count;
        }

        return mb_substr(implode(', ', $parts), 0, 500);
    }

    private function nameOf(int $userId): string
    {
        return (string) (Database::value('SELECT name FROM users WHERE user_id = ?', [$userId])
            ?? 'the other member');
    }
}
