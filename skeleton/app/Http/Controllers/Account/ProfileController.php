<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Support\ActivityLog;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;
use Psr\Http\Message\UploadedFileInterface;

class ProfileController extends AccountController
{
    /** Photo limit. upload_max_filesize in php.ini must be at least this. */
    private const PHOTO_BYTES = 2 * 1024 * 1024;

    public function edit(): View
    {
        return view('account.profile', ['user' => $this->user()]);
    }

    public function update(Request $request): Response
    {
        $user = $this->user();
        $id = $user->getAuthIdentifier();
        $email = $this->inputEmail($request);

        $data = validate(
            ['name' => $request->input('name'), 'email' => $email],
            ['name' => 'required|string|max:100', 'email' => 'required|email|max:255|unique:users,email,' . $id],
            [],
            ['name' => __('name')],
        );

        $emailChanged = $data['email'] !== $user->email;

        if ($emailChanged) {
            $this->confirmPassword($request, 'profile_password');
        }

        $changes = ['name' => $data['name'], 'email' => $data['email'], 'updated_at' => date('Y-m-d H:i:s')];
        $photo = $this->uploadedPhoto($request);

        if ($photo !== null) {
            // Random name, extension taken from the content, stored outside public/.
            $changes['avatar'] = storage('local')->putFile('avatars', $photo);
        }

        $old = $user->avatar;
        $this->userRow()->update($changes);

        if ($photo !== null && is_string($old) && $old !== '') {
            storage('local')->delete($old);
        }

        if ($emailChanged) {
            // A reset link sent to the old address must stop working.
            $this->table((string) config('auth.reset_table', 'password_reset_tokens'))->where('email', '=', $user->email)->delete();
        }

        ActivityLog::record($id, $emailChanged ? 'email' : 'profile', $request);

        return $this->back('/profile', __('Profile saved.'));
    }

    public function photo(): Response
    {
        $path = $this->user()->avatar;
        $contents = is_string($path) && $path !== '' ? storage('local')->get($path) : null;

        if ($contents === null) {
            return Response::make('', 404);
        }

        return Response::make($contents, 200, [
            'Content-Type' => (string) storage('local')->mimeType((string) $path),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function uploadedPhoto(Request $request): ?UploadedFileInterface
    {
        $file = $request->file('avatar');

        if (!$file instanceof UploadedFileInterface || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > self::PHOTO_BYTES) {
            $this->fail('avatar', __('The photo may be 2 MB at most.'));
        }

        validate(['avatar' => $file], ['avatar' => 'file|mimes:jpg,jpeg,png,webp'], [
            'avatar.mimes' => __('The photo must be a JPG, PNG, or WebP image.'),
        ]);

        return $file;
    }
}
