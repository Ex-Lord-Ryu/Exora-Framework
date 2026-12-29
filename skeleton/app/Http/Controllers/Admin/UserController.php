<?php

namespace App\Http\Controllers\Admin;

use App\Support\ActivityLog;
use App\Support\DeleteAccount;
use Exora\Auth\Authenticatable;
use Exora\Auth\Permissions;
use Exora\Auth\TwoFactor;
use Exora\Auth\UserProvider;
use Exora\Database\DB;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

/**
 * Accounts, for administrators. Nobody changes or deletes their own account
 * here, so an administrator always remains.
 */
class UserController
{
    public function index(Request $request, Permissions $permissions): View
    {
        $search = trim((string) $request->query('q', ''));
        $query = DB::table((string) config('auth.table', 'users'))->orderBy('id', 'desc');

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereContains('name', $search)->orWhereContains('email', $search);
            });
        }

        return view('admin.users.index', [
            'users' => $query->paginate(15),
            'search' => $search,
            'roles' => $permissions->roles(),
            'self' => $request->getAttribute('user')->getAuthIdentifier(),
        ]);
    }

    public function role(Request $request, UserProvider $users, Permissions $permissions, int $id): Response
    {
        $user = $this->other($request, $users, $id);
        // Only a role that exists (php exora role:grant).
        $role = (string) $request->input('role');
        $role = in_array($role, $permissions->roles(), true) ? $role : 'user';

        DB::table((string) config('auth.table', 'users'))->where('id', '=', $id)->update(['role' => $role]);
        ActivityLog::record($user->getAuthIdentifier(), 'role', null);

        return $this->done(__('Saved.'));
    }

    public function destroy(Request $request, UserProvider $users, TwoFactor $twoFactor, int $id): Response
    {
        DeleteAccount::delete($this->other($request, $users, $id), $twoFactor);

        return $this->done(__('Deleted.'));
    }

    private function other(Request $request, UserProvider $users, int $id): Authenticatable
    {
        if ((string) $request->getAttribute('user')->getAuthIdentifier() === (string) $id) {
            throw new \Exora\Auth\AccessDeniedHttpException('Use your own account pages for that.');
        }

        return $users->retrieveById($id) ?? throw new NotFoundHttpException();
    }

    private function done(string $message): Response
    {
        session()->flash('status', $message);

        return Response::redirect('/admin/users');
    }
}
