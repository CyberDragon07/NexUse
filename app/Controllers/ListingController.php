<?php
/**
 * NexUse — listings.
 *
 * MVC layer: Controller.
 * Module owner: Member 1 · interim criterion 3.
 *
 * CRUD on the `listings` entity:
 *   Create  → create()
 *   Read    → browse(), show(), mine()
 *   Update  → edit()
 *   Delete  → destroy()
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\ContentFilter;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Models\Availability;
use App\Models\Category;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\ListingImage;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserFlag;
use Throwable;

class ListingController extends Controller
{
    private const PER_PAGE = 12;

    /* ------------------------------------------------------------ READ -- */

    /**
     * Search and filter every available listing.
     */
    public function browse(): void
    {
        $filters = [
            'keyword'   => Request::queryString('q'),
            'type'      => Request::queryString('type'),
            'category'  => Request::queryInt('category'),
            'condition' => Request::queryString('condition'),
            'newness'   => Request::queryString('newness'),
            'min_price' => Request::queryString('min_price'),
            'max_price' => Request::queryString('max_price'),
            // Location is a members-only field. Guests cannot filter on it
            // either — a filter would leak exactly what the display withholds.
            'location'  => Auth::check() ? Request::queryString('location') : '',
            // "Free between these dates": rentals and loans with nothing booked then.
            'from'      => self::dateOrEmpty(Request::queryString('from')),
            'to'        => self::dateOrEmpty(Request::queryString('to')),
        ];

        /* A date filter needs both ends, the right way round. */
        if ($filters['from'] === '' || $filters['to'] === '' || $filters['to'] < $filters['from']) {
            $filters['from'] = $filters['to'] = '';
        }

        // Remembered for suggestions and the "Picked for you" strip on the home page.
        if ($filters['keyword'] !== '' && Auth::check()) {
            \App\Models\Search::record((int) Auth::id(), $filters['keyword']);
        }

        $sort = Request::queryString('sort', $filters['keyword'] !== '' ? 'relevance' : 'newest');
        $total = Listing::searchCount($filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min(max(1, Request::queryInt('page') ?? 1), $pages);

        $this->view('listings.browse', [
            'pageTitle'  => 'Browse items',
            'navActive'  => 'browse',
            'listings'   => Listing::search($filters, $sort, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'categories' => Category::ordered(),
            'filters'    => $filters,
            'sort'       => $sort,
            'total'      => $total,
            'page'       => $page,
            'pages'      => $pages,
            'hasFilters' => count(array_filter($filters, static fn($v) => $v !== '' && $v !== null)) > 0,
        ]);
    }

    /**
     * One listing in full.
     */
    public function show(int $id): void
    {
        $listing = Listing::findWithOwner($id);

        if ($listing === null || $listing['status'] === 'removed') {
            $this->notFound('That listing is no longer available.');
        }

        $ownerId  = (int) $listing['user_id'];
        $viewerId = Auth::id();
        $isOwner  = $viewerId !== null && $viewerId === $ownerId;

        // A hidden listing is the owner's own business. Everybody else is told
        // the same thing they would be told about a listing that never existed.
        if ((int) $listing['is_hidden'] === 1 && !$isOwner && !Auth::isAdmin()) {
            $this->notFound('That listing is no longer available.');
        }

        // Held for review, or rejected: the same, until an administrator clears
        // it. And while the owner's account is deactivated.
        if (!Listing::isPublic($listing) && !$isOwner && !Auth::isAdmin()) {
            $this->notFound('That listing is no longer available.');
        }

        $this->view('listings.show', [
            'pageTitle'       => (string) $listing['title'],
            'navActive'       => 'browse',
            'listing'         => $listing,
            'images'          => ListingImage::forListing($id),
            'ownerRating'     => User::rating($ownerId),
            'isOwner'         => $isOwner,
            'existingRequest' => ($viewerId !== null && $viewerId !== $ownerId)
                ? ItemRequest::liveFor($id, $viewerId)
                : null,
            'otherListings'   => Listing::othersFromOwner($ownerId, $id),
            'relatedListings' => Listing::related($id),
            'calendar'        => is_returnable((string) $listing['listing_type']) ? Availability::calendar($id) : null,
            'requestErrors'   => Session::takeErrors(),
        ]);
    }

    /**
     * The availability check, as JSON, for the calendar on a listing page:
     * GET /listings/{id}/availability?start=YYYY-MM-DD&end=YYYY-MM-DD
     *
     * The same Availability::check() the request form is validated with, so
     * what the page says while you choose is what the server will say when
     * you send.
     */
    public function availability(int $id): void
    {
        $listing = Listing::find($id);

        header('Content-Type: application/json; charset=utf-8');

        if ($listing === null || !Listing::isPublic($listing)
            || !is_returnable((string) $listing['listing_type'])) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'reason' => 'That listing is not available for dates.']);
            exit;
        }

        $start = Request::queryString('start');
        $end   = Request::queryString('end');

        $result = ['calendar' => Availability::calendar($id)];

        if ($start !== '' && $end !== '') {
            $result += Availability::check($id, $start, $end);
        }

        echo json_encode($result);
        exit;
    }

    /**
     * The owner adds or removes a period the item is offered for.
     */
    public function periods(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/listings/' . $id . '/edit');
        $this->verifyCsrf();

        $listing = Listing::find($id);

        if ($listing === null) {
            $this->notFound('That listing could not be found.');
        }

        if ((int) $listing['user_id'] !== (int) $user['user_id'] && $user['role'] !== 'admin') {
            $this->forbidden('You can only change your own listings.');
        }

        if (Request::post('action') === 'remove') {
            Availability::removePeriod(Request::postInt('period_id', 0) ?? 0, $id);
            $this->flash('success', 'Period removed. Accepted bookings in it are not affected.');
        } else {
            $error = Availability::addPeriod($id, Request::post('start_date'), Request::post('end_date'));
            $this->flash($error === null ? 'success' : 'error', $error ?? 'Available dates saved.');
        }

        $this->redirect('/listings/' . $id . '/edit#availability');
    }

    /**
     * The signed-in user's own listings.
     */
    public function mine(): void
    {
        $user   = Auth::requireLogin();
        $status = Request::queryString('status');

        $listings = Listing::forUser((int) $user['user_id'], $status);

        $counts = ['all' => Listing::count('user_id = ?', [$user['user_id']])];
        foreach (['available', 'reserved', 'completed'] as $key) {
            $counts[$key] = Listing::count(
                'user_id = ? AND status = ? AND is_hidden = 0',
                [$user['user_id'], $key]
            );
        }
        $counts['hidden'] = Listing::count('user_id = ? AND is_hidden = 1', [$user['user_id']]);

        $this->view('listings.mine', [
            'pageTitle' => 'My listings',
            'navActive' => 'listings',
            'listings'  => $listings,
            'status'    => $status,
            'counts'    => $counts,
        ]);
    }

    /* ---------------------------------------------------------- CREATE -- */

    /**
     * Post a new item.
     */
    public function create(): void
    {
        $user = Auth::requireVerified('post an item');

        if (!Request::isPost()) {
            $this->view('listings.create', [
                'pageTitle'  => 'Post an item',
                'navActive'  => 'listings',
                'narrow'     => true,
                'categories' => Category::ordered(),
                'errors'     => Session::takeErrors(),
                'user'       => $user,
            ]);

            return;
        }

        $this->verifyCsrf();

        $input  = $this->readListingInput();

        /* Every check runs before anything is written: a listing that would be
           missing its photo or its defects never exists, even for a moment. */
        $errors = $this->validateListing($input, $this->submittedImageCount());

        if (!empty($errors)) {
            $this->redirectWithErrors('/listings/create', $errors);
        }

        $proofPath = null;

        try {
            Database::begin();

            $listingId = Listing::create([
                'user_id'        => $user['user_id'],
                'category_id'    => $input['category_id'],
                'title'          => $input['title'],
                'description'    => $input['description'],
                'defects'        => $input['defects'],
                'item_condition' => $input['item_condition'],
                'item_age'       => $input['item_age'],
                'usage_level'    => $input['usage_level'],
                'warranty_info'  => $input['warranty_info'] !== '' ? $input['warranty_info'] : null,
                'listing_type'   => $input['listing_type'],
                'price'          => $input['price'],
                'quantity'       => $input['quantity'],
                'location'       => $input['location'] !== '' ? $input['location'] : ($user['city'] ?? null),
                'status'         => 'available',
            ]);

            $warnings = $this->storeImages($listingId, 0);

            /* A file can pass the "was one chosen?" check and still fail as an
               image (too big, not really a picture). If none survived, the
               listing would publish without a photo — so it does not publish. */
            if (ListingImage::countForListing($listingId) === 0) {
                Database::rollBack();

                $this->redirectWithErrors('/listings/create', [
                    'images' => 'None of the photos could be used. ' . implode(' ', $warnings),
                ]);
            }

            [$proofPath, $proofError] = $this->storeProof();

            if ($proofPath !== null) {
                Listing::update($listingId, ['proof_path' => $proofPath]);
            }

            /* Rentals and loans may say up front when they are offered. Left
               blank, the item is available on any date. */
            $availableFrom = Request::post('available_from');
            $availableTo   = Request::post('available_to');

            if (is_returnable((string) $input['listing_type']) && $availableFrom !== '' && $availableTo !== '') {
                $periodError = Availability::addPeriod($listingId, $availableFrom, $availableTo);

                if ($periodError !== null) {
                    Database::rollBack();

                    if ($proofPath !== null) {
                        Upload::delete($proofPath);
                    }

                    Upload::deleteMany(ListingImage::pathsForListing($listingId));
                    $this->redirectWithErrors('/listings/create', ['available_from' => $periodError]);
                }
            }

            Database::commit();

            foreach ($warnings as $warning) {
                $this->flash('error', 'Image not added — ' . $warning);
            }

            if ($proofError !== null) {
                $this->flash('error', 'Proof of purchase not added — ' . $proofError);
            }

            $level = $this->moderate($listingId, $input, $user, true);

            /* Followers hear about it once it is actually public. A held
               listing is announced when an administrator approves it. */
            $told = $level !== 'held' ? \App\Models\Follow::announceListing($listingId) : 0;

            $this->flash('success', match ($level) {
                'held'  => 'Your listing is saved, but it is waiting for an administrator to check it before it appears in Browse.',
                default => 'Your item is now listed.'
                    . ($told > 0 ? ' ' . $told . ' follower' . ($told === 1 ? ' has' : 's have') . ' been notified.' : ''),
            });
            $this->redirect('/listings/' . $listingId);
        } catch (Throwable $exception) {
            Database::rollBack();

            if ($proofPath !== null) {
                Upload::delete($proofPath);
            }

            $this->redirectWithErrors('/listings/create', [
                'form' => 'The listing could not be saved. Please try again.'
                    . (\App\Core\Config::get('debug') ? ' (' . $exception->getMessage() . ')' : ''),
            ]);
        }
    }

    /* ---------------------------------------------------------- UPDATE -- */

    /**
     * Edit an existing listing, its images, and its availability.
     */
    public function edit(int $id): void
    {
        $user    = Auth::requireLogin();
        $listing = Listing::find($id);

        if ($listing === null) {
            $this->notFound('That listing could not be found.');
        }

        // Owners edit their own; an admin may edit any.
        if ((int) $listing['user_id'] !== (int) $user['user_id'] && $user['role'] !== 'admin') {
            $this->forbidden('You can only edit your own listings.');
        }

        if (!Request::isPost()) {
            $this->view('listings.edit', [
                'pageTitle'  => 'Edit listing',
                'navActive'  => 'listings',
                'narrow'     => true,
                'listing'    => $listing,
                'images'     => ListingImage::forListing($id),
                'categories' => Category::ordered(),
                'errors'     => Session::takeErrors(),
                'periods'    => Availability::periods($id),
                'bookings'   => Availability::bookings($id),
            ]);

            return;
        }

        $this->verifyCsrf();

        $action = Request::post('action', 'save');

        if ($action === 'remove_image') {
            $this->removeImage($id);
        }

        if ($action === 'remove_proof') {
            Upload::delete((string) ($listing['proof_path'] ?? ''));
            Listing::update($id, ['proof_path' => null]);
            $this->flash('success', 'Proof of purchase removed.');
            $this->redirect('/listings/' . $id . '/edit');
        }

        if ($action === 'make_primary') {
            $imageId = Request::postInt('image_id', 0) ?? 0;

            if (ListingImage::findForListing($imageId, $id) !== null) {
                ListingImage::makePrimary($imageId, $id);
                $this->flash('success', 'Main photo updated.');
            }

            $this->redirect('/listings/' . $id . '/edit');
        }

        $input  = $this->readListingInput();
        $status = Request::post('status', 'available');

        $errors = $this->validateListing(
            $input,
            ListingImage::countForListing($id) + $this->submittedImageCount()
        );

        if (!in_array($status, ['available', 'reserved', 'completed'], true)) {
            $errors['status'] = 'Choose a valid availability.';
        }

        /* Everything handed over leaves a quantity of 0. The owner can still
           edit the listing's details while it stays completed. */
        if (isset($errors['quantity']) && trim((string) $input['quantity_raw']) === '0' && $status === 'completed') {
            unset($errors['quantity']);
            $input['quantity'] = 0;
        }

        /* The quantity cannot drop below what accepted requests already hold:
           those units are promised to someone. */
        $held = Listing::unitsHeld($id);

        if (!isset($errors['quantity']) && has_quantity((string) $input['listing_type']) && $input['quantity'] < $held) {
            $errors['quantity'] = $held . ' ' . ($held === 1 ? 'is' : 'are')
                . ' promised to accepted requests, so the quantity cannot be lower than that.';
        }

        if (!empty($errors)) {
            $this->redirectWithErrors('/listings/' . $id . '/edit', $errors);
        }

        Listing::update($id, [
            'category_id'    => $input['category_id'],
            'title'          => $input['title'],
            'description'    => $input['description'],
            'defects'        => $input['defects'],
            'item_condition' => $input['item_condition'],
            'item_age'       => $input['item_age'],
            'usage_level'    => $input['usage_level'],
            'warranty_info'  => $input['warranty_info'] !== '' ? $input['warranty_info'] : null,
            'listing_type'   => $input['listing_type'],
            'price'          => $input['price'],
            'quantity'       => $input['quantity'],
            'location'       => $input['location'] !== '' ? $input['location'] : null,
            'status'         => $status,
            'is_hidden'      => Request::post('is_hidden') === '1' ? 1 : 0,
        ]);

        /* "Available" with every unit already promised would invite requests
           that cannot be accepted: it is reserved until one is free again. */
        if ($status === 'available' && has_quantity((string) $input['listing_type'])
            && Listing::unitsFree(['listing_id' => $id, 'quantity' => $input['quantity']]) <= 0) {
            $status = 'reserved';
            Listing::setStatus($id, $status);
        }

        foreach ($this->storeImages($id, ListingImage::countForListing($id)) as $warning) {
            $this->flash('error', 'Image not added — ' . $warning);
        }

        $this->announceStatusChange($listing, $status, Request::post('is_hidden') === '1');

        [$proofPath, $proofError] = $this->storeProof();

        if ($proofPath !== null) {
            Upload::delete((string) ($listing['proof_path'] ?? ''));
            Listing::update($id, ['proof_path' => $proofPath]);
        } elseif ($proofError !== null) {
            $this->flash('error', 'Proof of purchase not added — ' . $proofError);
        }

        /* Only re-read the words if the words changed: an administrator who
           approved a listing should not see it come back because the owner
           changed the price. A rejected listing that is edited goes back to
           the queue whatever the filter says — it was a person who rejected it. */
        $textChanged = $this->listingText($listing) !== $this->listingText($input);
        $level       = (string) $listing['moderation_status'];

        if ($listing['moderation_status'] === 'rejected') {
            Listing::update($id, [
                'moderation_status' => 'held',
                'moderation_note'   => 'Edited by the owner after it was rejected. Previous note: '
                    . mb_substr((string) $listing['moderation_note'], 0, 380),
                'flagged_at'        => date('Y-m-d H:i:s'),
            ]);

            Notification::notifyAdmins(
                'Listing resubmitted for review',
                $user['name'] . ' edited "' . $input['title'] . '" after it was rejected.',
                '/admin/moderation'
            );

            $level = 'held';
        } elseif ($textChanged) {
            $level = $this->moderate($id, $input, (array) User::find((int) $listing['user_id']), false);
        }

        $this->flash('success', $level === 'held'
            ? 'Listing saved. It is waiting for an administrator to check it before it appears in Browse.'
            : 'Listing updated.');
        $this->redirect('/listings/' . $id);
    }

    /**
     * Hide a listing from Browse, or put it back on show.
     *
     * An alternative to deleting: nothing is lost, the listing keeps its
     * requests, its reviews and its photos, and one click brings it back.
     */
    public function visibility(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/listings');
        $this->verifyCsrf();

        $listing = Listing::find($id);

        if ($listing === null) {
            $this->notFound('That listing could not be found.');
        }

        if ((int) $listing['user_id'] !== (int) $user['user_id']) {
            $this->forbidden('You can only hide your own listings.');
        }

        $hide = (int) $listing['is_hidden'] === 0;
        Listing::setHidden($id, $hide);
        $this->announceStatusChange($listing, (string) $listing['status'], $hide);

        if ($hide) {
            $pending = ItemRequest::count(
                "listing_id = ? AND status = 'pending'",
                [$id]
            );

            $this->flash(
                'success',
                'Listing hidden. It no longer appears in Browse, and you can show it again at any time.'
                . ($pending > 0
                    ? ' Hiding does not cancel the ' . $pending . ' request'
                        . ($pending === 1 ? '' : 's') . ' already waiting for your answer.'
                    : '')
            );
        } else {
            $this->flash('success', 'Listing is public again.');
        }

        $this->back('/listings');
    }

    /* ---------------------------------------------------------- DELETE -- */

    /**
     * Delete a listing, its images and the files behind them.
     *
     * GET shows a confirmation page; POST performs the deletion.
     */
    public function destroy(int $id): void
    {
        $user    = Auth::requireLogin();
        $listing = Listing::find($id);

        if ($listing === null) {
            $this->notFound('That listing could not be found.');
        }

        if ((int) $listing['user_id'] !== (int) $user['user_id'] && $user['role'] !== 'admin') {
            $this->forbidden('You can only delete your own listings.');
        }

        $liveRequests = ItemRequest::count(
            "listing_id = ? AND status IN ('pending', 'accepted')",
            [$id]
        );

        if (!Request::isPost()) {
            $this->view('listings.delete', [
                'pageTitle'    => 'Delete listing',
                'navActive'    => 'listings',
                'formWidth'    => true,
                'listing'      => $listing,
                'liveRequests' => $liveRequests,
            ]);

            return;
        }

        $this->verifyCsrf();

        // Remove the files first; the rows go with the listing by cascade.
        Upload::deleteMany(ListingImage::pathsForListing($id));
        Upload::delete((string) ($listing['proof_path'] ?? ''));

        Listing::delete($id);

        $this->flash('success', 'Listing deleted.');
        $this->redirect('/listings');
    }

    /* ---------------------------------------------------------- helpers -- */

    /**
     * A YYYY-MM-DD date from the query string, or '' if it is not one.
     */
    private static function dateOrEmpty(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }

        return $value;
    }

    /**
     * Read the listing fields out of the POST body.
     *
     * @return array<string, mixed>
     */
    private function readListingInput(): array
    {
        $categoryId = Request::post('category_id');

        return [
            'title'          => Request::post('title'),
            'description'    => Request::post('description'),
            'defects'        => Request::post('defects'),
            'listing_type'   => Request::post('listing_type'),
            'item_condition' => Request::post('item_condition', 'good'),
            'item_age'       => Request::post('item_age'),
            'usage_level'    => Request::post('usage_level'),
            'warranty_info'  => Request::post('warranty_info'),
            'category_id'    => $categoryId !== '' ? (int) $categoryId : null,
            'location'       => Request::post('location'),
            'price_raw'      => Request::post('price'),
            'price'          => null,
            'quantity_raw'   => Request::post('quantity'),
            'quantity'       => 1,
        ];
    }

    /**
     * Validate listing input, filling in the parsed price.
     *
     * @param  array<string, mixed> $input
     * @param  int                  $imageCount Photos the listing will have: kept plus newly chosen.
     * @return array<string, string>
     */
    private function validateListing(array &$input, int $imageCount): array
    {
        $errors = [];

        /* A photo is the one thing a description cannot replace. */
        if ($imageCount < 1) {
            $errors['images'] = 'Add at least one photo of the item itself, so people can see its condition.';
        }

        /* Defects are required for every grade. "None" is a fine answer for
           an item in good shape — but it has to be said, not left blank. */
        $defects = (string) $input['defects'];

        if ($defects === '') {
            $errors['defects'] = 'Describe any faults, scratches or missing parts — or write "None that I know of".';
        } elseif (mb_strlen($defects) > 1000) {
            $errors['defects'] = 'Keep this under 1000 characters.';
        } elseif (in_array($input['item_condition'], ['fair', 'poor'], true)
                  && (mb_strlen($defects) < 10 || self::saysNone($defects))) {
            $errors['defects'] = 'You graded this item ' . condition_label((string) $input['item_condition'])
                . ', so say what the faults are. That is what the grade means.';
        }

        if (!array_key_exists((string) $input['item_age'], Listing::AGES)) {
            $errors['item_age'] = 'Say roughly how old the item is.';
        }

        if (!array_key_exists((string) $input['usage_level'], Listing::USAGE)) {
            $errors['usage_level'] = 'Say how much the item has been used.';
        } elseif ($input['item_condition'] === 'new' && $input['usage_level'] !== 'unused') {
            /* The grade and the usage have to agree, or the summary contradicts itself. */
            $errors['usage_level'] = 'A New item has never been used. Choose "Never used", or grade it Like new.';
        }

        if (mb_strlen((string) $input['warranty_info']) > 255) {
            $errors['warranty_info'] = 'Keep the warranty details under 255 characters.';
        }

        if ($input['title'] === '') {
            $errors['title'] = 'Give the item a title.';
        } elseif (mb_strlen((string) $input['title']) > 150) {
            $errors['title'] = 'Keep the title under 150 characters.';
        }

        if ($input['description'] === '') {
            $errors['description'] = 'Describe the item so people know what they are asking for.';
        } elseif (mb_strlen((string) $input['description']) < 20) {
            $errors['description'] = 'Add a little more detail — at least 20 characters.';
        }

        if (!in_array($input['listing_type'], Listing::TYPES, true)) {
            $errors['listing_type'] = 'Choose how you want to offer this item.';
        }

        if (!in_array($input['item_condition'], Listing::CONDITIONS, true)) {
            $errors['item_condition'] = "Choose the item's condition.";
        }

        if ($input['category_id'] !== null && Category::find((int) $input['category_id']) === null) {
            $errors['category_id'] = 'Choose a category from the list.';
        }

        // Price is required for selling and renting, ignored for the free types.
        if (in_array($input['listing_type'], ['sell', 'rent'], true)) {
            $raw = (string) $input['price_raw'];

            if ($raw === '') {
                $errors['price'] = $input['listing_type'] === 'rent'
                    ? 'Enter the rent per day.'
                    : 'Enter the asking price.';
            } elseif (!is_numeric($raw) || (float) $raw < 0) {
                $errors['price'] = 'Enter a valid amount.';
            } elseif ((float) $raw > 99999999) {
                $errors['price'] = 'That price is too large.';
            } else {
                $input['price'] = round((float) $raw, 2);
            }
        }

        /* How many: sales and donations can offer several of one item;
           rentals and loans are always one. Blank means one. */
        if (has_quantity((string) $input['listing_type'])) {
            $raw = trim((string) $input['quantity_raw']);

            if ($raw === '') {
                $input['quantity'] = 1;
            } elseif (!ctype_digit($raw) || (int) $raw < 1) {
                $errors['quantity'] = 'Enter how many you have — a whole number, 1 or more.';
            } elseif ((int) $raw > Listing::MAX_QUANTITY) {
                $errors['quantity'] = 'The most one listing can offer is ' . Listing::MAX_QUANTITY . '.';
            } else {
                $input['quantity'] = (int) $raw;
            }
        } else {
            $input['quantity'] = 1;
        }

        return $errors;
    }

    /**
     * Tell the people with a pending request on this listing that its status
     * changed — reserved, gone, hidden, or back on offer — so nobody waits on
     * an item that is no longer there, or misses one that has come back.
     *
     * @param array<string, mixed> $before The listing as it was.
     */
    private function announceStatusChange(array $before, string $status, bool $hidden): void
    {
        $wasHidden = (int) $before['is_hidden'] === 1;

        if ($status === $before['status'] && $hidden === $wasHidden) {
            return;
        }

        $title = (string) $before['title'];

        [$heading, $text] = match (true) {
            $hidden && !$wasHidden    => ['Listing paused', 'The owner has hidden "' . $title . '" for now. Your request is still with them.'],
            $status === 'completed'   => ['Item no longer available', 'The owner marked "' . $title . '" as gone.'],
            $status === 'reserved'    => ['Item reserved', 'The owner marked "' . $title . '" as reserved. Your request stays open.'],
            default                   => ['Item available again', '"' . $title . '" is available again. Your request is still with the owner.'],
        };

        $waiting = Database::all(
            "SELECT request_id, requester_id FROM requests WHERE listing_id = ? AND status = 'pending'",
            [(int) $before['listing_id']]
        );

        foreach ($waiting as $row) {
            Notification::raise((int) $row['requester_id'], 'listing', $heading, $text, '/requests/' . (int) $row['request_id']);
        }
    }

    /**
     * Does this defects text just say there are none?
     */
    private static function saysNone(string $text): bool
    {
        return (bool) preg_match(
            '/^\s*(none|no|nil|n\/a|na|nothing|no defects?|no faults?|none that i know of)\s*[.!]?\s*$/i',
            $text
        );
    }

    /**
     * How many photos were chosen in this submission. Counts files the
     * browser actually sent, before they are checked as images.
     */
    private function submittedImageCount(): int
    {
        $count = 0;

        foreach (Request::files('images') as $file) {
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Store the optional proof-of-purchase photo.
     *
     * @return array{0: string|null, 1: string|null} [path, error]
     */
    private function storeProof(): array
    {
        $file = Request::file('proof');

        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }

        $result = Upload::image($file);

        return $result['ok'] ? [(string) $result['path'], null] : [null, (string) $result['error']];
    }

    /**
     * The free text a member wrote, which is what the content filter reads.
     *
     * @param array<string, mixed> $listing
     */
    private function listingText(array $listing): string
    {
        return implode("\n", [
            (string) ($listing['title'] ?? ''),
            (string) ($listing['description'] ?? ''),
            (string) ($listing['defects'] ?? ''),
            (string) ($listing['warranty_info'] ?? ''),
        ]);
    }

    /**
     * Run the content filter over a listing and act on what it finds.
     *
     *   clear    nothing to do
     *   flagged  stays public; administrators are asked to look
     *   held     kept out of Browse until an administrator decides
     *
     * Then checks whether this owner now shows a pattern worth flagging.
     *
     * @param  array<string, mixed> $input
     * @param  array<string, mixed> $owner
     * @return string the level applied
     */
    private function moderate(int $listingId, array $input, array $owner, bool $isNew): string
    {
        $result = ContentFilter::check([
            (string) $input['title'],
            (string) $input['description'],
            (string) $input['defects'],
            (string) $input['warranty_info'],
        ]);

        if ($result['level'] === 'clear') {
            Listing::update($listingId, ['moderation_status' => 'clear', 'moderation_note' => null]);

            return 'clear';
        }

        $note = ContentFilter::describe($result);

        Listing::update($listingId, [
            'moderation_status' => $result['level'],
            'moderation_note'   => $note,
            'flagged_at'        => date('Y-m-d H:i:s'),
        ]);

        Notification::notifyAdmins(
            ($result['level'] === 'held' ? 'Listing held for review: ' : 'Listing flagged: ')
                . excerpt((string) $input['title'], 60),
            ($isNew ? 'New listing' : 'Edited listing') . ' by ' . ($owner['name'] ?? 'a member') . '. ' . $note,
            '/admin/moderation'
        );

        if ($result['level'] === 'held') {
            Notification::raise(
                (int) ($owner['user_id'] ?? 0),
                'system',
                'Your listing is waiting for review',
                '"' . excerpt((string) $input['title'], 60) . '" mentions something NexUse does not normally allow ('
                    . implode(', ', $result['reasons']) . '). An administrator will check it shortly.',
                '/listings/' . $listingId
            );
        }

        UserFlag::check((int) ($owner['user_id'] ?? 0));

        return $result['level'];
    }

    /**
     * Store uploaded images against a listing, up to the per-listing cap.
     *
     * @return list<string> Warnings for files that could not be stored.
     */
    private function storeImages(int $listingId, int $existingCount): array
    {
        $warnings = [];
        $files    = Request::files('images');

        if (empty($files)) {
            return $warnings;
        }

        $room  = max(0, ListingImage::MAX_PER_LISTING - $existingCount);
        $files = array_slice($files, 0, $room);
        $index = 0;

        foreach ($files as $file) {
            $result = Upload::image($file);

            if ($result['ok']) {
                ListingImage::attach(
                    $listingId,
                    (string) $result['path'],
                    $existingCount === 0 && $index === 0
                );
                $index++;
            } else {
                $warnings[] = $file['name'] . ': ' . $result['error'];
            }
        }

        return $warnings;
    }

    /**
     * Remove one image and promote a replacement if it was the main one.
     */
    private function removeImage(int $listingId): never
    {
        $imageId = Request::postInt('image_id', 0) ?? 0;
        $image   = ListingImage::findForListing($imageId, $listingId);

        if ($image !== null && ListingImage::countForListing($listingId) <= 1) {
            $this->flash('error', 'A listing needs at least one photo. Add another before removing this one.');
            $this->redirect('/listings/' . $listingId . '/edit');
        }

        if ($image !== null) {
            ListingImage::delete($imageId);
            Upload::delete((string) $image['image_path']);

            if ((int) $image['is_primary'] === 1) {
                ListingImage::promoteFirst($listingId);
            }

            $this->flash('success', 'Image removed.');
        }

        $this->redirect('/listings/' . $listingId . '/edit');
    }
}
