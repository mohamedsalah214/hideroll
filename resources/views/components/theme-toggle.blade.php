<button type="button" {{ $attributes->class('btn btn-ghost btn-sm btn-icon') }} x-data @click="$store.theme.toggle()" aria-label="{{ __('Theme') }}" title="{{ __('Theme') }}">
    <i class="bi bi-moon-stars dark:hidden"></i><i class="bi bi-sun hidden dark:inline"></i>
</button>
