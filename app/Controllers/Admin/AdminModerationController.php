<?php
/**
 * NexUse — the review queue.
 *
 * MVC layer: Controller. Member 4.
 *
 * Where the automatic checks hand over to a person. Two lists:
 *
 *   Listings  held or flagged by the content filter, or held after repeated
 *             reports. Approve puts a listing on show; reject keeps it off.
 *   Members   patterns of suspicious activity. Clear says "looked, it is
 *             fine". Deactivating the account is done from
 *             the member's admin page, against a complaint.
 *
 * Nothing in this queue was decided by the machine. It only decided what a
 * person should look at.
 */

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\Listing;
use App\Models\Notification;
use App\Models\UserFlag;

class AdminModerationController extends Controller
{
    public function index(): void
    {
        Auth::requireAdmin();

        $tab = Request::queryString('tab', 'listings') === 'members' ? 'members' : 'listings';

        $this->view('admin.moderation', [
            'pageTitle' => 'Review queue',
            'navActive' => 'admin',
            'adminNav'  => 'moderation',
            'tab'       => $tab,
            'listings'  => Listing::moderationQueue(),
            'flags'     => UserFlag::queue('open'),
            'resolved'  => UserFlag::queue('cleared'),
        ]);
    }

    /**
     * Approve or reject one listing.
     */
    public function listing(int $id): void
    {
        Auth::requireAdmin();
        $this->requirePost('/admin/moderation');
        $this->verifyCsrf();

        $listing = Listing::find($id);

        if ($listing === null) {
            $this->notFound('That listing could not be found.');
        }

        $decision = Request::post('decision');
        $note     = mb_substr(Request::post('note'), 0, 300);
        $title    = excerpt((string) $listing['title'], 60);

        if ($decision === 'approve') {
            Listing::update($id, [
                'moderation_status' => 'clear',
                'moderation_note'   => 'Approved by an administrator' . ($note !== '' ? ': ' . $note : '.'),
            ]);

            // Only tell the owner if they were kept waiting — a flagged listing was public all along.
            if ($listing['moderation_status'] === 'held') {
                // Now that it is public, the owner's followers can be told.
                \App\Models\Follow::announceListing($id);

                Notification::raise(
                    (int) $listing['user_id'],
                    'system',
                    'Your listing is approved',
                    '"' . $title . '" has been checked and is now in Browse.',
                    '/listings/' . $id
                );
            }

            $this->flash('success', '"' . $title . '" approved.');
        } elseif ($decision === 'reject') {
            if ($note === '') {
                $this->flash('error', 'Say why it is rejected — the owner reads this to know what to change.');
                $this->redirect('/admin/moderation');
            }

            Listing::update($id, [
                'moderation_status' => 'rejected',
                'moderation_note'   => 'Rejected: ' . $note,
            ]);

            Notification::raise(
                (int) $listing['user_id'],
                'system',
                'Your listing was not approved',
                '"' . $title . '" is not shown on NexUse. Reason: ' . $note
                    . ' You can edit it and it will be reviewed again.',
                '/listings/' . $id
            );

            $this->flash('success', '"' . $title . '" rejected. The owner has been told why.');
        } else {
            $this->flash('error', 'Choose approve or reject.');
        }

        $this->redirect('/admin/moderation');
    }

    /**
     * Clear a member flag.
     */
    public function flag(int $id): void
    {
        $admin = Auth::requireAdmin();
        $this->requirePost('/admin/moderation?tab=members');
        $this->verifyCsrf();

        $flag = UserFlag::find($id);

        if ($flag === null || $flag['status'] !== 'open') {
            $this->flash('error', 'That flag has already been dealt with.');
            $this->redirect('/admin/moderation?tab=members');
        }

        $decision = Request::post('decision');
        $note     = mb_substr(Request::post('note'), 0, 500);

        // Deactivating an account is done from the member's admin page, where
        // it has to be tied to a complaint. A flag on its own is a pattern, not
        // a complaint, so it can only be cleared here.
        if ($decision === 'clear') {
            UserFlag::update($id, [
                'status'      => 'cleared',
                'admin_note'  => $note !== '' ? $note : 'Reviewed — no action needed.',
                'resolved_at' => date('Y-m-d H:i:s'),
            ]);

            $this->flash('success', 'Flag cleared.');
        } else {
            $this->flash('error', 'To deactivate this member, open their page from Users and choose the complaint.');
        }

        $this->redirect('/admin/moderation?tab=members');
    }
}
