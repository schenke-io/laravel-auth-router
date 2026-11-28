## Configuration

There is no special configuration file; all setup is done via `config/services.php`.

### Standard Socialite Drivers

To make a standard Socialite driver stateless, add a `stateless` key in its `config/services.php` section:

```php
// config/services.php
'google' => [
    'client_id' => env('GOOGLE_CLIENT_ID'),
    'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    'stateless' => true
],
```

### WorkOS Drivers

WorkOS drivers require an `api_key`, `client_id`, and `client_secret`:

```php
// config/services.php
'workos' => [
    'api_key' => env('WORKOS_API_KEY'),
    'client_id' => env('WORKOS_CLIENT_ID'),
    'client_secret' => env('WORKOS_CLIENT_SECRET'),
],

'whatsapp' => [
    'api_key' => env('WHATSAPP_API_KEY'),
    'approved_emails' => env('WHATSAPP_APPROVED_EMAILS'),
],

'logto' => [
    'base_url' => env('LOGTO_BASE_URL', env('LOGTO_ENDPOINT')),
    'client_id' => env('LOGTO_CLIENT_ID', env('LOGTO_APP_ID')),
    'client_secret' => env('LOGTO_CLIENT_SECRET', env('LOGTO_APP_SECRET')),
    'prompt' => env('LOGTO_PROMPT'), // optional
    'extra_params' => [], // optional additional authorization parameters
]
```

Logto authentication uses the `socialiteproviders/logto` Socialite driver; the former `logto/sdk` package is no longer used. Existing configuration arrays using `endpoint`, `app_id`, and `app_secret` remain supported. The package adds the callback URL automatically and uses the `openid`, `profile`, and `email` scopes with state validation and PKCE by default.

The provider obtains the user profile from Logto's `/oidc/me` endpoint using the access token. It does not validate an ID token. The package's authenticated `POST /logout` route redirects to `/oidc/session/end` with the configured client ID and the application's home URL as the post-logout redirect.

### Impersonation

You can enable impersonation using the `canImpersonate()` method on the fluent builder. It accepts an optional gate name that must be passed for a user to start impersonating others.

```php
Route::authRouter(['google'])
    ->canImpersonate('admin')
    ->register();
```

### Fallback for missing user names

If a provider returns no user name, you can define a fallback strategy using `defaultName()`.

```php
Route::authRouter(['google'])
    ->defaultName('email-local')
    ->register();
```

The following strategies are available:

- `'email-local'`: Uses the local part of the email address (before the `@`).
- A custom string: Uses this string as the name.
- A `Closure`: Receives a `UserData` object and must return a string. **Note:** Using a Closure will prevent Laravel's route caching.
