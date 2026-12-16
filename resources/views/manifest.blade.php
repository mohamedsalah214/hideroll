{!! json_encode([
    'name' => config('app.name'),
    'short_name' => config('app.name'),
    'start_url' => route('photos', absolute: false),
    'scope' => '/',
    'display' => 'standalone',
    'background_color' => '#0e0b19',
    'theme_color' => '#0e0b19',
    'icons' => [['src' => asset('favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any maskable']],
    'shortcuts' => [
        ['name' => __('Photos'), 'url' => route('photos', absolute: false)],
        ['name' => __('Authenticator'), 'url' => '/codes'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) !!}
