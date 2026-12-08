@php
    $editing = $product->exists;
    $variantRows = old('variants') ?? $product->variants->map(fn ($v) => [
        'id' => $v->id,
        'name' => $v->name,
        'sku' => $v->sku,
        'price' => $v->price,
        'compare_at_price' => $v->compare_at_price,
        'stock' => $v->stock,
        'stock_original' => $v->stock,
        'weight' => $v->weight,
        'image_id' => $v->product_image_id,
        'is_active' => $v->is_active,
        'wholesale_tiers' => $v->wholesale_tiers ?? [],
    ])->values()->all();
    $variantRows = collect($variantRows)->map(fn ($v) => array_merge([
        'id' => null, 'name' => '', 'sku' => '', 'price' => '', 'compare_at_price' => '', 'stock' => 0,
        'stock_original' => null, 'weight' => '', 'image_id' => '', 'is_active' => false,
    ], $v, [
        'is_active' => (bool) ($v['is_active'] ?? false),
        'image_id' => (string) ($v['image_id'] ?? ''),
        'tiers' => array_values((array) ($v['wholesale_tiers'] ?? [])),
    ]))->values();
    $formConfig = [
        'hasVariants' => (bool) old('has_variants', $product->has_variants),
        'images' => $product->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url(), 'removed' => false])->values(),
        'variants' => $variantRows,
        'defaultPrice' => old('price', $product->price),
        'tiers' => array_values((array) old('wholesale_tiers', $product->has_variants ? [] : ($product->wholesale_tiers ?? []))),
        'maxImages' => \App\Http\Requests\Admin\ProductRequest::MAX_IMAGES,
        'videos' => $product->videos->map(fn ($v) => [
            'id' => $v->id, 'source' => $v->source, 'url' => $v->url(), 'thumb' => $v->thumbnailUrl(),
            'youtube_id' => $v->youtube_id, 'removed' => in_array($v->id, (array) old('remove_videos', [])),
        ])->values(),
        'videoLinks' => array_values(array_filter((array) old('video_links', []), 'filled')),
        'maxVideos' => \App\Http\Requests\Admin\ProductRequest::maxVideos(),
        'maxVideoBytes' => \App\Models\ProductVideo::maxUploadKb() * 1024,
        'maxPostBytes' => \App\Models\ProductVideo::maxPostBytes(),
        // Pesan error per baris varian: [index => [pesan, ...]].
        'variantErrors' => collect($errors->getMessages())
            ->filter(fn ($m, $key) => preg_match('/^variants\.\d+\./', $key))
            ->groupBy(fn ($m, $key) => (int) explode('.', $key)[1], preserveKeys: true)
            ->map(fn ($group) => $group->flatten()->unique()->values()),
    ];
