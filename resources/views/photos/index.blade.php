<x-layouts.app :title="$title">
    <div x-data="photosPage({ view: @js($view), album: @js($album) })"
         @keydown.window="keydown($event)"
         @dragover.prevent="dragging = view !== 'trash' && view !== 'favorites'"
         @dragleave.self="dragging = false"
         @drop.prevent="drop($event)"
         class="relative min-h-[70vh]">

        {{-- Header --}}
        <div class="mb-6 flex flex-wrap items-center gap-3">
            <div class="me-auto min-w-0">
                @if ($view === 'album')
                    <a href="{{ route('albums') }}" class="mb-1 inline-flex items-center gap-1 text-sm text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white"><i class="bi bi-arrow-left rtl:rotate-180"></i> {{ __('Albums') }}</a>
                    <div x-data="albumActions({{ (int) $album }})" class="flex flex-wrap items-center gap-2">
                        <h1 class="truncate text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white" dir="auto" x-show="!renaming" x-text="album ? album.name : '…'"></h1>
                        <form x-show="renaming" x-cloak @submit.prevent="rename" class="flex gap-2">
                            <input type="text" class="input" x-model="newName" dir="auto" @keydown.escape="renaming = false">
                            <button class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                        </form>
                        <template x-if="album && album.share">
                            <span class="chip bg-brand-500/10 text-brand-700 dark:text-brand-300"><i class="bi bi-link-45deg"></i> {{ __('Shared') }}</span>
                        </template>
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            <button type="button" class="btn btn-ghost btn-sm btn-icon" @click="open = !open" aria-label="{{ __('Album actions') }}"><i class="bi bi-three-dots"></i></button>
                            <div class="menu start-0 end-auto" x-show="open" x-cloak x-transition @click="open = false">
                                <button type="button" class="menu-item" @click="openShare()"><i class="bi bi-link-45deg"></i> {{ __('Share a link') }}</button>
                                <button type="button" class="menu-item" @click="startRename()"><i class="bi bi-pencil"></i> {{ __('Rename') }}</button>
                                <button type="button" class="menu-item text-rose-600" @click="remove()"><i class="bi bi-trash3"></i> {{ __('Delete album') }}</button>
                            </div>
                        </div>

                        {{-- Share dialog --}}
                        <div x-show="sharing" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm" @click.self="sharing = false" @keydown.escape.window="sharing = false">
                            <div class="panel w-full max-w-lg space-y-4 p-6 animate-pop dark:bg-ink-900">
                                <div class="flex items-center gap-3">
                                    <span class="inline-flex size-10 items-center justify-center rounded-xl bg-brand-500/10 text-brand-600 dark:text-brand-400"><i class="bi bi-link-45deg text-xl"></i></span>
                                    <div class="me-auto">
                                        <h2 class="font-semibold text-slate-900 dark:text-white">{{ __('Share a link') }}</h2>
                                        <p class="text-xs text-slate-500">{{ __('Anyone with the link can see this album. The key is inside the link, so the server still cannot.') }}</p>
                                    </div>
                                    <button type="button" class="text-slate-400 hover:text-slate-700" @click="sharing = false"><i class="bi bi-x-lg"></i></button>
                                </div>
                                <template x-if="link">
                                    <div class="space-y-3">
                                        <div class="flex gap-2">
                                            <input type="text" readonly class="input ltr font-mono text-xs" :value="link" @focus="$el.select()">
                                            <button type="button" class="btn btn-primary shrink-0" @click="copy()"><i class="bi" :class="copied ? 'bi-check2' : 'bi-copy'"></i></button>
                                        </div>
                                        <button type="button" class="btn btn-danger btn-sm" @click="stopSharing()"><i class="bi bi-x-circle"></i> {{ __('Stop sharing') }}</button>
                                    </div>
                                </template>
                                <template x-if="!link">
                                    <div class="space-y-3">
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            <div>
                                                <label class="label">{{ __('Link expires') }}</label>
                                                <select class="input" x-model="expires">
                                                    <option value="">{{ __('Never') }}</option>
                                                    <option value="1">{{ __('In 1 day') }}</option>
                                                    <option value="7">{{ __('In 7 days') }}</option>
                                                    <option value="30">{{ __('In 30 days') }}</option>
                                                </select>
                                            </div>
                                            <label class="flex items-center gap-2 pt-6 text-sm text-slate-600 dark:text-slate-300">
                                                <input type="checkbox" x-model="allowsDownload" class="size-4 accent-brand-500"> {{ __('Allow downloads') }}
                                            </label>
                                        </div>
                                        <button type="button" class="btn btn-primary w-full" @click="createLink()"><i class="bi bi-link-45deg"></i> {{ __('Create link') }}</button>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                @else
                    <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl dark:text-white">{{ $title }}</h1>
                @endif
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                    <span x-text="countLabel()"></span>
                    @if ($view === 'trash')
                        · {{ __('Items are deleted for good after :days days.', ['days' => config('hideroll.trash_days')]) }}
                    @endif
                </p>
            </div>

            <div class="relative w-full sm:w-64">
                <i class="bi bi-search pointer-events-none absolute start-3.5 top-1/2 -translate-y-1/2 text-sm text-slate-400"></i>
                <input type="search" class="input ps-10" x-model.debounce.200ms="query" placeholder="{{ __('Search: name, camera, month, year…') }}">
            </div>

            @if ($view === 'trash')
                <button type="button" class="btn btn-danger" @click="emptyTrash()" x-show="items.length"><i class="bi bi-trash3"></i> {{ __('Empty trash') }}</button>
            @elseif ($view !== 'favorites')
                <label class="btn btn-primary cursor-pointer">
                    <i class="bi bi-cloud-arrow-up"></i> {{ __('Upload') }}
                    <input type="file" class="sr-only" multiple accept="image/*,video/*" @change="upload($event.target.files); $event.target.value = ''">
                </label>
            @endif
        </div>

        {{-- Loading / error --}}
        <div x-show="$store.library.state === 'loading'" class="flex flex-col items-center py-24 text-slate-400">
            <i class="bi bi-arrow-repeat animate-spin text-3xl"></i>
            <p class="mt-3 text-sm">{{ __('Decrypting your library…') }}</p>
        </div>
        <p x-show="$store.library.state === 'error'" x-cloak class="panel p-6 text-sm text-rose-600" x-text="$store.library.error"></p>

        {{-- Empty --}}
        <div x-show="$store.library.state === 'ready' && !items.length" x-cloak class="panel flex flex-col items-center px-6 py-20 text-center">
            <span class="mb-4 inline-flex size-16 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500/20 to-fuchsia-500/10 text-3xl text-brand-600 dark:text-brand-400">
                <i class="bi {{ ['trash' => 'bi-trash3', 'favorites' => 'bi-heart'][$view] ?? 'bi-images' }}"></i>
            </span>
            <template x-if="query">
                <p class="font-semibold text-slate-900 dark:text-white">{{ __('No results') }}</p>
            </template>
            <template x-if="!query">
                <div>
                    <p class="text-lg font-semibold text-slate-900 dark:text-white">
                        {{ ['trash' => __('The trash is empty'), 'favorites' => __('No favorites yet'), 'album' => __('This album is empty')][$view] ?? __('Your library is empty') }}
                    </p>
                    <p class="mt-1 max-w-sm text-sm text-slate-500 dark:text-slate-400">
                        {{ ['trash' => __('Deleted photos wait here before they are gone for good.'), 'favorites' => __('Tap the heart on a photo to find it here.')][$view] ?? __('Drop photos and videos here, or press Upload. They are encrypted on this device before they leave it.') }}
                    </p>
                </div>
            </template>
        </div>

        {{-- Timeline --}}
        <div x-show="$store.library.state === 'ready'" class="space-y-8">
            <template x-for="group in groups" :key="group.key">
                <section>
                    <div class="group/day mb-2 flex items-center gap-2">
                        <h2 class="text-sm font-semibold text-slate-700 dark:text-slate-300" x-text="group.label"></h2>
                        <button type="button" class="text-xs font-medium text-brand-600 opacity-0 transition group-hover/day:opacity-100 dark:text-brand-400" @click="selectDay(group)">{{ __('Select') }}</button>
                    </div>
                    <div class="grid grid-cols-3 gap-1 sm:grid-cols-4 md:grid-cols-5 lg:grid-cols-6 xl:grid-cols-8">
                        <template x-for="item in group.items" :key="item.id">
                            <button type="button" class="tile group rounded-md" @click="click(item, $event)" @contextmenu.prevent="toggle(item.id)"
                                    :class="isSelected(item.id) && 'ring-4 ring-inset ring-brand-500'">
                                <img alt="" class="opacity-0" x-intersect.once="thumb($el, item)" loading="lazy" draggable="false">
                                <i class="bi bi-image absolute inset-0 m-auto size-fit text-2xl text-slate-300 dark:text-white/10" x-show="!item.hasThumb"></i>
                                <span class="absolute bottom-1 end-1 rounded-md bg-black/55 px-1.5 py-0.5 text-[11px] font-medium text-white" x-show="isVideo(item.meta.type)">
                                    <i class="bi bi-play-fill"></i> <span x-text="duration(item.meta.duration)"></span>
                                </span>
                                <i class="bi bi-heart-fill absolute bottom-1.5 start-1.5 text-sm text-white drop-shadow" x-show="item.favorite"></i>
                                <span class="absolute start-1.5 top-1.5 inline-flex size-6 items-center justify-center rounded-full border-2 border-white/90 text-white shadow transition"
                                      :class="isSelected(item.id) ? 'bg-brand-500 opacity-100' : 'bg-black/20 opacity-0 group-hover:opacity-100'"
                                      @click.stop="toggle(item.id)">
                                    <i class="bi bi-check text-sm" x-show="isSelected(item.id)"></i>
                                </span>
                            </button>
                        </template>
                    </div>
                </section>
            </template>
            <div x-intersect="more()" class="h-10"></div>
        </div>

        {{-- Drop zone --}}
        <div x-show="dragging" x-cloak class="pointer-events-none fixed inset-0 z-40 flex items-center justify-center bg-brand-500/15 backdrop-blur-sm lg:ps-64">
            <div class="rounded-3xl border-2 border-dashed border-brand-500 bg-white/90 px-10 py-8 text-center dark:bg-ink-900/90">
                <i class="bi bi-cloud-arrow-up text-4xl text-brand-500"></i>
                <p class="mt-2 font-semibold text-slate-900 dark:text-white">{{ __('Drop to encrypt and upload') }}</p>
            </div>
        </div>

        {{-- Selection bar --}}
        <div x-show="selected.length" x-cloak x-transition
             class="fixed inset-x-0 bottom-4 z-[55] mx-auto flex w-fit max-w-[calc(100vw-2rem)] flex-wrap items-center gap-1 rounded-2xl border border-slate-200 bg-white p-2 shadow-2xl dark:border-white/10 dark:bg-ink-800">
            <button type="button" class="btn btn-sm" @click="clearSelection()"><i class="bi bi-x-lg"></i> <span x-text="Hideroll.tc('{1} :count selected|[2,*] :count selected', selected.length)"></span></button>
            @if ($view === 'trash')
                <button type="button" class="btn btn-ghost btn-sm" @click="restoreSelected()" :disabled="busy"><i class="bi bi-arrow-counterclockwise"></i> {{ __('Restore') }}</button>
                <button type="button" class="btn btn-danger btn-sm" @click="deleteSelected()" :disabled="busy"><i class="bi bi-trash3"></i> {{ __('Delete for good') }}</button>
            @else
                <button type="button" class="btn btn-ghost btn-sm" @click="favoriteSelected()" :disabled="busy"><i class="bi bi-heart"></i> {{ __('Favorite') }}</button>
                <button type="button" class="btn btn-ghost btn-sm" @click="albumPicker = true"><i class="bi bi-collection"></i> {{ __('Add to album') }}</button>
                @if ($view === 'album')
                    <button type="button" class="btn btn-ghost btn-sm" @click="removeSelectedFromAlbum()" :disabled="busy"><i class="bi bi-dash-circle"></i> {{ __('Remove from album') }}</button>
                @endif
                <button type="button" class="btn btn-ghost btn-sm" @click="downloadSelected()"><i class="bi bi-download"></i> {{ __('Download') }}</button>
                <button type="button" class="btn btn-danger btn-sm" @click="trashSelected()" :disabled="busy"><i class="bi bi-trash3"></i> {{ __('Delete') }}</button>
            @endif
        </div>

        {{-- Album picker --}}
        <div x-show="albumPicker" x-cloak class="fixed inset-0 z-[65] flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-sm" @click.self="albumPicker = false">
            <div class="panel w-full max-w-sm p-5 animate-pop dark:bg-ink-900">
                <h2 class="mb-3 font-semibold text-slate-900 dark:text-white">{{ __('Add to album') }}</h2>
                <div class="max-h-72 space-y-1 overflow-y-auto">
                    <template x-for="a in $store.library.albums()" :key="a.id">
                        <button type="button" class="menu-item" @click="addSelectedTo(a.id)"><i class="bi bi-collection"></i> <span dir="auto" x-text="a.name"></span></button>
                    </template>
                </div>
                <form class="mt-3 flex gap-2 border-t border-slate-100 pt-3 dark:border-white/[0.06]" @submit.prevent="addSelectedToNew()">
                    <input type="text" class="input" x-model="newAlbumName" placeholder="{{ __('New album name') }}" dir="auto">
                    <button class="btn btn-primary shrink-0" :disabled="busy"><i class="bi bi-plus-lg"></i></button>
                </form>
            </div>
        </div>

        {{-- Viewer --}}
        <template x-if="current">
            <div class="fixed inset-0 z-[80] flex bg-black text-white animate-fade-in" @click.self="closeViewer()">
                <div class="relative flex flex-1 items-center justify-center" @click.self="closeViewer()">
                    <div class="absolute inset-x-0 top-0 z-10 flex items-center gap-1 bg-gradient-to-b from-black/70 to-transparent p-3">
                        <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="closeViewer()" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
                        <div class="min-w-0 flex-1 px-2">
                            <div class="truncate text-sm font-semibold" dir="auto" x-text="current.meta.name"></div>
                            <div class="text-xs text-white/60" x-text="formatDate(current.meta.takenAt)"></div>
                        </div>
                        @if ($view === 'trash')
                            <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="currentAction('restore')" title="{{ __('Restore') }}"><i class="bi bi-arrow-counterclockwise"></i></button>
                        @else
                            <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="currentAction('favorite')" title="{{ __('Favorite') }}"><i class="bi" :class="current.favorite ? 'bi-heart-fill text-fuchsia-400' : 'bi-heart'"></i></button>
                            <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="currentAction('download')" title="{{ __('Download') }}"><i class="bi bi-download"></i></button>
                            <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="currentAction('trash')" title="{{ __('Delete') }}"><i class="bi bi-trash3"></i></button>
                        @endif
                        <button type="button" class="btn btn-icon text-white hover:bg-white/10" @click="showInfo = !showInfo" title="{{ __('Info') }}"><i class="bi bi-info-circle"></i></button>
                    </div>

                    <template x-if="!isVideo(current.meta.type)">
                        <img :src="original" x-show="original" class="max-h-dvh max-w-full object-contain" alt="">
                    </template>
                    <template x-if="isVideo(current.meta.type) && original">
                        <video :src="original" controls autoplay playsinline class="max-h-dvh max-w-full"></video>
                    </template>
                    <div x-show="!original" class="flex flex-col items-center gap-3 text-white/70">
                        <i class="bi bi-arrow-repeat animate-spin text-3xl"></i>
                        <span class="text-sm" x-text="Hideroll.t('Decrypting…') + (progress ? ' ' + Math.round(progress * 100) + '%' : '')"></span>
                    </div>

                    <button type="button" class="absolute start-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" @click="step(-1)" x-show="viewer.index > 0" aria-label="{{ __('Previous') }}"><i class="bi bi-chevron-left rtl:rotate-180"></i></button>
                    <button type="button" class="absolute end-3 top-1/2 -translate-y-1/2 rounded-full bg-white/10 p-3 hover:bg-white/20" @click="step(1)" x-show="viewer.index < items.length - 1" aria-label="{{ __('Next') }}"><i class="bi bi-chevron-right rtl:rotate-180"></i></button>
                </div>

                <aside x-show="showInfo" class="w-80 shrink-0 overflow-y-auto border-s border-white/10 bg-ink-900 p-5 text-sm">
                    <h3 class="mb-4 font-semibold">{{ __('Info') }}</h3>
                    <dl class="space-y-3">
                        <div><dt class="text-xs text-white/50">{{ __('Taken') }}</dt><dd x-text="formatDate(current.meta.takenAt)"></dd></div>
                        <div><dt class="text-xs text-white/50">{{ __('File') }}</dt><dd class="break-all" dir="auto" x-text="current.meta.name"></dd></div>
                        <div><dt class="text-xs text-white/50">{{ __('Size') }}</dt><dd class="ltr" x-text="Hideroll.formatBytes(current.meta.size) + (current.meta.width ? ' · ' + current.meta.width + '×' + current.meta.height : '')"></dd></div>
                        <div x-show="current.meta.camera"><dt class="text-xs text-white/50">{{ __('Camera') }}</dt><dd x-text="current.meta.camera"></dd></div>
                        <div x-show="current.meta.lat !== null && current.meta.lat !== undefined">
                            <dt class="text-xs text-white/50">{{ __('Place') }}</dt>
                            <dd><a :href="mapLink(current.meta)" class="ltr text-brand-300 hover:underline" x-text="current.meta.lat + ', ' + current.meta.lng"></a></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-white/50">{{ __('Albums') }}</dt>
                            <dd class="mt-1 flex flex-wrap gap-1">
                                <template x-for="id in current.albums" :key="id">
                                    <a :href="'/albums/' + id" class="chip bg-white/10 text-white" x-show="$store.library.collections[id]" x-text="$store.library.collections[id]?.name"></a>
                                </template>
                            </dd>
                        </div>
                    </dl>
                    <p class="mt-6 flex gap-2 text-xs text-white/50"><i class="bi bi-shield-lock"></i> {{ __('Encrypted on your device. The server only stores ciphertext.') }}</p>
                </aside>
            </div>
        </template>
    </div>
</x-layouts.app>
