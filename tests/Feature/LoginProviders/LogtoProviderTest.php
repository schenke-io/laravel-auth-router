<?php

pest()->group('feature');

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use SchenkeIo\LaravelAuthRouter\Data\RouterData;
use SchenkeIo\LaravelAuthRouter\LoginProviders\LogtoProvider;
use Workbench\App\Models\User;

it('normalizes non-array Logto configuration before constructing the social provider', function () {
    $this->app->config->set('services.logto', 'invalid');

    $provider = new LogtoProvider('logto');

    expect(config('services.logto'))->toBe([
        'base_url' => null,
        'client_id' => null,
        'client_secret' => null,
    ])
        ->and($provider->errors())->not->toBeEmpty();
});

it('redirects with Logto scopes, state, PKCE, and extra parameters using legacy config', function () {
    $this->app->config->set('services.logto', [
        'endpoint' => 'https://logto.example.com',
        'app_id' => 'app_id',
        'app_secret' => 'app_secret',
        'prompt' => 'select_account',
        'extra_params' => ['ui_locales' => 'fr'],
    ]);

    Route::get('/dashboard', fn () => '')->name('dashboard');
    Route::get('/error', fn () => '')->name('error');
    Route::get('/home', fn () => '')->name('home');
    Route::authRouter('logto')->success('dashboard')->error('error')->home('home')->register();

    $response = $this->get('/login/logto');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($response->status())->toBe(302)
        ->and($response->headers->get('Location'))->toStartWith('https://logto.example.com/oidc/auth?')
        ->and($query['scope'])->toBe('openid profile email')
        ->and($query['prompt'])->toBe('select_account')
        ->and($query['ui_locales'])->toBe('fr')
        ->and($query['state'])->toBe(session('state'))
        ->and($query['state'])->not->toBeEmpty()
        ->and($query['code_challenge_method'])->toBe('S256')
        ->and($query['code_challenge'])->not->toBeEmpty()
        ->and(session('code_verifier'))->not->toBeEmpty();
});

it('omits extra authorization parameters when Logto extra_params is not an array', function () {
    $this->app->config->set('services.logto', [
        'base_url' => 'https://logto.example.com',
        'client_id' => 'client_id',
        'client_secret' => 'client_secret',
        'extra_params' => 'invalid',
    ]);

    Route::get('/dashboard', fn () => '')->name('dashboard');
    Route::get('/error', fn () => '')->name('error');
    Route::get('/home', fn () => '')->name('home');
    Route::authRouter('logto')->success('dashboard')->error('error')->home('home')->register();

    $response = $this->get('/login/logto');
    parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

    expect($response->status())->toBe(302)
        ->and($query['scope'])->toBe('openid profile email')
        ->and($query)->not->toHaveKey('invalid');
});

it('authenticates the Logto user through the Socialite callback with PKCE', function () {
    $this->app->config->set('services.logto', [
        'base_url' => 'https://logto.example.com',
        'client_id' => 'client_id',
        'client_secret' => 'client_secret',
    ]);
    $history = [];
    $handler = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'access_token' => 'access-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
            'scope' => 'openid profile email',
        ], JSON_THROW_ON_ERROR)),
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'sub' => 'logto-user-123',
            'name' => 'Logto User',
            'email' => 'logto@example.com',
            'username' => 'logto-user',
            'picture' => 'https://example.com/avatar.png',
        ], JSON_THROW_ON_ERROR)),
    ]));
    $handler->push(Middleware::history($history));
    $this->app->config->set('services.logto.guzzle', ['handler' => $handler]);
    $this->app->config->set('auth.providers.users.model', User::class);

    Route::get('/dashboard', fn () => '')->name('dashboard');
    Route::get('/error', fn () => '')->name('error');
    Route::get('/home', fn () => '')->name('home');
    Route::authRouter('logto')->success('dashboard')->error('error')->home('home')->register();
    $this->withSession(['state' => 'state-value', 'code_verifier' => 'verifier-value']);

    $response = $this->get('/callback/logto?code=authorization-code&state=state-value');

    expect($response->headers->get('Location'))->toBe('http://localhost/dashboard')
        ->and(Auth::check())->toBeTrue()
        ->and(Auth::user()->provider_id)->toBe('logto-user-123')
        ->and(count($history))->toBe(2)
        ->and((string) $history[0]['request']->getUri())->toBe('https://logto.example.com/oidc/token')
        ->and((string) $history[1]['request']->getUri())->toBe('https://logto.example.com/oidc/me')
        ->and($history[1]['request']->getHeaderLine('Authorization'))->toBe('Bearer access-token');

    parse_str((string) $history[0]['request']->getBody(), $tokenRequest);
    expect($tokenRequest['code_verifier'])->toBe('verifier-value');
});

