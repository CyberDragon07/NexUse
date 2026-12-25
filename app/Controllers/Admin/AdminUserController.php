<?php
/**
 * NexUse — admin user management.
 *
 * MVC layer: Controller.
 * Module owner: Member 4 (supporting CRUD set, distinct from self-service sign-up).
 *
 * The `users` entity from the administrator's side:
 *   Create     → create()      an admin adds an account
 *   Read       → index(), show()
 *   Deactivate → deactivate()  temporarily, against a complaint
 *   Lift       → reactivate()
 *
 * Administrator accounts are off limits here: one administrator cannot
 * deactivate, reactivate or otherwise change another administrator's account,
 * nor their own (ProfileController also stops an admin closing their own).
 *
 * Administrators do not edit a member's details or delete accounts. A
 * member's account is theirs; deleting it would also erase the other
 * members' reviews, requests and messages with them. When a member is the
 * subject of a complaint, the administrator deactivates the account for a
 * while instead — see App\Models\AccountSuspension.
 */

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\AccountSuspension;
use App\Models\ItemRequest;
use App\Models\Listing;
use App\Models\Notification;
use App\Models\Review;
use App\Models\User;

class AdminUserController extends Controller
{
    /* ------------------------------------------------------------ READ -- */

    public function index(): void
    {
        Auth::requireAdmin();

        $keyword = Request::queryString('q');
        $role    = Request::queryString('role');
        $status  = Request::queryString('status');

        $this->view('admin.users.index', [
            'pageTitle' => 'Users',
            'navActive' => 'admin',
            'adminNav'  => 'users',
            'users'     => User::search($keyword, $role, $status),
            'keyword'   => $keyword,
            'role'      => $role,
            'status'    => $status,
            'counts'    => User::countsByRole(),
            'total'     => User::count(),
        ]);
    }

    /* ---------------------------------------------------------- CREATE -- */

