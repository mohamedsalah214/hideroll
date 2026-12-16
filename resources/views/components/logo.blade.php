@props(['size' => 'size-9'])

{{-- A shutter inside a lock: private photos. --}}
<span {{ $attributes->class(['relative inline-flex shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-fuchsia-500 text-white shadow-lg shadow-brand-500/30', $size]) }}>
    <svg viewBox="0 0 32 32" class="size-[68%]" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <rect x="6" y="13" width="20" height="14" rx="4"/>
        <path d="M11 13V10a5 5 0 0 1 10 0v3"/>
        <circle cx="16" cy="20" r="3"/>
    </svg>
</span>
