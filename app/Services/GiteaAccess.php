<?php

namespace App\Services;

use Illuminate\Http\Request;

class GiteaAccess
{
    private const SESSION_KEY = 'gitea.access_fingerprint';

    public function __construct(private GiteaSecretIndex $secretIndex) {}

    public function available(): bool
    {
        return $this->publicIndexAvailable() || $this->privateAccessAvailable();
    }

    public function publicIndexAvailable(): bool
    {
        return (bool) config('services.gitea.enabled') && $this->secretIndex->available();
    }

    public function privateAccessAvailable(): bool
    {
        return (bool) config('services.gitea.enabled') && (app()->isLocal() || (
            ! $this->secretIndex->enabled()
            && strlen((string) config('services.gitea.access_password')) >= 12
            && filled(config('services.gitea.token'))
        ));
    }

    public function authorized(Request $request): bool
    {
        return $this->privateAccessAvailable() && (app()->isLocal()
            || hash_equals($this->fingerprint(), (string) $request->session()->get(self::SESSION_KEY, '')));
    }

    public function attempt(Request $request, string $password): bool
    {
        if (! $this->privateAccessAvailable() || ! hash_equals((string) config('services.gitea.access_password'), $password)) {
            return false;
        }

        $request->session()->regenerate(true);
        $request->session()->put(self::SESSION_KEY, $this->fingerprint());

        return true;
    }

    public function logout(Request $request): void
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function fingerprint(): string
    {
        return hash_hmac('sha256', config('services.gitea.access_password')."\0".config('services.gitea.token'), (string) config('app.key'));
    }
}
