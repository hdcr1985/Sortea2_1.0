<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| Public registration anti-abuse configuration
|--------------------------------------------------------------------------
| Layered protection for the public sign-up form. The guard runs before the
| user row is created and before any PushMasters notification is emitted.
|
| Optional CAPTCHA fallback:
|   REGISTRATION_CAPTCHA_PROVIDER=turnstile
|   TURNSTILE_SITE_KEY=...
|   TURNSTILE_SECRET_KEY=...
|
| The primary configuration lives in Configuración General (database), where
| the secret is stored encrypted. These environment values are used only when
| the database keys are empty, so existing deployments keep working while the
| administrator migrates the credentials from the UI.
|--------------------------------------------------------------------------
*/

$config['registration'] = [
    // Minimum time between rendering the form and submitting it.
    'min_seconds' => 3,
    'max_seconds' => 3600,

    // Hidden field that must stay empty. Bots usually fill every input.
    'honeypot_field' => 'website',

    // Registration limits based on successful attempts.
    'max_per_ip_hour'      => 5,
    'max_per_ip_day'       => 15,
    'max_per_email_day'    => 1,
    'max_blocked_per_10min'=> 20,

    // Domains treated as disposable, temporary or reserved. Subdomains are
    // also blocked (for example user@mail.merepost.com).
    'disposable_domains' => [
        'merepost.com',
        'guerrillamail.com',
        'guerrillamailblock.com',
        'guerrillamail.info',
        'guerrillamail.biz',
        'guerrillamail.de',
        'guerrillamail.net',
        'guerrillamail.org',
        'spam4.me',
        'mailinator.com',
        'mailinator.net',
        'mailinator2.com',
        'notmailinator.com',
        'reallymymail.com',
        'yopmail.com',
        'yopmail.fr',
        'yopmail.net',
        'cool.fr.nf',
        'jetable.org',
        'trashmail.com',
        'trashmail.net',
        'trashmail.org',
        'trashmail.me',
        'trashmail.io',
        'trashmail.at',
        'trashmail.xyz',
        'dispostable.com',
        'getnada.com',
        'nada.email',
        'temp-mail.org',
        'temp-mail.io',
        'tempmail.com',
        'tempmail.net',
        'tempmail.org',
        'tempmailo.com',
        '10minutemail.com',
        '10minutemail.net',
        '20minutemail.com',
        'maildrop.cc',
        'mailnesia.com',
        'mintemail.com',
        'mytemp.email',
        'spambox.us',
        'throwawaymail.com',
        'fakeinbox.com',
        'emailondeck.com',
        'moakt.com',
        'mohmal.com',
        'tmail.ws',
        '1secmail.com',
        '1secmail.net',
        '1secmail.org',
        'sharklasers.com',
        'grr.la',
        'emailhub.kr',
        'minitts.net',
        'opayq.com',
        'toaik.com',
        // Reserved / test domains.
        'example.com',
        'example.org',
        'example.net',
        'test.com',
        'localhost',
        'invalid',
    ],

    // Optional Turnstile / hCaptcha-compatible provider. Only Turnstile is
    // wired in the view; other providers can be added without changing the
    // server-side guard contract.
    'captcha' => [
        'provider'           => env_value('REGISTRATION_CAPTCHA_PROVIDER', ''),
        'turnstile_site_key' => env_value('TURNSTILE_SITE_KEY', ''),
        'turnstile_secret'   => env_value('TURNSTILE_SECRET_KEY', ''),
    ],
];
