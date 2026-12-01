<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

// Server-only settings (mail password, session path...) live in .env.secrets: gitignored, so the deploy's
// `git reset --hard` never overwrites it and no password ends up in the repository. Loaded first and immutable,
// so a value here wins over the same key in the tracked .env / .env.production.
// EnvGuard: paste marks ([200~), empty values and a broken APP_KEY in this file are skipped instead of
// taking the whole site down - check with `php artisan env:check`.
require_once __DIR__.'/../app/Support/EnvGuard.php';
\App\Support\EnvGuard::loadSecrets(dirname(__DIR__).'/.env.secrets');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Member app: the society's notice / complaint / guard pages (web session, Society login)
            \Illuminate\Support\Facades\Route::middleware('web')->group(base_path('routes/member-app-society.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind CloudPanel's nginx (SSL terminates at the proxy, forwarded to
        // php-fpm over HTTP). Trust the proxy so Laravel detects HTTPS correctly -
        // needed for secure session cookies and https:// URL generation.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            \App\Http\Middleware\SwitchDatabaseConnection::class,
        ]);

        // CakePHP compares the typed credentials exactly (no trimming); Laravel already leaves 'password'
        // alone, 'username' is added so a leading/trailing space is not silently dropped either.
        $middleware->trimStrings(except: ['username']);

        // The WhatsApp providers (Interakt / K3) call the message-status webhook without a session or CSRF token.
        $middleware->validateCsrfTokens(except: ['whatsapp/webhook', 'society_bills/whatsapp_webhook']);

        // CakePHP AuthComponent::_unauthenticated(): flash authError and land on the home page (the login
        // modal opens with it); an AJAX request just gets 403.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->ajax()) {
                abort(403);
            }

            $request->session()->flash('error', 'You must be logged in to view this page.');

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
