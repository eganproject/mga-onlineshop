@props(['title', 'description' => null, 'back' => null])
<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
    <div>
        @if ($back)
            <a href="{{ $back }}" class="mb-1.5 inline-flex items-center gap-1 text-sm font-medium text-stone-500 hover:text-stone-800">
                <x-icon name="arrow-left" class="size-4" /> Kembali
            </a>
        @endif
        <h1 class="font-display text-xl font-semibold tracking-tight text-stone-900 sm:text-[1.4rem]">{{ $title }}</h1>
        @if ($description)
            <p class="mt-1 text-sm text-stone-500">{{ $description }}</p>
        @endif
    </div>
    @if ($slot->isNotEmpty())
        {{-- Di HP tombol mengisi baris dengan lebar rata, jadi tidak ada tombol yang menggantung sendirian di kiri. --}}
        <div class="flex flex-wrap items-center gap-2 max-sm:[&>.btn]:grow max-sm:[&>form]:grow max-sm:[&>form>.btn]:w-full">{{ $slot }}</div>
    @endif
</div>
