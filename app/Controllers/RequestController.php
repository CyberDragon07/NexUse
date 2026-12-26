<?php
/**
 * NexUse — requests and rentals.
 *
 * MVC layer: Controller.
 * Module owner: Member 2 · interim criterion 3.
 *
 * CRUD on the `requests` entity:
 *   Create  → send()
 *   Read    → sent(), received(), show()
 *   Update  → respond(), markReturned()
 *   Delete  → withdraw()
 *
 * Status flow enforced here:
 *   pending → accepted → completed
 *   pending → rejected (owner) | withdrawn (requester) | expired (scheduler)
 *   accepted → cancelled (owner) | withdrawn (requester)
 *
 * Nothing here accepts or rejects on the owner's behalf. The system checks,
 * warns and notifies; the owner decides.
 *
 * Rentals and loans book dates, not the whole item: accepting one reserves
 * only its period, and the listing stays open for other dates. A sale or a
 * donation can hold several of one item: each request asks for a number,
 * accepting it holds those units, completing it takes them off the stock,
 * and the listing is reserved only once every unit is promised.
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Models\Availability;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\Notification;
use App\Models\RequestPhoto;
use App\Models\Trust;

class RequestController extends Controller
{
    /* ---------------------------------------------------------- CREATE -- */

    /**
     * Send a request against a listing.
     */
    public function send(int $listingId): void
    {
        $user    = Auth::requireVerified('send a request');
        $listing = Listing::findWithOwner($listingId);

        if ($listing === null || $listing['status'] === 'removed' || !Listing::isPublic($listing)) {
            $this->notFound('That listing is no longer available.');
        }

        $ownerId = (int) $listing['user_id'];
        $userId  = (int) $user['user_id'];

        if ($ownerId === $userId) {
            $this->flash('error', 'You cannot request your own listing.');
            $this->redirect('/listings/' . $listingId);
        }

        if ($listing['status'] !== 'available') {
            $this->flash('error', 'That item is not currently available.');
            $this->redirect('/listings/' . $listingId);
        }

        $existing = ItemRequest::liveFor($listingId, $userId);

        if ($existing !== null) {
            $this->flash('info', 'You already have a request on this item.');
            $this->redirect('/requests/' . (int) $existing['request_id']);
        }

        $type       = request_type_for((string) $listing['listing_type']);
        $returnable = is_returnable((string) $listing['listing_type']);

        if (!Request::isPost()) {
            $this->view('requests.send', [
                'pageTitle'  => 'Request this item',
                'navActive'  => 'requests',
                'narrow'     => true,
                'listing'    => $listing,
                'type'       => $type,
                'returnable' => $returnable,
                'errors'     => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $message   = Request::post('message');
        $startDate = Request::post('start_date');
        $endDate   = Request::post('return_date');
        $errors    = [];

        /* How many: a sale or donation can have several of one item. The
           request may ask for up to what nobody has been promised yet. */
        $quantity = 1;

        if (has_quantity((string) $listing['listing_type'])) {
            $free = Listing::unitsFree($listing);
            $raw  = trim(Request::post('quantity', '1'));

            if (!ctype_digit($raw) || (int) $raw < 1) {
                $errors['quantity'] = 'Ask for at least one.';
            } elseif ((int) $raw > $free) {
                $errors['quantity'] = 'Only ' . $free . ' ' . ($free === 1 ? 'is' : 'are') . ' available — ask for ' . $free . ' or fewer.';
            } else {
                $quantity = (int) $raw;
            }
        }

        if ($message !== '' && mb_strlen($message) > 1000) {
            $errors['message'] = 'Keep your message under 1000 characters.';
        }

        /* The calendar check: inside what the owner offers, and clear of every
           accepted booking. A clash with another pending request is fine —
           the owner chooses between them. */
        if ($returnable) {
            $check = Availability::check($listingId, $startDate, $endDate);

            if (!$check['ok']) {
                $errors['start_date'] = $check['reason'];
            }
        }

        /* Sent from the form on the listing page: errors go back there. */
        $back = Request::post('origin') === 'listing'
            ? '/listings/' . $listingId . '#request'
            : '/requests/send/' . $listingId;

        if (!empty($errors)) {
            $this->redirectWithErrors($back, $errors);
        }

        $requestId = ItemRequest::create([
            'listing_id'   => $listingId,
            'requester_id' => $userId,
            'owner_id'     => $ownerId,
            'request_type' => $type,
            'quantity'     => $quantity,
            'message'      => $message !== '' ? $message : null,
            'status'       => 'pending',
            'start_date'   => $returnable && $startDate !== '' ? $startDate : null,
            'return_date'  => $returnable && $endDate !== '' ? $endDate : null,
        ]);

        Notification::raise(
            $ownerId,
            'request',
            'New request: ' . excerpt((string) $listing['title'], 60),
            $user['name'] . ' would like to ' . match ($type) {
                'buy'    => 'buy',
                'rent'   => 'rent',
                'borrow' => 'borrow',
                default  => 'receive',
            } . ($quantity > 1 ? ' ' . $quantity . ' of' : '') . ' "' . $listing['title'] . '"'
                . ($returnable ? ' from ' . short_date($startDate) . ' to ' . short_date($endDate) : '')
                . '. Accept or decline it — nothing happens until you do.',
            '/requests/' . $requestId
        );

        $this->flash('success', 'Request sent. The owner has been notified, and you will hear as soon as they decide.');
        $this->redirect('/requests/' . $requestId);
    }

    /* ------------------------------------------------------------ READ -- */

    /**
     * Requests this user sent to other people.
     */
    public function sent(): void
    {
        $user   = Auth::requireLogin();
        $status = Request::queryString('status');

        $this->view('requests.index', [
            'pageTitle' => 'Requests I sent',
            'navActive' => 'requests',
            'side'      => 'sent',
            'requests'  => ItemRequest::sentBy((int) $user['user_id'], $status),
            'counts'    => ItemRequest::statusCounts((int) $user['user_id'], 'sent'),
            'status'    => $status,
        ]);
    }

    /**
     * Requests other people sent to this user.
     */
    public function received(): void
    {
        $user   = Auth::requireLogin();
        $status = Request::queryString('status');

        $this->view('requests.index', [
            'pageTitle' => 'Requests received',
            'navActive' => 'requests',
            'side'      => 'received',
            'requests'  => ItemRequest::receivedBy((int) $user['user_id'], $status),
            'counts'    => ItemRequest::statusCounts((int) $user['user_id'], 'received'),
            'status'    => $status,
        ]);
    }

    /**
     * One request in full, from either party's point of view.
     */
    public function show(int $id): void
    {
        $user    = Auth::requireLogin();
        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        $userId = (int) $user['user_id'];

        if (!ItemRequest::involves($request, $userId) && $user['role'] !== 'admin') {
            $this->forbidden('That request is between two other people.');
        }

        $isOwner = (int) $request['owner_id'] === $userId;

        $this->view('requests.show', [
            'pageTitle'  => 'Request · ' . $request['listing_title'],
            'navActive'  => 'requests',
            'request'    => $request,
            'isOwner'    => $isOwner,
            'returnable' => is_returnable((string) $request['listing_type']),
            'myReview'   => \App\Models\Review::byReviewerForRequest($id, $userId),
            'photos'     => RequestPhoto::forRequest($id),
            'errors'     => Session::takeErrors(),
            /* For the owner deciding a rental: would accepting these dates
               clash with something already accepted? Said before they press
               the button, not after. */
            'dateCheck'  => ($isOwner && $request['status'] === 'pending'
                             && is_returnable((string) $request['listing_type'])
                             && !empty($request['start_date']))
                ? Availability::check((int) $request['listing_id'], (string) $request['start_date'],
                                      (string) $request['return_date'], $id)
                : null,
            'bookings'   => is_returnable((string) $request['listing_type'])
                ? Availability::bookings((int) $request['listing_id'], $id)
                : [],
        ]);
    }

    /* ---------------------------------------------------------- UPDATE -- */

    /**
     * The owner accepts or rejects a pending request.
     */
    public function respond(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/requests/' . $id);
        $this->verifyCsrf();

        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        if ((int) $request['owner_id'] !== (int) $user['user_id']) {
            $this->forbidden('Only the item owner can respond to this request.');
        }

        if ($request['status'] !== 'pending') {
            $this->flash('error', 'That request has already been answered.');
            $this->redirect('/requests/' . $id);
        }

        $decision = Request::post('decision');
        $note     = Request::post('owner_note');

        if (!in_array($decision, ['accept', 'reject'], true)) {
            $this->flash('error', 'Choose whether to accept or decline.');
            $this->redirect('/requests/' . $id);
        }

        $listingId = (int) $request['listing_id'];

        if ($decision === 'accept') {
            $update = [
                'status'       => 'accepted',
                'owner_note'   => $note !== '' ? $note : null,
                /* The scheduler reads these: how quickly the owner answered
                   feeds their trust score, and the reminder stage is where the
                   due-date chase starts from. */
                'responded_at' => date('Y-m-d H:i:s'),
                'reminder_stage' => 'none',
            ];

            $returnable = is_returnable((string) $request['listing_type']);

            if ($returnable) {
                // The owner may adjust the dates while accepting a rental or loan.
                $start = Request::post('start_date', (string) $request['start_date']);
                $end   = Request::post('return_date', (string) $request['return_date']);

                /* The guard against double booking: the dates must still be
                   free of every other accepted request at the moment of
                   accepting, not just when the request was sent. */
                $check = Availability::check($listingId, $start, $end, $id);

                if (!$check['ok']) {
                    $this->flash('error', 'Not accepted — ' . $check['reason']
                        . ' Change the dates above, or decline the request.');
                    $this->redirect('/requests/' . $id);
                }

                $update['start_date']  = $start;
                $update['return_date'] = $end;
            } else {
                /* A sale or a donation: there must be enough units that no
                   other accepted request holds. With one item, that means one
                   accepted request at a time, as before. */
                $listing = Listing::find($listingId);
                $free    = $listing !== null ? Listing::unitsFree($listing, $id) : 0;
                $wanted  = (int) $request['quantity'];

                if ($wanted > $free) {
                    $this->flash('error', 'Not accepted — ' . ($free === 0
                        ? 'every one of these is already promised to another accepted request. Complete or cancel that first.'
                        : 'this asks for ' . $wanted . ', but only ' . $free . ' ' . ($free === 1 ? 'is' : 'are')
                          . ' not promised to someone else. Ask ' . explode(' ', (string) $request['requester_name'])[0]
                          . ' to send a new request for fewer, or decline.'));
                    $this->redirect('/requests/' . $id);
                }
            }

            ItemRequest::update($id, $update);

            Notification::raise(
                (int) $request['requester_id'],
                'accepted',
                'Your request was accepted',
                $user['name'] . ' accepted your request for "' . $request['listing_title'] . '"'
                    . ($returnable ? ', ' . short_date($update['start_date']) . ' to ' . short_date($update['return_date']) : '')
                    . '. Contact details are now on the request page, so you can arrange the handover.'
                    . ($note !== '' ? ' Note: ' . excerpt($note, 200) : ''),
                '/requests/' . $id
            );

            if ($returnable) {
                /* Only these dates are taken. Anybody else waiting on
                   overlapping dates is told now rather than left hoping. */
                $clashing = $this->notifyClashingRequests($request, $update['start_date'], $update['return_date']);

                $this->flash('success', 'Request accepted. ' . short_date($update['start_date']) . ' – '
                    . short_date($update['return_date']) . ' is now booked; other dates stay open.'
                    . ($clashing > 0 ? ' ' . $clashing . ' other pending request' . ($clashing === 1 ? ' overlaps' : 's overlap')
                        . ' those dates — they cannot be accepted unless you change their dates.' : ''));
            } else {
                /* These units are now promised. The listing is reserved only
                   once every unit is; until then others can still ask. */
                if (Listing::syncStock($listingId) === 'reserved') {
                    $this->notifyListingWatchers($listingId, (string) $request['listing_title'], 'reserved', $id);
                }

                $left = ($after = Listing::find($listingId)) !== null ? Listing::unitsFree($after) : 0;

                $this->flash('success', 'Request accepted. Arrange the handover between yourselves.'
                    . ((int) ($after['quantity'] ?? 1) > 1 || (int) $request['quantity'] > 1
                        ? ' ' . ($left === 0 ? 'None are left for other people, so the listing is now reserved.'
                        : $left . ' ' . ($left === 1 ? 'is' : 'are') . ' still free for other people.') : ''));
            }
        } else {
            ItemRequest::update($id, [
                'status'       => 'rejected',
                'owner_note'   => $note !== '' ? $note : null,
                'responded_at' => date('Y-m-d H:i:s'),
            ]);

            Notification::raise(
                (int) $request['requester_id'],
                'rejected',
                'Your request was declined',
                $user['name'] . ' declined your request for "' . $request['listing_title'] . '".'
                    . ($note !== '' ? ' Note: ' . excerpt($note, 200) : ''),
                '/requests/' . $id
            );

            $this->flash('success', 'Request declined.');
        }

        $this->redirect('/requests/' . $id);
    }

    /**
     * The owner records that a rented or borrowed item has come back, which
     * completes the exchange and unlocks reviews for both parties.
     */
    public function markReturned(int $id): void
    {
        $user    = Auth::requireLogin();
        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        if ((int) $request['owner_id'] !== (int) $user['user_id']) {
            $this->forbidden('Only the item owner can close this request.');
        }

        if ($request['status'] !== 'accepted') {
            $this->flash('error', 'Only an accepted request can be completed.');
            $this->redirect('/requests/' . $id);
        }

        $returnable = is_returnable((string) $request['listing_type']);

        if (!Request::isPost()) {
            $this->view('requests.complete', [
                'pageTitle'  => 'Complete this exchange',
                'navActive'  => 'requests',
                'formWidth'  => true,
                'request'    => $request,
                'returnable' => $returnable,
                'errors'     => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $errors = [];
        $update = ['status' => 'completed'];

        if ($returnable) {
            $returnedOn = Request::post('actual_return_date', date('Y-m-d'));
            $condition  = Request::post('return_condition', 'as_given');

            if (!$this->isValidDate($returnedOn)) {
                $errors['actual_return_date'] = 'Enter a valid date.';
            }

            if (!in_array($condition, ItemRequest::RETURN_CONDITIONS, true)) {
                $errors['return_condition'] = 'Choose the condition it came back in.';
            }

            $update['actual_return_date'] = $returnedOn;
            $update['return_condition']   = $condition;
        }

        $note = Request::post('owner_note');
        if ($note !== '') {
            $update['owner_note'] = $note;
        }

        if (!empty($errors)) {
            $this->redirectWithErrors('/requests/' . $id . '/return', $errors);
        }

        ItemRequest::update($id, $update);

        /* The exchange is over, so both sides' trust scores have changed: the
           renter's on-time record, and the owner's completed count. */
        Trust::refresh((int) $request['requester_id']);
        Trust::refresh((int) $request['owner_id']);

        /* A returned item is available again; for a rental the booking simply
           stops counting now it is completed, so the calendar frees the
           remaining dates by itself. A sale or donation hands its units
           over: they come off the quantity, and the listing is completed
           once none are left. */
        if ($returnable) {
            Listing::setStatus((int) $request['listing_id'], 'available');
        } else {
            $listing = Listing::find((int) $request['listing_id']);

            if ($listing !== null) {
                Listing::update((int) $request['listing_id'], [
                    'quantity' => max(0, (int) $listing['quantity'] - (int) $request['quantity']),
                ]);
            }

            if (Listing::syncStock((int) $request['listing_id']) === 'completed') {
                $this->notifyListingWatchers((int) $request['listing_id'], (string) $request['listing_title'], 'completed', $id);
            }
        }

        Notification::raise(
            (int) $request['requester_id'],
            'returned',
            $returnable ? 'Return confirmed' : 'Exchange completed',
            $user['name'] . ' completed the exchange for "' . $request['listing_title']
                . '". You can now leave a review.',
            '/reviews/write/' . $id
        );

        $this->flash('success', 'Exchange completed. You can now review the other person.');
        $this->redirect('/requests/' . $id);
    }

    /* ---------------------------------------------------------- DELETE -- */

    /**
     * The requester withdraws a request they sent.
     */
    public function withdraw(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/requests/' . $id);
        $this->verifyCsrf();

        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        if ((int) $request['requester_id'] !== (int) $user['user_id']) {
            $this->forbidden('You can only withdraw your own requests.');
        }

        if (!in_array($request['status'], ['pending', 'accepted'], true)) {
            $this->flash('error', 'That request can no longer be withdrawn.');
            $this->redirect('/requests/' . $id);
        }

        $wasAccepted = $request['status'] === 'accepted';

        ItemRequest::update($id, ['status' => 'withdrawn']);

        // Releasing an accepted request puts its units back on the market.
        if ($wasAccepted) {
            if (is_returnable((string) $request['listing_type'])) {
                Listing::setStatus((int) $request['listing_id'], 'available');
            } else {
                Listing::syncStock((int) $request['listing_id']);
            }
        }

        Notification::raise(
            (int) $request['owner_id'],
            'withdrawn',
            'A request was withdrawn',
            $user['name'] . ' withdrew their request for "' . $request['listing_title'] . '".',
            '/requests/' . $id
        );

        $this->flash('success', 'Request withdrawn.');
        $this->redirect('/requests/sent');
    }

    /**
     * The owner calls off a request they had accepted — the item broke, plans
     * changed. The requester is told, with the reason, and the dates or the
     * item are free again.
     */
    public function cancel(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/requests/' . $id);
        $this->verifyCsrf();

        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        if ((int) $request['owner_id'] !== (int) $user['user_id']) {
            $this->forbidden('Only the item owner can cancel this request.');
        }

        if ($request['status'] !== 'accepted') {
            $this->flash('error', 'Only an accepted request can be cancelled.');
            $this->redirect('/requests/' . $id);
        }

        $reason = Request::post('owner_note');

        if (mb_strlen($reason) < 5) {
            $this->flash('error', 'Say briefly why you are cancelling — the other person will read it.');
            $this->redirect('/requests/' . $id);
        }

        ItemRequest::update($id, ['status' => 'cancelled', 'owner_note' => mb_substr($reason, 0, 500)]);

        if (!is_returnable((string) $request['listing_type'])
            && Listing::syncStock((int) $request['listing_id']) === 'available') {
            $this->notifyListingWatchers((int) $request['listing_id'], (string) $request['listing_title'], 'available', $id);
        }

        Notification::raise(
            (int) $request['requester_id'],
            'rejected',
            'Your accepted request was cancelled',
            $user['name'] . ' cancelled your request for "' . $request['listing_title'] . '". Reason: '
                . excerpt($reason, 200),
            '/requests/' . $id
        );

        $this->flash('success', 'Request cancelled. ' . explode(' ', (string) $request['requester_name'])[0] . ' has been told why.');
        $this->redirect('/requests/' . $id);
    }

    /* ---------------------------------------------------------- helpers -- */

    /**
     * Tell everyone with a pending request on a rental whose dates overlap the
     * period just accepted. Their requests stay pending — the owner may still
     * change the dates — but they should not wait in hope.
     *
     * @param  array<string, mixed> $accepted
     * @return int how many were told
     */
    private function notifyClashingRequests(array $accepted, string $start, string $end): int
    {
        $clashing = \App\Core\Database::all(
            "SELECT request_id, requester_id FROM requests
              WHERE listing_id = ? AND status = 'pending' AND request_id <> ?
                AND start_date <= ? AND return_date >= ?",
            [(int) $accepted['listing_id'], (int) $accepted['request_id'], $end, $start]
        );

        foreach ($clashing as $other) {
            Notification::raise(
                (int) $other['requester_id'],
                'listing',
                'Those dates were just booked',
                'Someone else was accepted for "' . $accepted['listing_title'] . '" from ' . short_date($start)
                    . ' to ' . short_date($end) . ', which overlaps your request. You may want to withdraw it and ask for other dates.',
                '/listings/' . (int) $accepted['listing_id']
            );
        }

        return count($clashing);
    }

    /**
     * A sale listing changed status because of a request: tell the other
     * people waiting on it.
     *
     * When the item is gone for good (completed), their requests can no longer
     * be met, so they are closed as expired — that is not a decision about
     * them, it is the item no longer existing. When it is only reserved, they
     * stay pending in case the deal falls through.
     */
    private function notifyListingWatchers(int $listingId, string $title, string $status, int $exceptRequestId): void
    {
        $waiting = \App\Core\Database::all(
            "SELECT request_id, requester_id FROM requests
              WHERE listing_id = ? AND status = 'pending' AND request_id <> ?",
            [$listingId, $exceptRequestId]
        );

        foreach ($waiting as $other) {
            [$heading, $text] = match ($status) {
                'reserved'  => ['Item reserved for someone else',
                                '"' . $title . '" has been reserved for another member. Your request stays open in case it becomes available again.'],
                'completed' => ['Item no longer available',
                                '"' . $title . '" has gone to another member, so your request has been closed.'],
                default     => ['Item available again',
                                '"' . $title . '" is available again. Your request is still with the owner.'],
            };

            if ($status === 'completed') {
                ItemRequest::update((int) $other['request_id'], [
                    'status'     => 'expired',
                    'owner_note' => 'Closed automatically: the item went to another member.',
                ]);
            }

            Notification::raise((int) $other['requester_id'], 'listing', $heading, $text, '/requests/' . (int) $other['request_id']);
        }
    }

    /**
     * Is this a real calendar date in YYYY-MM-DD form?
     */
    private function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $date));

        return checkdate($m, $d, $y);
    }

    /**
     * Add a condition photograph to a request.
     *
     * Either party may add to either stage while the exchange is live: the
     * lender photographing what they handed over, the renter photographing what
     * they returned. Both sets sit side by side on the request, and if the
     * exchange ends in a complaint the pictures are already attached to it.
     */
    public function addPhoto(int $id): void
    {
        $user   = Auth::requireLogin();
        $userId = (int) $user['user_id'];

        $this->requirePost('/requests/' . $id);
        $this->verifyCsrf();

        $request = ItemRequest::findDetailed($id);

        if ($request === null) {
            $this->notFound('That request could not be found.');
        }

        if (!ItemRequest::involves($request, $userId)) {
            $this->forbidden('That request is between two other people.');
        }

        $stage = Request::post('stage');

        if (!in_array($stage, RequestPhoto::STAGES, true)) {
            $this->flash('error', 'Choose whether this is the handover or the return.');
            $this->redirect('/requests/' . $id);
        }

        /* Evidence of a finished exchange cannot be added afterwards: a photo
           taken a week later proves nothing about the day it came back. */
        if (!in_array($request['status'], ['accepted', 'completed'], true)) {
            $this->flash('error', 'Photographs can only be added once a request has been accepted.');
            $this->redirect('/requests/' . $id);
        }

        if (RequestPhoto::countAtStage($id, $stage) >= RequestPhoto::MAX_PER_STAGE) {
            $this->flash('error', 'That stage already has '
                . RequestPhoto::MAX_PER_STAGE . ' photographs.');
            $this->redirect('/requests/' . $id);
        }

        $file = Request::file('photo');

        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $this->flash('error', 'Choose a photograph first.');
            $this->redirect('/requests/' . $id);
        }

        $result = Upload::image($file);

        if (!$result['ok']) {
            $this->flash('error', (string) $result['error']);
            $this->redirect('/requests/' . $id);
        }

        RequestPhoto::add($id, $stage, $userId, (string) $result['path']);

        /* The other party should know evidence was added, because it is the
           record they would be arguing against later. */
        Notification::raise(
            ItemRequest::otherParty($request, $userId),
            'request',
            'A condition photo was added',
            $user['name'] . ' added a photograph of "' . $request['listing_title']
                . '" at ' . ($stage === 'handover' ? 'handover' : 'return') . '.',
            '/requests/' . $id
        );

        $this->flash('success', 'Photograph added.');
        $this->redirect('/requests/' . $id . '#condition');
    }
}
