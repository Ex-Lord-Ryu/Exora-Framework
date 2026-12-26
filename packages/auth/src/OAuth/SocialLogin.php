<?php

declare(strict_types=1);

namespace Exora\Auth\OAuth;

use Exora\Http\Client\ConnectionException;
use Exora\Http\Client\Http;
use Exora\Session\Session;

/**
 * "Sign in with Google" and "Sign in with GitHub": the OAuth 2 authorization
 * code flow with a one-time state and PKCE. A service is offered once its
 * client id and secret are in config "auth.social".
 *
 *   return Response::redirect($social->begin('google'));
 *   // ... and at the address the service sends the visitor back to:
 *   $who = $social->finish('google', $request->query());
 */
class SocialLogin
{
    private const KEY = '_oauth';

    /** Seconds to finish signing in at the other service. */
    private const SECONDS = 600;

    private const SERVICES = [
        'google' => [
            'label' => 'Google',
            'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token' => 'https://oauth2.googleapis.com/token',
            'scope' => 'openid email profile',
        ],
        'github' => [
            'label' => 'GitHub',
            'authorize' => 'https://github.com/login/oauth/authorize',
            'token' => 'https://github.com/login/oauth/access_token',
            'scope' => 'read:user user:email',
        ],
    ];

    /**
     * @param array<mixed> $credentials config "auth.social": name => [client_id, client_secret]
     */
    public function __construct(
        private readonly Session $session,
        private readonly array $credentials,
        private readonly string $appUrl,
    ) {
    }

    /**
     * @return array<string, string> the services that are set up: name => label
     */
    public function enabled(): array
    {
        $enabled = [];

        foreach (self::SERVICES as $name => $service) {
            if ($this->credential($name, 'client_id') !== '' && $this->credential($name, 'client_secret') !== '') {
                $enabled[$name] = $service['label'];
            }
        }

        return $enabled;
    }

    public function label(string $provider): string
    {
        return self::SERVICES[$provider]['label'] ?? $provider;
    }

    /**
     * The address to register at the service as the callback (redirect URI).
     */
    public function callbackUrl(string $provider): string
    {
        return rtrim($this->appUrl, '/') . '/auth/' . $provider . '/callback';
    }

    /**
     * The address to send the visitor to.
     *
     * @param array<string, mixed> $context handed back by finish()
     */
    public function begin(string $provider, array $context = []): string
    {
        $service = $this->service($provider);
        $state = bin2hex(random_bytes(20));
        $verifier = bin2hex(random_bytes(32));

        $this->session->put(self::KEY, [
            'provider' => $provider,
            'state' => $state,
            'verifier' => $verifier,
            'context' => $context,
            'expires' => time() + self::SECONDS,
        ]);

        return $service['authorize'] . '?' . http_build_query([
            'client_id' => $this->credential($provider, 'client_id'),
            'redirect_uri' => $this->callbackUrl($provider),
            'response_type' => 'code',
            'scope' => $service['scope'],
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /**
     * @param mixed $query the query string of the callback
     */
    public function finish(string $provider, mixed $query): OAuthUser
    {
        $service = $this->service($provider);
        // Used once, whether it works or not.
        $pending = $this->session->pull(self::KEY);
        $query = is_array($query) ? $query : [];
        $state = $query['state'] ?? null;
        $code = $query['code'] ?? null;

        if (
            !is_array($pending)
            || $pending['provider'] !== $provider
            || $pending['expires'] < time()
            || !is_string($state)
            || !hash_equals((string) $pending['state'], $state)
        ) {
            throw new OAuthException("Sign-in with {$provider}: the state does not match this visitor.");
        }

        if (!is_string($code) || $code === '') {
            throw new OAuthException("Sign-in with {$provider}: no code, the visitor may have refused.");
        }

        try {
            $token = Http::asForm()->timeout(15)->withHeaders(['Accept' => 'application/json'])->post($service['token'], [
                'client_id' => $this->credential($provider, 'client_id'),
                'client_secret' => $this->credential($provider, 'client_secret'),
                'code' => $code,
                'code_verifier' => (string) $pending['verifier'],
                'grant_type' => 'authorization_code',
                'redirect_uri' => $this->callbackUrl($provider),
            ]);
            $access = $token->json('access_token');

            if (!$token->successful() || !is_string($access) || $access === '') {
                $reason = $token->json('error');

                throw new OAuthException("Sign-in with {$provider}: no access token (" . (is_string($reason) ? $reason : 'HTTP ' . $token->status()) . ').');
            }

            $context = is_array($pending['context']) ? $pending['context'] : [];

            return $provider === 'google' ? $this->google($access, $context) : $this->github($access, $context);
        } catch (ConnectionException $e) {
            throw new OAuthException("Sign-in with {$provider}: " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function google(string $token, array $context): OAuthUser
    {
        $info = $this->read('https://openidconnect.googleapis.com/v1/userinfo', $token);
        $verified = in_array($info['email_verified'] ?? false, [true, 'true'], true);

        return $this->user('google', $info['sub'] ?? null, $verified ? ($info['email'] ?? null) : null, $info['name'] ?? null, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function github(string $token, array $context): OAuthUser
    {
        $info = $this->read('https://api.github.com/user', $token);
        $email = null;

        // The profile may show any address; only this list says what is verified.
        foreach ($this->read('https://api.github.com/user/emails', $token) as $row) {
            if (is_array($row) && ($row['primary'] ?? false) === true && ($row['verified'] ?? false) === true) {
                $email = $row['email'] ?? null;
            }
        }

        return $this->user('github', $info['id'] ?? null, $email, $info['name'] ?? $info['login'] ?? null, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function user(string $provider, mixed $id, mixed $email, mixed $name, array $context): OAuthUser
    {
        if ((!is_string($id) && !is_int($id)) || (string) $id === '') {
            throw new OAuthException("Sign-in with {$provider}: the answer has no user id.");
        }

        $email = is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? mb_strtolower($email) : null;
        $name = is_string($name) && trim($name) !== '' ? trim($name) : explode('@', (string) $email)[0];

        return new OAuthUser($provider, (string) $id, $email, mb_substr($name, 0, 100), $context);
    }

    /**
     * @return array<mixed>
     */
    private function read(string $url, string $token): array
    {
        $response = Http::withToken($token)->timeout(15)->get($url);
        $data = $response->json();

        if (!$response->successful() || !is_array($data)) {
            throw new OAuthException("Sign-in: {$url} answered HTTP {$response->status()}.");
        }

        return $data;
    }

    /**
     * @return array{label: string, authorize: string, token: string, scope: string}
     */
    private function service(string $provider): array
    {
        if (!isset($this->enabled()[$provider])) {
            throw new OAuthException("Sign-in with [{$provider}] is not set up.");
        }

        return self::SERVICES[$provider];
    }

    private function credential(string $provider, string $key): string
    {
        $value = is_array($this->credentials[$provider] ?? null) ? ($this->credentials[$provider][$key] ?? null) : null;

        return is_string($value) ? trim($value) : '';
    }
}
