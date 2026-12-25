<?php
/**
 * NexUse — profiles.
 *
 * MVC layer: Controller.
 * Module owner: Member 3 (supporting the reviews module).
 */

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Core\Upload;
use App\Models\Complaint;
use App\Models\Follow;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\Notification;
use App\Models\Review;
use App\Models\Trust;
use App\Models\User;

class ProfileController extends Controller
{
    /**
     * Why people close an account.
     *
     * Kept here rather than in the view so the list the form offers and the list
     * the controller accepts are the same list, and an administrator reading the
     * notification sees wording that has not been retyped.
     */
    public const CLOSE_REASONS = [
        'finished'   => 'I have finished using NexUse',
        'nothing'    => 'I did not find what I was looking for',
        'moved'      => 'I have moved, or I am leaving the area',
        'too_busy'   => 'Too many messages or notifications',
        'bad'        => 'I had a bad experience with another member',
        'privacy'    => 'I would rather my details were not stored',
        'other'      => 'Something else',
    ];

    /**
     * The signed-in user's own profile and activity summary.
     */
    public function show(): void
    {
        $user   = Auth::requireLogin();
        $userId = (int) $user['user_id'];

        $this->view('profile.show', [
            'pageTitle' => 'My profile',
            'navActive' => 'profile',
            'user'      => $user,
            'rating'    => User::rating($userId),
            'trust'     => Trust::forUser($userId) ?? Trust::refresh($userId),
            'reviews'   => Review::about($userId),
            'history'   => ItemRequest::historyFor($userId),
            'following' => Follow::following($userId),
            'followers' => Follow::followerCount($userId),
            'summary'   => [
                'listings'   => Listing::count('user_id = ?', [$userId]),
                'available'  => Listing::count("user_id = ? AND status = 'available'", [$userId]),
                'sent'       => ItemRequest::count('requester_id = ?', [$userId]),
                'received'   => ItemRequest::count('owner_id = ?', [$userId]),
                'completed'  => ItemRequest::count(
                    "status = 'completed' AND (requester_id = ? OR owner_id = ?)",
                    [$userId, $userId]
                ),
                'complaints' => Complaint::count('complainant_id = ?', [$userId]),
            ],
        ]);
    }

