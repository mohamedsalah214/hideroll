@props(['title' => null, 'heading' => null, 'subheading' => null, 'width' => null])

<!DOCTYPE html>
<html @include('partials.html-attributes')>
<head>
    @include('partials.head')
    @livewireStyles
</head>
<body class="relative min-h-screen overflow-x-hidden">
    {{-- Background: soft blobs of light, like a photo out of focus --}}
    <div aria-hidden="true" class="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
        <div class="absolute -top-40 start-1/4 size-[520px] rounded-full bg-brand-500/25 blur-[130px] dark:bg-brand-500/20"></div>
        <div class="absolute -bottom-40 end-1/4 size-[460px] rounded-full bg-fuchsia-500/20 blur-[130px] dark:bg-fuchsia-500/15"></div>
    </div>

    <div class="fixed end-4 top-4 flex gap-2">
        <x-locale-switch />
        <x-theme-toggle />
    </div>

    <main class="flex min-h-screen items-center justify-center px-4 py-12">
        <div class="w-full {{ $width ?: 'max-w-md' }}">
            <div class="mb-8 flex flex-col items-center text-center">
                <x-logo size="size-14" class="mb-4 rounded-2xl" />
                <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ $heading ?: config('app.name') }}</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $subheading ?: __('Your photos and 2FA codes, encrypted on your device') }}</p>
            </div>

            {{ $slot }}

            <p class="mt-6 flex items-center justify-center gap-1.5 text-center text-xs text-slate-500 dark:text-slate-400">
                <i class="bi bi-shield-lock"></i> {{ __('End-to-end encrypted. The server never sees your password or your photos.') }}
            </p>
        </div>
    </main>

    @include('partials.scripts')
    @livewireScripts
</body>
</html>
