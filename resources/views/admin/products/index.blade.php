<x-layouts.admin title="Produk">
    <x-admin.page-header title="Produk" description="Kelola katalog, foto, varian, harga, dan stok produk.">
        @can('stock.manage')
            <a href="{{ route('admin.stock.index') }}" class="btn btn-secondary"><x-icon name="archive" class="size-4" /> Kelola stok</a>
        @endcan
        <a href="{{ route('admin.products.transfer') }}" class="btn btn-secondary"><x-icon name="download" class="size-4" /> Impor / ekspor</a>
        <a href="{{ route('admin.products.create') }}" class="btn btn-primary"><x-icon name="plus" class="size-4" /> Tambah produk</a>
    </x-admin.page-header>

    <div class="card overflow-hidden" x-data="{ selected: [], all: @js($products->pluck('id')) }">
        <form method="GET" class="flex flex-col gap-3 border-b border-stone-100 p-4 sm:flex-row sm:flex-wrap" x-data @change="$el.submit()">
            <x-admin.keep-query />
            <div class="relative flex-1 sm:max-w-xs">
                <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-4 -translate-y-1/2 text-stone-400" />
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau SKU..." class="input pl-10">
            </div>
            <x-admin.more-filters :count="collect(request()->only(['kategori', 'status', 'jenis']))->filter()->count()">
                <x-form.category-select name="kategori" :categories="$categories" :selected="request('kategori')" placeholder="Semua kategori"
                                        wrapper-class="sm:w-56" aria-label="Filter kategori" />
                <select name="status" class="input sm:w-44" x-searchable aria-label="Filter status">
                    <option value="">Semua status</option>
                    @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif', 'unggulan' => 'Unggulan', 'stok-menipis' => 'Stok menipis', 'stok-habis' => 'Stok habis'] as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="jenis" class="input sm:w-52" aria-label="Filter jenis produk">
                    <option value="">Semua jenis</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" @selected(request('jenis') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            
            </x-admin.more-filters>