it('rejects a callback with a state mismatch before contacting Logto', function () {
    $this->app->config->set('services.logto', [
        'base_url' => 'https://logto.example.com',
        'client_id' => 'client_id',
        'client_secret' => 'client_secret',
    ]);
    $history = [];
    $handler = HandlerStack::create(new MockHandler([]));
    $handler->push(Middleware::history($history));
    $this->app->config->set('services.logto.guzzle', ['handler' => $handler]);
    Route::get('/dashboard', fn () => '')->name('dashboard');
    Route::get('/error', fn () => '')->name('error');
    Route::authRouter('logto')->success('dashboard')->error('error')->home('dashboard')->register();
    $this->withSession(['state' => 'expected-state', 'code_verifier' => 'verifier-value']);

    $response = $this->get('/callback/logto?code=authorization-code&state=wrong-state');

    expect($response->headers->get('Location'))->toBe('http://localhost/error')
        ->and($response->headers->get('X-Custom-Error-Type'))->toBe('LocalAuth')
        ->and(Auth::check())->toBeFalse()
        ->and($history)->toBeEmpty();
});

it('supports the legacy endpoint configuration when building the issuer', function () {
    $this->app->config->set('services.logto', [
        'endpoint' => 'https://legacy-logto.example.com/',
        'app_id' => 'app_id',
        'app_secret' => 'app_secret',
    ]);
    $provider = new LogtoProvider('logto');

    expect($provider->getIssuer())->toBe('https://legacy-logto.example.com/oidc');
});

it('preserves Logto logout using the session end endpoint and configured client', function () {
    $this->app->config->set('services.logto', [
        'endpoint' => 'https://logto.example.com',
        'app_id' => 'app_id',
        'app_secret' => 'app_secret',
    ]);
    Route::get('/the-home-path', fn () => '')->name('the-home-route');
    app('router')->getRoutes()->refreshNameLookups();

    $provider = new LogtoProvider('logto');
    $routerData = new RouterData('dashboard', 'error', 'the-home-route', true);
    $response = $provider->logout($routerData);
    parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);

    expect(parse_url($response->getTargetUrl(), PHP_URL_PATH))->toBe('/oidc/session/end')
        ->and(parse_url($response->getTargetUrl(), PHP_URL_HOST))->toBe('logto.example.com')
        ->and($query['client_id'])->toBe('app_id')
        ->and($query['post_logout_redirect_uri'])->toBe('http://localhost/the-home-path');
});

it('requires Logto endpoint and credentials and remains an exclusive social provider', function () {
    $this->app->config->set('services.logto', [
        'base_url' => 'https://logto.example.com',
        'client_id' => 'client_id',
        'client_secret' => 'client_secret',
    ]);
    $provider = new LogtoProvider('logto');

    expect($provider->isSocial())->toBeTrue()
        ->and($provider->env())->toBe([
            'base_url' => 'LOGTO_BASE_URL',
            'client_id' => 'LOGTO_CLIENT_ID',
            'client_secret' => 'LOGTO_CLIENT_SECRET',
        ])
        ->and($provider->errors())->toBeEmpty();
});
