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
    /** Batas foto. upload_max_filesize di php.ini harus minimal sebesar ini. */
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
            ['name' => __('nama')],
        );

        $emailChanged = $data['email'] !== $user->email;

        if ($emailChanged) {
            $this->confirmPassword($request, 'profile_password');
        }

        $changes = ['name' => $data['name'], 'email' => $data['email'], 'updated_at' => date('Y-m-d H:i:s')];
        $photo = $this->uploadedPhoto($request);

        if ($photo !== null) {
            // Nama acak, ekstensi dari isinya, dan di luar folder public/.
            $changes['avatar'] = storage('local')->putFile('avatars', $photo);
        }

        $old = $user->avatar;
        $this->userRow()->update($changes);

        if ($photo !== null && is_string($old) && $old !== '') {
            storage('local')->delete($old);
        }

        if ($emailChanged) {
            // Tautan reset yang dikirim ke email lama tidak boleh berlaku lagi.
            $this->table((string) config('auth.reset_table', 'password_reset_tokens'))->where('email', '=', $user->email)->delete();
        }

        ActivityLog::record($id, $emailChanged ? 'email' : 'profile', $request);

        return $this->back('/profile', __('Profil disimpan.'));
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
            $this->fail('avatar', __('Foto paling besar 2 MB.'));
        }

        validate(['avatar' => $file], ['avatar' => 'file|mimes:jpg,jpeg,png,webp'], [
            'avatar.mimes' => __('Foto harus berupa gambar JPG, PNG, atau WebP.'),
        ]);

        return $file;
    }
}