@if (request()->hasAny(['q', 'kategori', 'status', 'jenis']))
                <a href="{{ route('admin.products.index') }}" class="btn btn-ghost shrink-0" title="Hapus filter"><x-icon name="x" class="size-4" /> <span class="sm:sr-only">Hapus filter</span></a>
            @endif
        </form>

        {{-- Aksi massal --}}
        <form id="bulk-form" method="POST" action="{{ route('admin.products.bulk') }}" x-show="selected.length" x-cloak
              class="flex flex-wrap items-center gap-2 border-b border-brand-100 bg-brand-50/60 px-4 py-3">
            @csrf
            <p class="mr-2 text-sm font-semibold text-brand-800"><span x-text="selected.length"></span> dipilih</p>
            <button name="action" value="activate" class="btn btn-secondary btn-sm">Aktifkan</button>
            <button name="action" value="deactivate" class="btn btn-secondary btn-sm">Nonaktifkan</button>
            <button name="action" value="feature" class="btn btn-secondary btn-sm"><x-icon name="star" class="size-3.5" /> Unggulan</button>
            <button name="action" value="unfeature" class="btn btn-secondary btn-sm">Bukan unggulan</button>
            <button name="action" value="delete" class="btn btn-ghost btn-sm text-rose-600 hover:bg-rose-50"
                    data-confirm-tone="danger" data-confirm-title="Hapus produk terpilih?" data-confirm-ok="Ya, hapus semua"
                    :data-confirm="selected.length + ' produk beserta foto, varian, ulasan, dan riwayat stoknya akan dihapus permanen.'"><x-icon name="trash" class="size-3.5" /> Hapus</button>
            <button type="button" @click="selected = []" class="ml-auto text-sm font-medium text-stone-500 hover:text-stone-800">Batal</button>
        </form>

        @if ($products->isEmpty())
            <x-empty-state icon="cube" title="Produk tidak ditemukan" description="Tambahkan produk baru atau ubah filter pencarian.">
                <a href="{{ route('admin.products.create') }}" class="btn btn-primary">Tambah produk</a>
            </x-empty-state>
        @else
            <div class="relative overflow-x-auto">
                <table class="table-base">
                    <thead class="bg-stone-50/70">
                        <tr>
                            <th class="w-10">
                                <input type="checkbox" class="checkbox" aria-label="Pilih semua"
                                       :checked="selected.length === all.length"
                                       @change="selected = $event.target.checked ? [...all] : []">
                            </th>
                            <th><x-admin.sort-link column="nama">Produk</x-admin.sort-link></th><th class="hidden md:table-cell">Kategori</th><th class="hidden sm:table-cell"><x-admin.sort-link column="harga" desc>Harga</x-admin.sort-link></th><th class="hidden sm:table-cell"><x-admin.sort-link column="stok">Stok</x-admin.sort-link></th><th class="hidden sm:table-cell">Status</th><th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-stone-100">
                        @foreach ($products as $product)
                            <tr class="hover:bg-stone-50/50" :class="selected.includes({{ $product->id }}) && 'bg-brand-50/40'">
                                <td>
                                    <input type="checkbox" form="bulk-form" name="ids[]" value="{{ $product->id }}" x-model.number="selected" class="checkbox" aria-label="Pilih {{ $product->name }}">
                                </td>
                                <td>
                                    <a href="{{ route('admin.products.edit', $product) }}" class="flex min-w-36 items-center gap-3 sm:min-w-56">
                                        <x-product-image :product="$product" class="size-12 shrink-0 rounded-xl" />
                                        <div class="min-w-0 max-sm:max-w-[calc(100vw-16.5rem)]">
                                            <p class="line-clamp-2 font-semibold text-stone-900 hover:text-brand-700">{{ $product->name }}</p>
                                            <p class="text-xs text-stone-500">
                                                {{ $product->sku ?? 'Tanpa SKU' }} · {{ $product->weight }} gr
                                                @if ($product->variants_count) · <span class="font-semibold text-brand-700">{{ $product->variants_count }} varian</span>@endif
                                                @if ($product->hasWholesale()) · <span class="font-semibold text-accent-700" title="Harga grosir mulai {{ $product->wholesale_min_qty }} pcs">Grosir {{ $product->wholesale_min_qty }}+</span>@endif
                                            </p>
                                            {{-- HP: harga & stok di bawah nama (kolomnya disembunyikan) --}}
                                            <p class="mt-0.5 text-xs sm:hidden">
                                                @if ($product->price > 0)<span class="font-semibold text-stone-900">@rupiah($product->price)</span>@else<span class="font-semibold text-amber-600">Belum ada harga</span>@endif
                                                · Stok <span @class(['font-semibold', 'text-rose-600' => $product->stock === 0, 'text-amber-600' => $product->stock > 0 && $product->isLowStock()])>{{ $product->stock }}</span>
                                                @unless ($product->is_active) · <span class="text-stone-400">Nonaktif</span>@endunless
                                            </p>
                                        </div>
                                    </a>
                                </td>
                                <td class="hidden md:table-cell">{{ $product->category?->name ?? '—' }}</td>
                                <td class="hidden whitespace-nowrap sm:table-cell">
                                    @if ($product->price > 0)
                                        @if ($product->has_variants)<p class="text-xs text-stone-400">mulai</p>@endif
                                        <p class="font-semibold text-stone-900">@rupiah($product->price)</p>
                                    @else
                                        <p class="max-w-20 text-xs font-semibold whitespace-normal text-amber-600">Belum ada harga</p>
                                    @endif
                                    @if ($product->isOnSale())<p class="text-xs text-stone-400 line-through">@rupiah($product->compare_at_price)</p>@endif
                                </td>
                                <td class="hidden sm:table-cell">
                                    <span @class(['font-semibold', 'text-rose-600' => $product->stock === 0, 'text-amber-600' => $product->stock > 0 && $product->isLowStock(), 'text-stone-700' => ! $product->isLowStock()])>{{ $product->stock }}</span>
                                </td>
                                <td class="hidden sm:table-cell">
                                    <div class="flex flex-wrap gap-1">
                                        @if ($product->is_active)
                                            <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-600/20">Aktif</span>
                                        @else
                                            <span class="badge bg-stone-100 text-stone-600 ring-stone-500/20">Nonaktif</span>
                                        @endif
                                        @if ($product->is_featured)
                                            <span class="badge bg-amber-50 text-amber-700 ring-amber-600/20"><x-icon name="star" class="size-3" /> Unggulan</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="flex justify-end gap-1">
                                        <a href="{{ route('products.show', $product) }}" target="_blank" class="btn btn-ghost btn-sm max-sm:hidden lg:max-xl:hidden" title="Lihat di toko"><x-icon name="eye" class="size-4" /></a>
                                        <a href="{{ route('admin.products.edit', $product) }}" class="btn btn-ghost btn-sm" title="Edit"><x-icon name="pencil" class="size-4" /> <span class="sr-only sm:not-sr-only lg:sr-only 2xl:not-sr-only">Edit</span></a>
                                        <x-confirm-delete compact :action="route('admin.products.destroy', $product)" title="Hapus produk?" message="{{ $product->name }} beserta foto, varian, ulasan, dan riwayat stoknya akan dihapus permanen. Pesanan lama tetap tersimpan. Kalau hanya ingin menyembunyikan, nonaktifkan saja." />
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-admin.pagination :paginator="$products" label="produk" />
        @endif
    </div>
</x-layouts.admin>
