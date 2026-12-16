<div x-data class="pointer-events-none fixed inset-x-0 bottom-4 z-[70] flex flex-col items-center gap-2 px-4" aria-live="polite">
    <template x-for="toast in $store.toasts.list" :key="toast.id">
        <div class="pointer-events-auto flex max-w-md items-center gap-3 rounded-xl px-4 py-3 text-sm font-medium shadow-2xl animate-pop"
             :class="{
                'bg-slate-900 text-white dark:bg-white dark:text-slate-900': toast.type === 'success' || toast.type === 'info',
                'bg-rose-600 text-white': toast.type === 'danger',
             }">
            <i class="bi" :class="toast.type === 'danger' ? 'bi-exclamation-octagon' : (toast.type === 'info' ? 'bi-info-circle' : 'bi-check2-circle')"></i>
            <span x-text="toast.message"></span>
            <button type="button" class="ms-2 opacity-60 hover:opacity-100" @click="$store.toasts.dismiss(toast.id)" aria-label="{{ __('Close') }}"><i class="bi bi-x-lg"></i></button>
        </div>
    </template>
</div>
