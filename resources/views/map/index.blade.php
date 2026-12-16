<x-layouts.app :title="__('Map')">
    <div x-data="mapPage(@js(['url' => config('hideroll.map.tiles'), 'attribution' => config('hideroll.map.attribution')]))">
        <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">

        <div class="mb-6">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ __('Map') }}</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400"><span x-text="countLabel()"></span> · {{ __('Places are read from your photos on this device.') }}</p>
        </div>

        <div class="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <div x-ref="map" class="z-0 h-[70vh] overflow-hidden rounded-2xl border border-slate-200 dark:border-white/10"></div>

            <aside class="panel max-h-[70vh] overflow-y-auto p-3">
                <p x-show="!selected.length" class="p-4 text-center text-sm text-slate-500">{{ __('Pick a place on the map to see its photos.') }}</p>
                <div class="grid grid-cols-3 gap-1">
                    <template x-for="item in selected" :key="item.id">
                        <button type="button" class="tile rounded-md" @click="show(item)">
                            <img alt="" class="opacity-0" x-init="thumb($el, item)">
                        </button>
                    </template>
                </div>
            </aside>
        </div>

        <template x-if="open">
            <div class="fixed inset-0 z-[80] flex items-center justify-center bg-black" @click.self="open = null" @keydown.escape.window="open = null">
                <button type="button" class="absolute start-3 top-3 btn btn-icon text-white hover:bg-white/10" @click="open = null"><i class="bi bi-x-lg"></i></button>
                <template x-if="original && !open.meta.type.startsWith('video/')"><img :src="original" class="max-h-dvh max-w-full object-contain" alt=""></template>
                <template x-if="original && open.meta.type.startsWith('video/')"><video :src="original" controls autoplay class="max-h-dvh max-w-full"></video></template>
                <i x-show="!original" class="bi bi-arrow-repeat animate-spin text-3xl text-white/60"></i>
            </div>
        </template>
    </div>
</x-layouts.app>
