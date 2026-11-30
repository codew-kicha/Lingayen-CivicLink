<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Philippine time: times show as Lingayen reads them, and "today" begins
    | at local midnight. Times saved before this change were moved forward
    | 8 hours by the 2026_11_30_120000_store_times_in_philippine_time migration.
    |
    */

    'timezone' => env('APP_TIMEZONE', 'Asia/Manila'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Demo data (thesis defense)
    |--------------------------------------------------------------------------
    |
    | The seeder's demo accounts use DatabaseSeeder::DEMO_PASSWORD on a development computer. On a
    | live server it refuses to run unless ALLOW_DEMO_DATA=true and DEMO_PASSWORD holds a private
    | password, which every demo account then uses. Wipe the demo data before real use.
    |
    */

    'allow_demo_data' => (bool) env('ALLOW_DEMO_DATA', false),

    /*
    | Some hosts patch PHP in place without raising its version number (Hostinger announced its
    | PHP2Shell fix this way in October 2026). Set PHP_PATCHED_BY_HOST=true only after the host has
    | confirmed the fix; System check then accepts the older number and says why.
    */

    'php_patched_by_host' => (bool) env('PHP_PATCHED_BY_HOST', false),

    /*
    | "Add PESO admin" on the Accounts page. Off: the button is hidden and its pages answer 404, so
    | the office runs with its one administrator. Set FEATURE_ADD_ADMIN=true to bring it back.
    | `php artisan app:create-admin` on the server works either way.
    */

    'admin_invites' => (bool) env('FEATURE_ADD_ADMIN', false),
    'demo_password' => env('DEMO_PASSWORD'),

];
