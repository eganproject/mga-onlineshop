{{--
    Filter tambahan di daftar admin. Di HP (< sm) dilipat di balik tombol "Filter" supaya
    daftar langsung terlihat; mulai sm isinya tampil biasa (wrapper `display: contents`,
    jadi tata letak form di desktop tidak berubah).

    <x-admin.more-filters :count="$jumlahFilterAktif"> <select …> … </x-admin.more-filters>
--}}
@props(['count' => 0])
<div x-data="{ more: false }" class="contents">
    <button type="button" @click="more = ! more" :aria-expanded="more"
            class="btn btn-secondary w-full justify-between sm:hidden">
        <span class="inline-flex items-center gap-2">
            <x-icon name="filter" class="size-4" /> Filter
            @if ($count)
                <span class="grid size-5 place-items-center rounded-full bg-brand-600 text-[11px] font-semibold text-white">{{ $count }}</span>
            @endif
        </span>
        <x-icon name="chevron-down" class="size-4 text-stone-400 transition" x-bind:class="more && 'rotate-180'" />
    </button>
    <div x-bind:data-open="more" {{ $attributes->class('max-sm:hidden max-sm:data-open:grid max-sm:grid-cols-1 max-sm:gap-3 sm:contents') }}>
        {{ $slot }}
    </div>
</div>
