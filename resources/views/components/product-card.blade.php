@props(['product', 'quickAdd' => true])
{{-- Produk nonaktif (mis. di wishlist) tetap tampil tanpa link, karena halaman detailnya 404 untuk pelanggan. --}}
@php($available = $product->is_active)
<article {{ $attributes->merge(['class' => 'group relative flex flex-col']) }}>
    <div class="relative">
        <x-product-image :product="$product" class="aspect-square border border-stone-200/70" />

        {{-- Lencana di kiri bawah: bagian atas foto MGA berisi judul produk, jadi jangan ditutupi. --}}
        <div class="pointer-events-none absolute bottom-2.5 left-2.5 flex max-w-[75%] flex-wrap items-end gap-1 sm:bottom-3 sm:left-3">
            @if ($product->hasVideo())
                <span class="inline-flex items-center gap-0.5 bg-black/70 py-1 pr-2 pl-1.5 text-[10px] font-bold tracking-wider text-white uppercase" title="Ada video produk"><x-icon name="play" class="size-3" /> Video</span>
            @endif
            @if ($product->isOnSale())
                <span class="bg-accent-500 px-2 py-1 text-[10px] font-bold tracking-wider text-white uppercase">-{{ $product->discountPercent() }}%</span>
            @endif
            @if ($product->hasWholesale() && $product->inStock())
                <span class="bg-ink px-2 py-1 text-[10px] font-bold tracking-wider text-white uppercase" title="Harga grosir mulai {{ $product->wholesale_min_qty }} pcs">Grosir</span>
            @endif
            @if (! $available)
                <span class="bg-white px-2 py-1 text-[10px] font-bold tracking-wider text-ink uppercase ring-1 ring-stone-200">Tidak dijual lagi</span>
            @elseif (! $product->inStock())
                <span class="bg-white px-2 py-1 text-[10px] font-bold tracking-wider text-ink uppercase ring-1 ring-stone-200">Stok habis</span>
            @endif
        </div>

        <div class="absolute right-2.5 top-2.5 z-10 sm:right-3 sm:top-3">
            <x-wishlist-button :product="$product" />
        </div>

        @if ($quickAdd && $available && $product->inStock())
            @php($quickAddClasses = 'absolute inset-x-3 bottom-3 z-10 hidden translate-y-2 opacity-0 transition duration-300 group-hover:translate-y-0 group-hover:opacity-100 group-focus-within:translate-y-0 group-focus-within:opacity-100')
            @if ($product->has_variants)
                {{-- Produk bervarian harus dipilih variannya dulu di halaman produk. --}}
                <a href="{{ route('products.show', $product) }}" class="{{ $quickAddClasses }} btn btn-light rounded-full py-2.5 shadow-lg shadow-stone-900/10 lg:flex">
                    Pilih {{ mb_strtolower($product->variant_label ?: 'varian') }}
                </a>
            @else
                <form method="POST" action="{{ route('cart.store', $product) }}" data-cart-form class="{{ $quickAddClasses }} lg:block">
                    @csrf
                    <button class="btn btn-light w-full rounded-full py-2.5 shadow-lg shadow-stone-900/10 aria-busy:opacity-70">
                        <x-icon name="plus" class="size-4" /> Tambah ke keranjang
                    </button>
                </form>
            @endif
        @endif
    </div>

    <div class="flex flex-1 flex-col pt-3">
        <h3 class="text-sm leading-snug font-semibold text-ink line-clamp-2 sm:text-[15px]">
            @if ($available)
                <a href="{{ route('products.show', $product) }}" class="after:absolute after:inset-0">{{ $product->name }}</a>
            @else
                <span class="text-stone-500">{{ $product->name }}</span>
            @endif
        </h3>
        @if ($product->relationLoaded('category') && $product->category)
            <p class="mt-0.5 text-xs text-stone-500">{{ $product->category->name }}</p>
        @endif
        <x-product-stats :product="$product" class="mt-1" />
        <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2">
            <p @class(['text-sm font-semibold', 'text-accent-700' => $product->isOnSale()])>@rupiah($product->price)</p>
            @if ($product->isOnSale())
                <p class="text-xs text-stone-400 line-through">@rupiah($product->compare_at_price)</p>
            @endif
        </div>
    </div>
</article>
