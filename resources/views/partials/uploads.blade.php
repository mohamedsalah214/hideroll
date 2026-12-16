{{-- Upload progress, bottom corner. --}}
<div x-data x-show="$store.uploads && $store.uploads.open" x-cloak x-transition
     class="fixed bottom-4 end-4 z-[60] w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-white/10 dark:bg-ink-800">
    <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 text-sm font-semibold dark:border-white/[0.06]">
        <i class="bi" :class="$store.uploads.active ? 'bi-cloud-arrow-up text-brand-500' : 'bi-check2-circle text-emerald-500'"></i>
        <span class="me-auto" x-text="$store.uploads.active ? Hideroll.tc('{1} Encrypting and uploading :count file|[2,*] Encrypting and uploading :count files', $store.uploads.active) : Hideroll.tc('{1} :count file uploaded|[2,*] :count files uploaded', $store.uploads.done)"></span>
        <button type="button" class="text-xs font-medium text-slate-500 hover:text-slate-900 dark:hover:text-white" x-show="!$store.uploads.active" @click="$store.uploads.clearFinished()">{{ __('Close') }}</button>
    </div>
    <ul class="max-h-72 divide-y divide-slate-100 overflow-y-auto dark:divide-white/[0.06]">
        <template x-for="upload in $store.uploads.queue" :key="upload.uid">
            <li class="px-4 py-2.5 text-sm">
                <div class="flex items-center gap-2">
                    <span class="min-w-0 flex-1 truncate" dir="auto" x-text="upload.name"></span>
                    <span class="ltr shrink-0 text-xs tabular-nums text-slate-500" x-show="upload.status === 'working'" x-text="Math.round(upload.progress * 100) + '%'"></span>
                    <i class="bi bi-check2 text-emerald-500" x-show="upload.status === 'done'"></i>
                    <i class="bi bi-hourglass text-slate-400" x-show="upload.status === 'waiting'"></i>
                    <button type="button" class="text-xs font-semibold text-rose-600" x-show="upload.status === 'error'" @click="$store.uploads.retry(upload)">{{ __('Retry') }}</button>
                </div>
                <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/10" x-show="upload.status === 'working'">
                    <div class="h-full rounded-full bg-gradient-to-r from-brand-500 to-fuchsia-500 transition-all" :style="`width: ${upload.progress * 100}%`"></div>
                </div>
                <p class="mt-1 text-xs text-rose-600" x-show="upload.error" x-text="upload.error"></p>
            </li>
        </template>
    </ul>
</div>
