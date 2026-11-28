<?php

namespace SchenkeIo\LaravelAuthRouter\LoginProviders;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Config;
use SchenkeIo\LaravelAuthRouter\Auth\HandlesBackChannelLogout;
use SchenkeIo\LaravelAuthRouter\Contracts\UseExclusiveInterface;
use SchenkeIo\LaravelAuthRouter\Data\RouterData;

/**
 * Class LogtoProvider
 *
 * Handles authentication via Laravel Socialite and the Logto provider.
 *
 * Main Responsibilities:
 * - Login: Redirects users to Logto for authentication.
 * - Callback: Processes the authentication response from Logto.
 * - Logout: Handles session termination and redirection.
 *
 * Usage Example:
 * ```php
 * Route::authRouter('logto')->register();
 * ```
 */
class LogtoProvider extends SocialiteProvider implements UseExclusiveInterface
{
    use HandlesBackChannelLogout;

    public function __construct(?string $name = null)
    {
        $config = config('services.logto');
        if (! is_array($config)) {
            $config = [];
        }

        $config['base_url'] = $config['base_url'] ?? $config['endpoint'] ?? null;
        $config['client_id'] = $config['client_id'] ?? $config['app_id'] ?? null;
        $config['client_secret'] = $config['client_secret'] ?? $config['app_secret'] ?? null;
        Config::set('services.logto', $config);

        parent::__construct($name);
    }

    public function env(): array
    {
        return [
            'base_url' => 'LOGTO_BASE_URL',
            'client_id' => 'LOGTO_CLIENT_ID',
            'client_secret' => 'LOGTO_CLIENT_SECRET',
        ];
    }

    protected function getScopes(): array
    {
        return ['openid', 'profile', 'email'];
    }

    protected function getAuthorizationParameters(): array
    {
        $extraParams = config('services.logto.extra_params', []);
        if (! is_array($extraParams)) {
            $extraParams = [];
        }
        if ($prompt = config('services.logto.prompt')) {
            $extraParams['prompt'] = $prompt;
        }

        return $extraParams;
    }

    protected function usesPKCE(): bool
    {
        return true;
    }

    public function logout(RouterData $routerData): ?RedirectResponse
    {
        $endpoint = rtrim((string) config('services.logto.base_url', ''), '/');
        $signOutUrl = $endpoint.'/oidc/session/end?'.http_build_query([
            'client_id' => config('services.logto.client_id'),
            'post_logout_redirect_uri' => route($routerData->routeHome),
        ]);

        return redirect($signOutUrl);
    }

    public function getIssuer(): ?string
    {
        $endpoint = config('services.logto.base_url');

        return is_string($endpoint) && $endpoint !== '' ? rtrim($endpoint, '/').'/oidc' : null;
    }
}