    /**
     * Edit your own details.
     */
    public function edit(): void
    {
        $user = Auth::requireLogin();

        if (!Request::isPost()) {
            $this->view('profile.edit', [
                'pageTitle' => 'Edit profile',
                'navActive' => 'profile',
                'formWidth' => true,
                'user'      => $user,
                'errors'    => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        /* The email address is deliberately not read from the form. It is the
           name a member signs in with, it is what a review, a request and a
           complaint are traced to, and it is what an administrator has on file,
           so it is fixed at registration. Ignoring the field rather than
           validating it means a hand-made POST cannot set one either. */
        $name  = Request::post('name');
        $phone = Request::post('phone');
        $city  = Request::post('city');
        $bio   = Request::post('bio');

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Enter your name.';
        } elseif (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors['name'] = 'Your name must be between 2 and 100 characters.';
        }

        if ($phone !== '' && !valid_phone($phone)) {
            $errors['phone'] = 'Enter a phone number in digits, such as 0771234567, or leave it blank.';
        }

        if (mb_strlen($bio) > 500) {
            $errors['bio'] = 'Keep your description under 500 characters.';
        }

        /* Profile picture. Validated by Core\Upload exactly like a listing
           photo — same 2 MB cap, same getimagesize() check, same random name. */
        $avatarPath   = null;
        $removeAvatar = Request::post('remove_avatar') !== '';
        $avatarFile   = Request::file('avatar');

        if ($avatarFile !== null && ($avatarFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $result = Upload::image($avatarFile);

            if (!$result['ok']) {
                $errors['avatar'] = (string) $result['error'];
            } else {
                $avatarPath = (string) $result['path'];
            }
        }

        if (!empty($errors)) {
            // A picture that passed validation but cannot be saved alongside the
            // rest of the form would otherwise be orphaned on disk.
            if ($avatarPath !== null) {
                Upload::delete($avatarPath);
            }

            $this->redirectWithErrors('/profile/edit', $errors);
        }

        User::update((int) $user['user_id'], [
            'name'  => $name,
            'phone' => $phone !== '' ? $phone : null,
            'city'  => $city !== '' ? $city : null,
            'bio'   => $bio !== '' ? $bio : null,
            // Notifications always appear in the app; this only stops the email copies.
            'email_notifications' => Request::post('email_notifications') === '1' ? 1 : 0,
        ]);

        if ($avatarPath !== null) {
            User::setAvatar((int) $user['user_id'], $avatarPath);
        } elseif ($removeAvatar) {
            User::setAvatar((int) $user['user_id'], null);
        }

        $this->flash('success', 'Profile updated.');
        $this->redirect('/profile');
    }

    /**
     * Change your own password.
     */
    public function password(): void
    {
        $user = Auth::requireLogin();

        if (!Request::isPost()) {
            $this->view('profile.password', [
                'pageTitle' => 'Change password',
                'navActive' => 'profile',
                'formWidth' => true,
                'errors'    => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $current = (string) Request::raw('current_password', '');
        $new     = (string) Request::raw('password', '');
        $confirm = (string) Request::raw('password_confirm', '');

        $errors = [];

        if (!password_verify($current, (string) $user['password_hash'])) {
            $errors['current_password'] = 'That is not your current password.';
        }

        if (mb_strlen($new) < 8) {
            $errors['password'] = 'Your new password must be at least ' . PASSWORD_MIN . ' characters.';
        } elseif ($new !== $confirm) {
            $errors['password_confirm'] = 'The two passwords do not match.';
        }

        if (!empty($errors)) {
            $this->redirectWithErrors('/profile/password', $errors);
        }

        User::setPassword((int) $user['user_id'], $new);

        $this->flash('success', 'Password changed.');
        $this->redirect('/profile');
    }

    /**
     * Somebody else's public profile: their listings and their reviews.
     */
    public function publicProfile(int $id): void
    {
        /* Members-only. A member's profile carries their city, their whole
           catalogue and every review about them — enough to identify a real
           person — so a guest is sent to sign in first and returned here after. */
        Auth::requireLogin();

        $profile = User::find($id);

        if ($profile === null || $profile['status'] === 'suspended') {
            $this->notFound('That member could not be found.');
        }

        // Your own public profile is just your profile page.
        if (Auth::id() === $id) {
            $this->redirect('/profile');
        }

        $this->view('profile.public', [
            'pageTitle'    => (string) $profile['name'],
            'navActive'    => 'browse',
            'profile'      => $profile,
            'rating'       => User::rating($id),
            'trust'        => Trust::forUser($id) ?? Trust::refresh($id),
            'distribution' => Review::distributionFor($id),
            'reviews'      => Review::about($id),
            // Only what the member would see in Browse: nothing hidden, held or rejected.
            'listings'     => Listing::forUser($id, 'available', true),
            'history'      => ItemRequest::historyFor($id),
            'isFollowing'  => Follow::isFollowing((int) Auth::id(), $id),
            'followers'    => Follow::followerCount($id),
            'completed'    => ItemRequest::count(
                "status = 'completed' AND (requester_id = ? OR owner_id = ?)",
                [$id, $id]
            ),
        ]);
    }

    /**
     * Follow a member, or stop following them.
     */
    public function follow(int $id): void
    {
        $user = Auth::requireLogin();
        $this->requirePost('/users/' . $id);
        $this->verifyCsrf();

        $profile = User::find($id);

        if ($profile === null || $profile['status'] !== 'active' || $id === (int) $user['user_id']) {
            $this->notFound('That member could not be found.');
        }

        $now = Follow::toggle((int) $user['user_id'], $id);

        if ($now) {
            // In-app only: an email for every new follower would be noise.
            Notification::raise(
                $id,
                'follow',
                $user['name'] . ' is following you',
                'They will hear when you list something new.',
                '/users/' . (int) $user['user_id'],
                'none'
            );
        }

        $first = explode(' ', (string) $profile['name'])[0];
        $this->flash('success', $now
            ? 'You are following ' . $first . '. You will be notified when they list something new.'
            : 'You are no longer following ' . $first . '.');
        $this->back('/users/' . $id);
    }

    /**
     * Close my own account.
     *
     * Joining is self-service, so leaving is too. Three things happen in order,
     * and the order matters: the password is checked, the reason is passed to
     * the administrators — who will not be able to ask afterwards, because the
     * account is about to stop existing — and only then is anything deleted.
     *
     * The uploaded files go first: the rows disappear by foreign key, but the
     * files on disk would otherwise stay in assets/uploads for good.
     */
    public function deleteAccount(): void
    {
        $user   = Auth::requireLogin();
        $userId = (int) $user['user_id'];

        $this->requirePost('/profile');
        $this->verifyCsrf();

        /* Administrators cannot delete their own account. The admin accounts
           hold the platform's moderation record (deactivations, complaint
           decisions, broadcasts), and an admin leaving on their own could
           leave nobody able to reach the admin pages. */
        if ($user['role'] === 'admin') {
            $this->flash('error', 'Administrator accounts cannot be closed.');
            $this->redirect('/profile');
        }

        $reasonKey = Request::post('reason');
        $note      = trim(Request::post('reason_other'));
        $password  = (string) Request::raw('password', '');

        if (!array_key_exists($reasonKey, self::CLOSE_REASONS)) {
            $this->flash('error', 'Choose a reason before closing your account.');
            $this->redirect('/profile#close-account');
        }

        if ($reasonKey === 'other' && mb_strlen($note) < 4) {
            $this->flash('error', 'Tell us briefly what the reason is.');
            $this->redirect('/profile#close-account');
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $this->flash('error', 'That password is not right. Your account has not been touched.');
            $this->redirect('/profile#close-account');
        }

        /* Tell the administrators while the account still exists. The row is
           theirs, not the leaver's, so it survives the delete below. */
        $reason = self::CLOSE_REASONS[$reasonKey];
        $detail = $note !== '' ? ' — "' . excerpt($note, 200) . '"' : '';

        $administrators = array_map(
            static fn (array $a): int => (int) $a['user_id'],
            User::search('', 'admin', 'active')
        );

        foreach ($administrators as $adminId) {
            /* raise() rather than raiseMany(), because this one carries a link
               to the user list, and raiseMany() does not take one. */
            Notification::raise(
                $adminId,
                'system',
                'Account closed: ' . $user['name'],
                $user['name'] . ' (' . $user['email'] . ') closed their account. Reason: '
                    . $reason . $detail,
                '/admin/users'
            );
        }

        Upload::deleteMany(User::filePathsFor($userId));

        // Listings, requests, reviews, messages and notifications cascade.
        User::delete($userId);
        Auth::logout();

        $this->flash('success', 'Your account is closed and your listings have been removed. Thank you for using NexUse.');
        $this->redirect('/');
    }
}