    public function create(): void
    {
        Auth::requireAdmin();

        if (!Request::isPost()) {
            $this->view('admin.users.create', [
                'pageTitle' => 'Add a user',
                'navActive' => 'admin',
                'adminNav'  => 'users',
                'errors'    => Session::takeErrors(),
            ]);

            return;
        }

        $this->verifyCsrf();

        $name     = Request::post('name');
        $email    = strtolower(Request::post('email'));
        $phone    = Request::post('phone');
        $city     = Request::post('city');
        $role     = Request::post('role', 'member');
        $password = (string) Request::raw('password', '');

        $errors = [];

        if ($name === '') {
            $errors['name'] = 'Enter a name.';
        }

        if ($email === '') {
            $errors['email'] = 'Enter an email address.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'That is not a valid email address.';
        } elseif (User::emailTaken($email)) {
            $errors['email'] = 'An account already uses that address.';
        }

        if (mb_strlen($password) < PASSWORD_MIN) {
            $errors['password'] = 'The password must be at least ' . PASSWORD_MIN . ' characters.';
        }

        if (!in_array($role, ['member', 'admin'], true)) {
            $errors['role'] = 'Choose a valid role.';
        }

        if (!empty($errors)) {
            $this->redirectWithErrors('/admin/users/create', $errors);
        }

        $userId = User::create([
            'name'          => $name,
            'email'         => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'phone'         => $phone !== '' ? $phone : null,
            'city'          => $city !== '' ? $city : null,
            'role'          => $role,
            'status'        => 'active',
            // An administrator typed the address in and vouches for it.
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);

        Notification::raise(
            $userId,
            'system',
            'Your NexUse account was created',
            'An administrator created this account for you. Change your password from your profile.',
            '/profile/password'
        );

        $this->flash('success', 'Account created for ' . $name . '.');
        $this->redirect('/admin/users');
    }

    /* ------------------------------------------------------- READ ONE -- */

    /**
     * One account, read-only: details, activity, complaints that concern
     * them, and their deactivation history. Administrators do not change a
     * member's details or delete them — the member owns their account. What
     * an administrator can do is deactivate it for a while, below.
     */
    public function show(int $id): void
    {
        $admin  = Auth::requireAdmin();
        $target = User::find($id);

        if ($target === null) {
            $this->notFound('That user could not be found.');
        }

        $this->view('admin.users.show', [
            'pageTitle'   => $target['name'],
            'navActive'   => 'admin',
            'adminNav'    => 'users',
            'target'      => $target,
            'isSelf'      => (int) $target['user_id'] === (int) $admin['user_id'],
            'errors'      => Session::takeErrors(),
            'current'     => AccountSuspension::current($id),
            'history'     => AccountSuspension::history($id),
            'complaints'  => AccountSuspension::complaintsAgainst($id),
            'preselect'   => Request::queryInt('complaint'),
            'rating'      => User::rating($id),
            'activity'    => [
                'listings'   => Listing::count('user_id = ?', [$id]),
                'requests'   => ItemRequest::count('requester_id = ? OR owner_id = ?', [$id, $id]),
                'reviews'    => Review::count('reviewee_id = ?', [$id]),
            ],
        ]);
    }

    /* ----------------------------------------------- DEACTIVATE / LIFT -- */

    /**
     * Deactivate an account for a while, against a complaint that concerns
     * the member. Nothing is deleted.
     */
    public function deactivate(int $id): void
    {
        $admin = Auth::requireAdmin();
        $this->requirePost('/admin/users/' . $id);
        $this->verifyCsrf();

        $target = User::find($id);

        if ($target === null) {
            $this->notFound('That user could not be found.');
        }

        $back = '/admin/users/' . $id;

        if ($target['role'] === 'admin' || (int) $target['user_id'] === (int) $admin['user_id']) {
            $this->flash('error', 'Administrator accounts cannot be deactivated.');
            $this->redirect($back);
        }

        if ($target['status'] === 'suspended') {
            $this->flash('error', $target['name'] . ' is already deactivated.');
            $this->redirect($back);
        }

        $complaintId = (int) Request::postInt('complaint_id', 0);
        $reason      = Request::post('reason');
        $days        = (int) Request::postInt('days', -1);

        $errors = [];

        if (!AccountSuspension::complaintSupports($complaintId, $id)) {
            $errors['complaint_id'] = 'Choose the complaint this is about. A dismissed complaint cannot be used.';
        }

        if (mb_strlen($reason) < 10) {
            $errors['reason'] = 'Explain the reason in a sentence. The member is sent it.';
        }

        if (!array_key_exists($days, AccountSuspension::DURATIONS)) {
            $errors['days'] = 'Choose how long.';
        }

        if (!empty($errors)) {
            $this->redirectWithErrors($back . '?complaint=' . $complaintId, $errors);
        }

        AccountSuspension::deactivate($id, (int) $admin['user_id'], $complaintId, $reason, $days);

        $this->flash('success', $target['name'] . "'s account is deactivated"
            . ($days > 0 ? ' for ' . AccountSuspension::DURATIONS[$days] : ' until you lift it')
            . '. Their listings are hidden and their pending requests were closed.');
        $this->redirect($back);
    }

    /**
     * Lift a deactivation before its end date.
     */
    public function reactivate(int $id): void
    {
        $admin = Auth::requireAdmin();
        $this->requirePost('/admin/users/' . $id);
        $this->verifyCsrf();

        $target = User::find($id);

        if ($target === null) {
            $this->notFound('That user could not be found.');
        }

        /* One administrator never changes another administrator's account,
           nor their own, from here. */
        if ($target['role'] === 'admin' || (int) $target['user_id'] === (int) $admin['user_id']) {
            $this->flash('error', 'Administrator accounts cannot be deactivated or reactivated.');
            $this->redirect('/admin/users/' . $id);
        }

        if ($target['status'] !== 'suspended') {
            $this->flash('info', $target['name'] . ' is already active.');
            $this->redirect('/admin/users/' . $id);
        }

        $note = Request::post('note');

        AccountSuspension::reactivate($id, (int) $admin['user_id'], $note !== '' ? $note : 'Lifted early by an administrator.');

        $this->flash('success', $target['name'] . "'s account is active again.");
        $this->redirect('/admin/users/' . $id);
    }
}