@endphp
<x-layouts.admin :title="$editing ? 'Edit Produk' : 'Tambah Produk'">
    <x-admin.page-header :title="$editing ? 'Edit produk' : 'Tambah produk'" :back="route('admin.products.index')">
        @if ($editing)
            <a href="{{ route('products.show', $product) }}" target="_blank" class="btn btn-secondary"><x-icon name="eye" class="size-4" /> Lihat di toko</a>
            @can('stock.manage')<a href="{{ route('admin.stock.history', ['produk' => $product->id]) }}" class="btn btn-secondary"><x-icon name="clock" class="size-4" /> Riwayat stok</a>@endcan
        @endif
    </x-admin.page-header>

    <x-form.errors />

    <form method="POST" enctype="multipart/form-data"
          action="{{ $editing ? route('admin.products.update', $product) : route('admin.products.store') }}"
          class="grid grid-cols-1 gap-6 lg:grid-cols-3"
          x-data="productForm(@js($formConfig))" @submit="checkUploads($event)">
        @csrf
        @if ($editing) @method('PUT') @endif

        <div class="min-w-0 space-y-6 lg:col-span-2">
            {{-- Informasi --}}
            <div class="card space-y-5 p-6">
                <h2 class="font-bold text-stone-900">Informasi produk</h2>
                <x-form.input name="name" label="Nama produk" :value="$product->name" required maxlength="255" placeholder="Contoh: Frame Akrilik Dinding A4" />
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form.category-select name="category_id" label="Kategori" :categories="$categories" :selected="$product->category_id" placeholder="Tanpa kategori" />
                    <x-form.input name="sku" label="SKU induk" optional :value="$product->sku" maxlength="64"
                                  tooltip="Kode unik produk untuk gudang (Stock Keeping Unit). Tidak tampil sebagai nama ke pelanggan, tapi bisa dicari di admin."
                                  :tooltip-tips="['Pakai pola konsisten, mis. CSG-IP15-CLR (jenis-tipe-warna).', 'SKU jadi kunci saat impor produk & update stok massal lewat Excel, jadi jangan sampai dobel.']" />
                </div>
                <x-form.textarea name="description" label="Deskripsi" :value="$product->description" rows="7" maxlength="10000"
                                 placeholder="Jelaskan spesifikasi, kompatibilitas, dan isi paket..."
                                 tooltip="Tampil di halaman detail produk, di bawah tombol beli."
                                 :tooltip-tips="['Sebut tipe HP yang cocok, bahan, ukuran, dan isi paket.', 'Paragraf pendek & poin-poin lebih mudah dibaca di HP.']" />
                <x-form.input name="slug" label="Slug URL" optional="kosongkan untuk otomatis" :value="$product->slug"
                              tooltip="Bagian akhir alamat halaman produk, mis. /produk/frame-akrilik-a4. Dibuat otomatis dari nama bila kosong."
                              :tooltip-tips="['Huruf kecil, angka, dan tanda hubung saja.', 'Hindari mengubah slug produk yang sudah dibagikan: link lama jadi tidak bisa dibuka.']" />
            </div>

            {{-- Galeri --}}
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1">
                        <h2 class="font-bold text-stone-900">Foto produk</h2>
                        <x-tooltip label="Foto produk" text="Foto pertama (sampul) tampil di kartu produk: katalog, Best Seller, pencarian, dan keranjang. Semua foto tampil di galeri halaman produk."
                                   :tips="['Rasio 1:1 (persegi), min. 1000×1000 px supaya tetap tajam saat diperbesar.', 'Foto tampil utuh (tidak dipotong) di kartu katalog & galeri. Foto yang tidak persegi diberi latar polos di sisinya.', 'Latar polos & terang dengan cahaya rata membuat katalog terlihat rapi.', 'Foto berikutnya: sisi belakang, detail, dan contoh saat dipakai.', 'Video produk ditambahkan di kartu “Video produk” di bawah.']" />
                    </div>
                    <p class="text-xs text-stone-500">Foto pertama jadi sampul. Maks {{ $formConfig['maxImages'] }} foto, JPG/PNG/WebP 2 MB.</p>
                </div>

                <div class="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 md:grid-cols-5">
                    <template x-for="(image, index) in images" :key="image.id">
                        <div class="group relative aspect-square overflow-hidden rounded-2xl border border-stone-200 bg-stone-50"
                             :class="image.removed && 'opacity-40'">
                            <img :src="image.url" alt="" class="size-full object-cover">
                            <input type="hidden" name="image_order[]" :value="image.id">
                            <template x-if="image.removed"><input type="hidden" name="remove_images[]" :value="image.id"></template>
                            <span x-show="index === images.findIndex(i => !i.removed) && !image.removed" class="absolute left-2 top-2 rounded-lg bg-brand-600 px-2 py-0.5 text-[10px] font-bold text-white">Sampul</span>
                            <div class="absolute inset-x-0 bottom-0 flex justify-between gap-1 bg-gradient-to-t from-stone-900/70 p-1.5">
                                <div class="flex gap-1">
                                    <button type="button" @click="move(index, -1)" :disabled="index === 0" class="rounded-lg bg-white/90 p-1 text-stone-700 disabled:opacity-30" title="Geser ke kiri"><x-icon name="chevron-left" class="size-3.5" /></button>
                                    <button type="button" @click="move(index, 1)" :disabled="index === images.length - 1" class="rounded-lg bg-white/90 p-1 text-stone-700 disabled:opacity-30" title="Geser ke kanan"><x-icon name="chevron-right" class="size-3.5" /></button>
                                    <button type="button" @click="makeCover(index)" x-show="index !== 0 && !image.removed" class="rounded-lg bg-white/90 p-1 text-amber-600" title="Jadikan sampul"><x-icon name="star" class="size-3.5" /></button>
                                </div>
                                <button type="button" @click="image.removed = !image.removed" class="rounded-lg bg-white/90 p-1" :class="image.removed ? 'text-stone-700' : 'text-rose-600'" :title="image.removed ? 'Batal hapus' : 'Hapus foto'">
                                    <span x-show="!image.removed"><x-icon name="trash" class="size-3.5" /></span>
                                    <span x-show="image.removed"><x-icon name="refresh" class="size-3.5" /></span>
                                </button>
                            </div>
                        </div>
                    </template>
                    <template x-for="upload in uploads" :key="upload.url">
                        <div class="relative aspect-square overflow-hidden rounded-2xl border-2 border-dashed border-brand-300">
                            <img :src="upload.url" :alt="upload.name" class="size-full object-cover">
                            <span class="absolute left-2 top-2 rounded-lg bg-black/70 px-2 py-0.5 text-[10px] font-semibold text-white">Baru</span>
                        </div>
                    </template>
                    <label x-show="remainingSlots > 0" class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-2xl border-2 border-dashed border-stone-200 bg-stone-50 text-stone-400 transition hover:border-brand-300 hover:bg-brand-50/40 hover:text-brand-600">
                        <x-icon name="plus" class="size-6" />
                        <span class="text-xs font-semibold">Tambah foto</span>
                        <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" x-ref="uploadInput" @change="previewUploads($event)">
                    </label>
                </div>
                <p x-show="uploads.length" class="mt-3 text-xs text-stone-500">
                    <span x-text="uploads.length"></span> foto baru akan diunggah saat disimpan.
                    <button type="button" @click="clearUploads()" class="font-semibold text-rose-600 hover:underline">Batalkan</button>
                </p>
                <p x-show="remainingSlots < 0" class="mt-2 text-xs font-semibold text-rose-600">Jumlah foto melebihi batas. Kurangi foto yang dipilih.</p>
                <x-input-error for="images" />
                @foreach ($errors->get('images.*') as $messages)
                    <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $messages[0] }}</p>
                @endforeach
            </div>

            {{-- Video --}}
            @php($maxVideoMb = round(\App\Models\ProductVideo::maxUploadKb() / 1024))
            <div class="card p-6" x-ref="videoSection">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1">
                        <h2 class="font-bold text-stone-900">Video produk</h2>
                        <x-tooltip label="Video produk" text="Tampil di galeri halaman produk tepat setelah foto sampul, dan kartu produk di katalog diberi tanda “Video”."
                                   :tips="['Link YouTube paling ringan untuk server & kuota pembeli: unggah dulu ke YouTube (boleh Unlisted), lalu tempel link-nya.', 'File unggahan: MP4 (H.264) paling aman diputar di semua HP. Durasi 15–60 detik sudah cukup.', 'Video tegak (9:16) atau persegi tetap tampil utuh, diberi latar hitam di sisinya.', 'Tunjukkan produk dipakai, ukuran asli, dan cara pasang.']" />
                    </div>
                    <p class="text-xs text-stone-500">Maks {{ $formConfig['maxVideos'] }} video. Link YouTube, atau file MP4/WebM/MOV maks {{ $maxVideoMb }} MB.</p>
                </div>

                <div x-show="videos.length" class="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                    <template x-for="(video, index) in videos" :key="video.id">
                        <div class="relative aspect-video overflow-hidden rounded-2xl border border-stone-200 bg-black" :class="video.removed && 'opacity-40'">
                            <template x-if="video.thumb"><img :src="video.thumb" alt="" class="size-full object-cover"></template>
                            <template x-if="!video.thumb"><video x-bind:src="`${video.url}#t=0.1`" preload="metadata" muted playsinline class="size-full object-contain"></video></template>
                            <input type="hidden" name="video_order[]" :value="video.id">
                            <template x-if="video.removed"><input type="hidden" name="remove_videos[]" :value="video.id"></template>
                            <span class="absolute left-2 top-2 inline-flex items-center gap-1 rounded-lg bg-black/70 px-2 py-0.5 text-[10px] font-semibold text-white">
                                <x-icon name="play" class="size-3" /> <span x-text="video.source === 'youtube' ? 'YouTube' : 'Unggahan'"></span>
                            </span>
                            <button type="button" @click="window.open(video.url, '_blank', 'noopener')" class="absolute right-2 top-2 rounded-lg bg-white/90 p-1 text-stone-700" title="Buka video di tab baru"><x-icon name="external" class="size-3.5" /></button>
                            <div class="absolute inset-x-0 bottom-0 flex justify-between gap-1 bg-gradient-to-t from-black/70 p-1.5">
                                <div class="flex gap-1">
                                    <button type="button" @click="moveVideo(index, -1)" :disabled="index === 0" class="rounded-lg bg-white/90 p-1 text-stone-700 disabled:opacity-30" title="Geser ke kiri"><x-icon name="chevron-left" class="size-3.5" /></button>
                                    <button type="button" @click="moveVideo(index, 1)" :disabled="index === videos.length - 1" class="rounded-lg bg-white/90 p-1 text-stone-700 disabled:opacity-30" title="Geser ke kanan"><x-icon name="chevron-right" class="size-3.5" /></button>
                                </div>
                                <button type="button" @click="video.removed = !video.removed" class="rounded-lg bg-white/90 p-1" :class="video.removed ? 'text-stone-700' : 'text-rose-600'" :title="video.removed ? 'Batal hapus' : 'Hapus video'">
                                    <span x-show="!video.removed"><x-icon name="trash" class="size-3.5" /></span>
                                    <span x-show="video.removed"><x-icon name="refresh" class="size-3.5" /></span>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-4 grid grid-cols-1 gap-5 @container md:grid-cols-2">
                    {{-- Link YouTube --}}
                    <div class="min-w-0">
                        <div class="label-row">
                            <label class="label" for="video-link-input">Link YouTube</label>
                            <x-tooltip label="Link YouTube" text="Tempel link video dari YouTube (tombol Bagikan → Salin link). Video Shorts juga bisa."
                                       :tips="['Video harus Publik atau Unlisted (tidak tercantum); video Private tidak bisa diputar pembeli.', 'Contoh: https://youtu.be/abc123XYZ00 atau https://youtube.com/shorts/abc123XYZ00']" />
                        </div>
                        <div class="flex gap-2">
                            <input id="video-link-input" type="url" inputmode="url" x-model="linkInput" @keydown.enter.prevent="addLink()" @input="linkError = ''"
                                   class="input min-w-0 flex-1" placeholder="https://youtu.be/…" :disabled="remainingVideoSlots < 1" autocomplete="off">
                            <button type="button" @click="addLink()" class="btn btn-secondary shrink-0" :disabled="remainingVideoSlots < 1"><x-icon name="plus" class="size-4" /> Tambah</button>
                        </div>
                        <p x-show="linkError" x-text="linkError" class="mt-1.5 text-xs font-medium text-rose-600"></p>
                        <ul x-show="videoLinks.length" class="mt-3 space-y-2">
                            <template x-for="(link, index) in videoLinks" :key="link.uid">
                                <li class="flex items-center gap-3 rounded-xl border border-dashed border-brand-300 p-2">
                                    <input type="hidden" name="video_links[]" :value="link.url">
                                    <img :src="`https://i.ytimg.com/vi/${link.id}/mqdefault.jpg`" alt="" class="aspect-video w-20 shrink-0 rounded-lg bg-stone-100 object-cover">
                                    <span class="min-w-0 flex-1 truncate text-xs text-stone-600" x-text="link.url"></span>
                                    <span class="rounded-lg bg-black/70 px-2 py-0.5 text-[10px] font-semibold text-white">Baru</span>
                                    <button type="button" @click="removeLink(index)" class="rounded-lg p-1 text-rose-600 hover:bg-rose-50" title="Batal tambah"><x-icon name="x" class="size-4" /></button>
                                </li>
                            </template>
                        </ul>
                        <x-input-error for="video_links" />
                        @foreach ($errors->get('video_links.*') as $messages)
                            <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $messages[0] }}</p>
                        @endforeach
                    </div>

                    {{-- Unggah file --}}
                    <div class="min-w-0">
                        <div class="label-row">
                            <label class="label" for="video-file-input">Unggah file video</label>
                            <x-tooltip label="Unggah video" text="File disimpan di server toko dan diputar langsung di halaman produk."
                                       :tips="['Maks '.$maxVideoMb.' MB per video. Kompres dulu (mis. HandBrake, CapCut ekspor 720p) supaya cepat dibuka di HP.', 'Video besar memperlambat simpan form; untuk video panjang lebih baik pakai link YouTube.']" />
                        </div>
                        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 border-dashed border-stone-200 bg-stone-50 px-4 py-3 text-stone-500 transition hover:border-brand-300 hover:bg-brand-50/40 hover:text-brand-600"
                               :class="remainingVideoSlots < 1 && !videoUploads.length && 'pointer-events-none opacity-50'">
                            <x-icon name="upload" class="size-5 shrink-0" />
                            <span class="text-sm font-semibold">Pilih video</span>
                            <span class="text-xs">MP4, WebM, MOV</span>
                            <input id="video-file-input" type="file" name="videos[]" multiple accept="video/mp4,video/webm,video/quicktime" class="sr-only" x-ref="videoInput" @change="pickVideos($event)">
                        </label>
                        <ul x-show="videoUploads.length" class="mt-3 space-y-2">
                            <template x-for="video in videoUploads" :key="video.url">
                                <li class="flex items-center gap-3 rounded-xl border border-dashed p-2" :class="video.tooBig ? 'border-rose-300' : 'border-brand-300'">
                                    <video x-bind:src="`${video.url}#t=0.1`" preload="metadata" muted playsinline class="aspect-video w-20 shrink-0 rounded-lg bg-black object-contain"></video>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-xs font-medium text-stone-700" x-text="video.name"></span>
                                        <span class="text-[11px]" :class="video.tooBig ? 'font-semibold text-rose-600' : 'text-stone-500'" x-text="formatMb(video.size) + (video.tooBig ? ' · terlalu besar' : '')"></span>
                                    </span>
                                </li>
                            </template>
                        </ul>
                        <p x-show="videoUploads.length" class="mt-2 text-xs text-stone-500">
                            Video diunggah saat produk disimpan.
                            <button type="button" @click="clearVideoUploads()" class="font-semibold text-rose-600 hover:underline">Batalkan</button>
                        </p>
                        <x-input-error for="videos" />
                        @foreach ($errors->get('videos.*') as $messages)
                            <p class="mt-1.5 text-xs font-medium text-rose-600">{{ $messages[0] }}</p>
                        @endforeach
                    </div>
                </div>
                <p x-show="videoProblem" x-text="videoProblem" class="mt-3 text-xs font-semibold text-rose-600"></p>
            </div>

            {{-- Harga, stok & varian --}}
            <div class="card p-6">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-stone-900">Harga, stok & varian</h2>
                        <p class="text-xs text-stone-500">Aktifkan varian bila produk punya pilihan warna, tipe HP, ukuran, dll.</p>
                    </div>
                    <x-form.switch name="has_variants" label="Produk punya varian" x-model="hasVariants" @change="toggleVariants()" :checked="old('has_variants', $product->has_variants)"
                                   tooltip="Aktifkan bila satu produk punya beberapa pilihan, mis. warna atau tipe HP. Tiap varian punya harga, stok, SKU, berat, dan foto sendiri; pelanggan wajib memilih sebelum membeli." />
                </div>

                {{-- Tanpa varian --}}
                <div x-show="!hasVariants" class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form.money name="price" label="Harga jual" :value="$product->price" x-bind:required="!hasVariants" x-bind:disabled="hasVariants" x-on:input="basePrice = $event.target.value" />
                    <x-form.money name="compare_at_price" label="Harga coret" optional :value="$product->compare_at_price" x-bind:disabled="hasVariants"
                                  hint="Harga sebelum diskon, tampil dicoret."
                                  tooltip="Bila lebih tinggi dari harga jual, kartu produk menampilkan harga ini dicoret plus label diskon oranye, mis. -20%."
                                  tooltip-tips="Kosongkan bila produk sedang tidak promo, supaya label diskon tidak menyesatkan." />
                    <x-form.number name="stock" label="Stok" :value="$product->stock ?? 0" min="0" suffix="pcs" x-bind:required="!hasVariants" x-bind:disabled="hasVariants"
                                   :hint="$editing ? 'Perubahan tercatat di riwayat stok.' : null"
                                   tooltip="Jumlah barang siap jual. Berkurang otomatis saat pelanggan membuat pesanan dan kembali bila pesanan batal/kedaluwarsa. Stok 0 = tampil “Habis”." />
                    <input type="hidden" name="stock_original" value="{{ old('stock_original', $editing && ! $product->has_variants ? $product->stock : '') }}" :disabled="hasVariants">
                </div>

                {{-- Dengan varian --}}
                <div x-show="hasVariants" x-cloak class="mt-5 space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <div class="label-row">
                                <label for="variant_label" class="label">Judul pilihan</label>
                                <x-tooltip label="Judul pilihan" text="Nama jenis pilihan di halaman produk & keranjang, mis. “Warna: Hitam” atau “Tipe HP: iPhone 15”. Kosong = “Varian”." />
                            </div>
                            <input id="variant_label" name="variant_label" value="{{ old('variant_label', $product->variant_label) }}" maxlength="50" placeholder="Contoh: Warna, Tipe HP" :disabled="!hasVariants" class="input">
                            <x-input-error for="variant_label" />
                        </div>
                        <div class="flex items-end gap-2">
                            <div class="flex-1">
                                <div class="label-row">
                                    <label class="label">Isi semua varian</label>
                                    <x-tooltip label="Isi semua varian" text="Jalan pintas: isi harga dan/atau stok, lalu tekan Terapkan untuk menyalinnya ke semua baris varian sekaligus." />
                                </div>
                                <div class="flex gap-2">
                                    <input x-model="bulkPrice" x-money placeholder="Harga" class="input">
                                    <input x-model="bulkStock" type="number" min="0" placeholder="Stok" class="input">
                                </div>
                            </div>
                            <button type="button" @click="applyBulk()" class="btn btn-secondary">Terapkan</button>
                        </div>
                    </div>

                    <x-input-error for="variants" />
                    {{-- Tiap varian = kartu. Kolom menyesuaikan lebar kartu (container query), jadi tidak perlu geser ke samping. --}}
                    <div class="space-y-3" x-ref="variantRows">
                        <template x-for="(variant, index) in variants" :key="variant.uid">
                            <div class="@container rounded-2xl border p-3 transition sm:p-4"
                                 :class="[variant.is_active ? 'border-stone-200 bg-white' : 'border-dashed border-stone-200 bg-stone-50/70', rowErrors(index).length && 'border-rose-300 ring-4 ring-rose-500/10']"
                                 data-variant-row>
                                <input type="hidden" :name="`variants[${index}][id]`" :value="variant.id ?? ''" :disabled="!hasVariants">
                                <input type="hidden" :name="`variants[${index}][stock_original]`" :value="variant.stock_original ?? ''" :disabled="!hasVariants">

                                <div class="flex flex-wrap items-center gap-2 @md:flex-nowrap @md:gap-3">
                                    <span class="inline-flex h-7 min-w-7 shrink-0 items-center justify-center rounded-lg bg-stone-100 px-2 text-xs font-bold whitespace-nowrap text-stone-500"><span class="@md:hidden">Varian&nbsp;</span><span x-text="index + 1"></span></span>
                                    <label class="sr-only" :for="`variant-${variant.uid}-name`">Nama varian</label>
                                    <input :id="`variant-${variant.uid}-name`" :name="`variants[${index}][name]`" x-model="variant.name" required maxlength="100"
                                           placeholder="Nama varian, mis. Hitam" :disabled="!hasVariants" class="input order-last min-w-0 basis-full font-semibold @md:order-none @md:basis-auto @md:flex-1">
                                    <label class="ml-auto flex shrink-0 cursor-pointer items-center gap-2 rounded-xl px-1.5 py-2 text-xs font-semibold text-stone-600 @md:ml-0 @md:px-2" :title="variant.is_active ? 'Varian aktif' : 'Varian nonaktif'">
                                        <span x-text="variant.is_active ? 'Aktif' : 'Nonaktif'"></span>
                                        <input type="checkbox" role="switch" value="1" :name="`variants[${index}][is_active]`" x-model="variant.is_active" :disabled="!hasVariants" class="switch">
                                    </label>
                                    <button type="button" @click="removeVariant(index)" class="btn btn-ghost btn-sm shrink-0 px-2 text-rose-600 hover:bg-rose-50" :aria-label="`Hapus varian ${variant.name || index + 1}`" title="Hapus varian"><x-icon name="trash" class="size-4" /></button>
                                </div>

                                <div class="mt-3 grid grid-cols-2 gap-x-3 gap-y-3 @xl:grid-cols-3 @4xl:grid-cols-6">
                                    <div class="min-w-0">
                                        <label class="mb-1 block text-xs font-semibold text-stone-500" :for="`variant-${variant.uid}-price`">Harga</label>
                                        <div class="relative"><span class="input-addon left-3">Rp</span><input :id="`variant-${variant.uid}-price`" :name="`variants[${index}][price]`" x-model="variant.price" x-money required :disabled="!hasVariants" class="input pl-9 tabular-nums"></div>
                                    </div>
                                    <div class="min-w-0">
                                        <label class="mb-1 block text-xs font-semibold text-stone-500" :for="`variant-${variant.uid}-compare`">Harga coret</label>
                                        <div class="relative"><span class="input-addon left-3">Rp</span><input :id="`variant-${variant.uid}-compare`" :name="`variants[${index}][compare_at_price]`" x-model="variant.compare_at_price" x-money placeholder="Opsional" :disabled="!hasVariants" class="input pl-9 tabular-nums"></div>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="mb-1 block text-xs font-semibold text-stone-500">Stok</span>
                                        <x-form.number min="0" x-bind:name="`variants[${index}][stock]`" x-model="variant.stock" required x-bind:disabled="!hasVariants" aria-label="Stok" />
                                    </div>
                                    <div class="min-w-0">
                                        <label class="mb-1 flex items-center gap-1 text-xs font-semibold text-stone-500" :for="`variant-${variant.uid}-sku`">SKU <x-tooltip label="SKU varian" text="Kode unik tiap varian, dipakai untuk update stok massal lewat Excel. Boleh kosong." /></label>
                                        <input :id="`variant-${variant.uid}-sku`" :name="`variants[${index}][sku]`" x-model="variant.sku" maxlength="64" placeholder="Opsional" :disabled="!hasVariants" class="input">
                                    </div>
                                    <div class="min-w-0">
                                        <label class="mb-1 flex items-center gap-1 text-xs font-semibold text-stone-500" :for="`variant-${variant.uid}-weight`">Berat (gram) <x-tooltip label="Berat varian" text="Isi bila berat varian ini berbeda. Kosongkan untuk memakai berat produk." /></label>
                                        <input :id="`variant-${variant.uid}-weight`" type="number" min="1" inputmode="numeric" :name="`variants[${index}][weight]`" x-model="variant.weight" placeholder="Ikut produk" :disabled="!hasVariants" class="input tabular-nums">
                                    </div>
                                    <div class="min-w-0">
                                        <label class="mb-1 flex items-center gap-1 text-xs font-semibold text-stone-500" :for="`variant-${variant.uid}-image`">Foto <x-tooltip label="Foto varian" text="Foto yang ditampilkan saat pelanggan memilih varian ini. Pilihan diambil dari foto yang sudah tersimpan, jadi simpan dulu foto baru." /></label>
                                        <div class="flex items-center gap-2">
                                            <img x-show="variantImage(variant)" :src="variantImage(variant)?.url" alt="" class="size-10 shrink-0 rounded-lg border border-stone-200 object-cover">
                                            <select :id="`variant-${variant.uid}-image`" :name="`variants[${index}][image_id]`" x-model="variant.image_id" :disabled="!hasVariants" class="input min-w-0">
                                                <option value="">Sampul</option>
                                                <template x-for="(image, i) in activeImages" :key="image.id">
                                                    <option :value="String(image.id)" x-text="`Foto ${i + 1}`" :selected="String(image.id) === String(variant.image_id)"></option>
                                                </template>
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <details class="group/tiers mt-3 rounded-xl border border-stone-200 bg-stone-50/60 px-3 py-2" :open="variant.tiers.length > 0">
                                    <summary class="flex cursor-pointer list-none items-center justify-between gap-2 py-1 text-xs font-semibold text-stone-600">
                                        <span class="flex items-center gap-1.5"><x-icon name="tag" class="size-3.5 text-accent-600" /> Harga grosir
                                            <span class="font-normal text-stone-400" x-text="variant.tiers.length ? `(${variant.tiers.length} tingkat)` : '(belum ada)'"></span></span>
                                        <x-icon name="chevron-down" class="size-4 transition group-open/tiers:rotate-180" />
                                    </summary>
                                    <div class="mt-2 pb-1">
                                        <x-admin.wholesale-tiers list="variant.tiers" name="`variants[${index}][wholesale_tiers]`" base="variant.price" disabled="!hasVariants" />
                                        <button type="button" x-show="variants.length > 1" @click="copyTiers(index)" class="mt-2 text-xs font-semibold text-brand-700 hover:underline">Salin ke semua varian</button>
                                    </div>
                                </details>

                                <template x-for="message in rowErrors(index)" :key="message">
                                    <p class="mt-2 text-xs font-medium text-rose-600" x-text="message"></p>
                                </template>
                            </div>
                        </template>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <button type="button" @click="addVariant()" class="btn btn-secondary"><x-icon name="plus" class="size-4" /> Tambah varian</button>
                        <p class="text-sm text-stone-500">Total stok aktif: <span class="font-bold text-stone-900" x-text="totalStock"></span></p>
                    </div>
                    <p class="text-xs text-stone-400">Foto varian dipilih dari foto yang sudah tersimpan. Harga produk di katalog otomatis memakai varian aktif termurah.</p>
                </div>
            </div>

            {{-- Grosir & minimal pembelian --}}
            <div class="card space-y-5 p-6">
                <div>
                    <div class="flex items-center gap-1.5">
                        <h2 class="font-bold text-stone-900">Harga grosir & minimal pembelian</h2>
                        <x-tooltip label="Harga grosir" text="Harga per pcs otomatis turun saat jumlah di keranjang mencapai tingkat tertentu. Jumlah dihitung gabungan semua varian produk ini (5 Hitam + 5 Putih = 10 pcs)."
                                   :tips="['Buat 2–3 tingkat yang mudah diingat, mis. 10, 50, 100 pcs.', 'Harga tiap tingkat harus lebih murah dari tingkat sebelumnya.', 'Pembeli yang butuh lebih banyak bisa minta harga khusus lewat tombol WhatsApp di halaman produk.']" />
                    </div>
                    <p class="text-xs text-stone-500">Tampil sebagai tabel harga di halaman produk dan label “Grosir” di katalog.</p>
                </div>

                <div x-show="!hasVariants">
                    <x-admin.wholesale-tiers list="tiers" name="'wholesale_tiers'" base="basePrice" disabled="hasVariants" />
                </div>
                <p x-show="hasVariants" x-cloak class="rounded-xl bg-stone-50 px-4 py-3 text-sm text-stone-600">
                    Produk ini punya varian: atur harga grosir di tiap kartu varian di atas (bagian “Harga grosir”), lalu pakai “Salin ke semua varian” bila sama.
                </p>
                @foreach ($errors->get('wholesale_tiers*') as $messages)
                    <p class="text-xs font-medium text-rose-600">{{ $messages[0] }}</p>
                @endforeach

                <x-form.number name="min_order_qty" label="Minimal pembelian" :value="$product->min_order_qty ?? 1" min="1" max="999" suffix="pcs" wrapper-class="sm:max-w-xs"
                               hint="1 = bisa beli satuan."
                               tooltip="Jumlah paling sedikit per pesanan untuk produk ini (gabungan semua varian). Keranjang menolak checkout bila kurang."
                               :tooltip-tips="['Biarkan 1 bila produk juga dijual eceran.', 'Untuk produk khusus grosir, samakan dengan tingkat grosir pertama.']" />
            </div>

            <x-admin.seo-fields :model="$product"
                :url="url('/produk').'/'.($product->slug ?: 'nama-produk')"
                :title-fallback="$product->name ?: 'Nama produk'"
                :description-fallback="$editing ? $product->metaDescription() : 'Kosong = memakai awal deskripsi produk.'"
                :title-tips="['Mulai dengan kata yang dicari pembeli, lalu ukuran/bahan, mis. “Frame Akrilik A4 Dinding – Bening 3mm”.']"
                :description-tips="['Sebut keunggulan & alasan beli: harga gudang, bisa grosir, kirim ke seluruh Indonesia.']" />
        </div>

        <div class="space-y-6">
            <div class="card space-y-4 p-6">
                <h2 class="font-bold text-stone-900">Visibilitas</h2>
                <x-form.switch name="is_active" label="Aktif" description="Tampil di toko dan bisa dibeli. Matikan untuk menyembunyikan." :checked="$product->is_active" />
                <x-form.switch name="is_featured" label="Produk unggulan" description="Diprioritaskan di tab Best Seller beranda." :checked="$product->is_featured"
                               tooltip="Dipakai melengkapi tab Best Seller di beranda (mode Otomatis) saat data penjualan belum cukup, didahulukan sebelum produk terbaru." />
            </div>

            <div class="card p-6">
                <x-form.number name="weight" label="Berat" :value="$product->weight" min="1" suffix="gram" required
                               hint="Dipakai untuk menghitung ongkos kirim. Varian bisa punya berat sendiri."
                               tooltip="Ongkir di checkout dihitung dari total berat semua barang di keranjang ke alamat pelanggan."
                               :tooltip-tips="['Isi berat setelah dikemas (produk + kardus/bubble wrap), bukan berat bersih.', 'Berat terlalu kecil membuat ongkir yang dibayar pelanggan kurang dari tagihan kurir.']" />
            </div>

            <x-admin.save-bar class="lg:sticky lg:top-24">
                <button class="btn btn-primary w-full py-3">{{ $editing ? 'Simpan perubahan' : 'Simpan produk' }}</button>
            </x-admin.save-bar>
            @if ($editing)
                {{-- Form hapus ada di luar form utama (form tidak boleh bersarang). --}}
                <button form="delete-product-form" class="btn btn-ghost w-full text-rose-600 hover:bg-rose-50 lg:-mt-3"><x-icon name="trash" class="size-4" /> Hapus produk</button>
            @endif
        </div>
    </form>

    @if ($editing)
        <form id="delete-product-form" method="POST" action="{{ route('admin.products.destroy', $product) }}" class="hidden"
              data-confirm-title="Hapus produk?" data-confirm-ok="Ya, hapus"
              data-confirm="{{ $product->name }} beserta foto, varian, ulasan, dan riwayat stoknya akan dihapus permanen. Pesanan lama tetap tersimpan.">
            @csrf
            @method('DELETE')
        </form>
    @endif
</x-layouts.admin>
