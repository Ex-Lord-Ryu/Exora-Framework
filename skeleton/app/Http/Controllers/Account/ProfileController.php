<?php

namespace App\Http\Controllers\Account;

use App\Support\ActivityLog;
use App\Support\EmailChangedMail;
use App\Support\VerificationMail;
use Exora\Auth\EmailVerification;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\Image\Image;
use Exora\Image\ImageException;
use Exora\View\View;
use Psr\Http\Message\UploadedFileInterface;

class ProfileController extends AccountController
{
    /** Largest photo accepted. With gd it is shrunk before being stored. */
    private const PHOTO_BYTES = 10 * 1024 * 1024;

    /** Largest photo stored as it is, when gd is not available. */
    private const PLAIN_PHOTO_BYTES = 2 * 1024 * 1024;

    /**
     * The real limit: ours, or what php.ini allows if that is less.
     */
    private static function photoLimit(): int
    {
        $ours = Image::available() ? self::PHOTO_BYTES : self::PLAIN_PHOTO_BYTES;
        $php = ini_parse_quantity((string) ini_get('upload_max_filesize'));

        return $php > 0 ? min($ours, $php) : $ours;
    }

    private static function photoMegabytes(): int
    {
        return intdiv(self::photoLimit(), 1024 * 1024);
    }

    public function edit(): View
    {
        return view('account.profile', ['user' => $this->user(), 'photoMegabytes' => self::photoMegabytes()]);
    }

    public function update(Request $request, EmailVerification $verification): Response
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
            try {
                $changes['avatar'] = Image::from($photo)->cover(512, 512)->format('jpg')->store('avatars', storage());
            } catch (ImageException) {
                $this->fail('avatar', __('This photo cannot be read. Try another one.'));
            }
        }

        $old = $user->avatar;
        $this->userRow()->update($changes);

        if ($photo !== null && is_string($old) && $old !== '') {
            storage()->delete($old);
        }

        if ($emailChanged) {
            // A reset link sent to the old address must stop working.
            $this->table((string) config('auth.reset_table', 'password_reset_tokens'))->where('email', '=', $user->email)->delete();
            $this->table((string) config('auth.verification_table', 'email_verification_tokens'))->where('email', '=', $user->email)->delete();

            EmailChangedMail::send((string) $user->email, (string) $data['email']);

            // The new address has not been proven yet.
            $verification->reset($user);

            if ($verification->enabled()) {
                VerificationMail::send($verification, (string) $data['email']);
            }
        }

        ActivityLog::record($id, $emailChanged ? 'email' : 'profile', $request);

        return $this->back('/profile', __('Profile saved.'));
    }

    public function photo(): Response
    {
        $path = $this->user()->avatar;
        $contents = is_string($path) && $path !== '' ? storage()->get($path) : null;

        if ($contents === null) {
            return Response::make('', 404);
        }

        return Response::make($contents, 200, [
            'Content-Type' => (string) storage()->mimeType((string) $path),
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

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > self::photoLimit()) {
            $this->fail('avatar', __('The photo may be :size MB at most.', ['size' => self::photoMegabytes()]));
        }

        validate(['avatar' => $file], ['avatar' => 'file|mimes:jpg,jpeg,png,webp'], [
            'avatar.mimes' => __('The photo must be a JPG, PNG, or WebP image.'),
        ]);

        return $file;
    }
}
