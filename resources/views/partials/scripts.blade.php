{{-- Settings and translations for the JavaScript app. --}}
<script>
    window.Hideroll = @js([
        'name' => config('app.name'),
        'locale' => app()->getLocale(),
        'user' => auth()->user() ? \App\Http\Controllers\Api\AuthController::profileOf(auth()->user()) : null,
        'routes' => ['photos' => route('photos'), 'login' => route('login')],
        'trashDays' => config('hideroll.trash_days'),
        'i18n' => app()->getLocale() === 'en' ? (object) [] : json_decode(@file_get_contents(lang_path(app()->getLocale().'.json')) ?: '{}'),
    ]);
</script>
<script src="{{ asset('build/app.js') }}?v={{ @filemtime(public_path('build/app.js')) }}"></script>
