<?php
/**
 * NexUse — the automation log.
 *
 * MVC layer: Controller. Member 4.
 *
 * The scheduler runs on a timer and leaves a record of every run and every
 * action. This is where an administrator reads that record — and, during a
 * demonstration, where they can run it on demand and watch it work rather than
 * waiting an hour for the next tick.
 */

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\TaskRunner;

class AdminTaskController extends Controller
{
    private const PER_PAGE = 15;

    /**
     * What the system has done on its own.
     */
    public function index(): void
    {
        Auth::requireAdmin();

        $runs = Database::all(
            'SELECT * FROM task_runs ORDER BY started_at DESC LIMIT ' . self::PER_PAGE
        );

        $actions = Database::all(
            'SELECT a.*, r.started_at
             FROM task_actions a
             JOIN task_runs r ON r.run_id = a.run_id
             ORDER BY a.action_id DESC
             LIMIT 40'
        );

        $this->view('admin.tasks', [
            'pageTitle' => 'Automation',
            'navActive' => 'admin',
            'adminNav'  => 'tasks',
            'runs'      => $runs,
            'actions'   => $actions,
            'totals'    => [
                'runs'    => (int) Database::value('SELECT COUNT(*) FROM task_runs'),
                'actions' => (int) Database::value('SELECT COUNT(*) FROM task_actions'),
                'last'    => Database::value('SELECT MAX(finished_at) FROM task_runs'),
            ],
            'rules'     => [
                ['Reminder before a return', TaskRunner::REMIND_BEFORE_DAYS . ' day before the return date'],
                ['Reminder on the day', 'both sides, on the return date'],
                ['Overdue', 'the day after the return date'],
                ['Escalation to a complaint', TaskRunner::GRACE_DAYS . ' day after that'],
                ['Owner reminded about a waiting request', 'after ' . TaskRunner::PENDING_REMIND_HOURS . ' hours, once'],
                ['Unanswered request expires', 'after ' . TaskRunner::REQUEST_EXPIRY_DAYS . ' days'],
                ['Queued emails sent', 'every run (announcements to followers)'],
                ['Listing queried as stale', 'after ' . TaskRunner::STALE_LISTING_DAYS . ' days'],
                ['Suspicious activity flagged', 'repeated reports, flagged listings, listing bursts, late returns or low ratings'],
                ['Deactivated account made active again', 'when the end date an administrator set has passed'],
            ],
        ]);
    }

    /**
     * Run it now.
     *
     * The same code path the scheduler uses — this only changes who asked.
     */
    public function run(): void
    {
        Auth::requireAdmin();
        $this->requirePost('/admin/tasks');
        $this->verifyCsrf();

        $result = TaskRunner::run('manual');

        $this->flash(
            'success',
            $result['actions'] === 0
                ? 'The tasks ran. Nothing was due.'
                : 'The tasks ran: ' . $result['summary']
        );

        $this->redirect('/admin/tasks');
    }
}
