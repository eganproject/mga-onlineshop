/**
 * Form produk di admin: galeri foto (urutkan, hapus, unggah baru) dan
 * editor varian (tambah/hapus baris, isi massal harga & stok), dan video
 * produk (link YouTube + unggah file, dengan cek ukuran sebelum dikirim).
 */
const uid = () => crypto.randomUUID?.() ?? String(Math.random());
const digits = (value) => parseInt(String(value ?? '').replace(/\D/g, ''), 10) || 0;
const rupiah = (value) => 'Rp' + Number(value).toLocaleString('id-ID');
const mb = (bytes) => (bytes / 1024 / 1024).toLocaleString('id-ID', { maximumFractionDigits: 1 });

/** ID video dari link YouTube (watch?v=, youtu.be, shorts, embed, live). Dicek ulang di server. */
export function youtubeId(url) {
    const value = String(url ?? '').trim();
    const match = value.match(/^(?:https?:\/\/)?(?:www\.|m\.|music\.)?(?:youtube\.com|youtu\.be|youtube-nocookie\.com)(\/\S*)?$/i);
    if (!match) return null;
    let parsed;
    try {
        parsed = new URL(value.includes('://') ? value : `https://${value}`);
    } catch {
        return null;
    }
    let id = '';
    if (parsed.hostname.toLowerCase().endsWith('youtu.be')) id = parsed.pathname.split('/')[1] ?? '';
    else id = parsed.pathname.match(/^\/(?:shorts|embed|live|v)\/([^/?#]+)/)?.[1] ?? parsed.searchParams.get('v') ?? '';
    return /^[A-Za-z0-9_-]{11}$/.test(id) ? id : null;
}

const withUid = (tiers) => (tiers ?? []).map((tier) => ({ uid: uid(), min_qty: tier.min_qty ?? '', price: tier.price ?? '' }));

export default (config) => ({
    hasVariants: Boolean(config.hasVariants),
    // Tingkat harga grosir produk tanpa varian: [{ uid, min_qty, price }].
    tiers: withUid(config.tiers),
    basePrice: config.defaultPrice ?? '',
    images: config.images, // [{ id, url, removed }]
    uploads: [], // [{ url, name }]
    // Error validasi ikut objek varian, jadi tetap di baris yang benar saat baris lain dihapus.
    variants: config.variants.map((v, i) => ({
        uid: crypto.randomUUID?.() ?? Math.random(),
        ...v,
        tiers: withUid(v.tiers),
        errors: config.variantErrors?.[i] ?? [],
    })),
    bulkPrice: '',
    bulkStock: '',
    maxImages: config.maxImages,

    // Video: tersimpan [{ id, source, url, thumb, removed }], link baru [{ uid, url, id }], file baru [{ name, size, url }].
    videos: config.videos ?? [],
    videoLinks: (config.videoLinks ?? []).map((url) => ({ uid: uid(), url, id: youtubeId(url) })),
    videoUploads: [],
    linkInput: '',
    linkError: '',
    maxVideos: config.maxVideos ?? 5,
    maxVideoBytes: config.maxVideoBytes ?? 0,
    maxPostBytes: config.maxPostBytes ?? 0,
    uploadBytes: 0, // total ukuran foto baru

    get activeImages() {
        return this.images.filter((image) => !image.removed);
    },

    rowErrors(index) {
        return this.variants[index]?.errors ?? [];
    },

    variantImage(variant) {
        if (!variant.image_id) return this.activeImages[0] ?? null;
        return this.activeImages.find((image) => String(image.id) === String(variant.image_id)) ?? null;
    },

    get remainingSlots() {
        return this.maxImages - this.activeImages.length - this.uploads.length;
    },

    move(index, step) {
        const target = index + step;
        if (target < 0 || target >= this.images.length) return;
        [this.images[index], this.images[target]] = [this.images[target], this.images[index]];
    },

    makeCover(index) {
        const [image] = this.images.splice(index, 1);
        this.images.unshift(image);
    },

    previewUploads(event) {
        this.uploads.forEach((upload) => URL.revokeObjectURL(upload.url));
        const files = Array.from(event.target.files);
        this.uploadBytes = files.reduce((sum, file) => sum + file.size, 0);
        this.uploads = files.map((file) => ({
            url: URL.createObjectURL(file),
            name: file.name,
        }));
    },

    /* ---- Video ---- */

    get activeVideos() {
        return this.videos.filter((video) => !video.removed);
    },

    get remainingVideoSlots() {
        return this.maxVideos - this.activeVideos.length - this.videoLinks.length - this.videoUploads.length;
    },

    moveVideo(index, step) {
        const target = index + step;
        if (target < 0 || target >= this.videos.length) return;
        [this.videos[index], this.videos[target]] = [this.videos[target], this.videos[index]];
    },

    addLink() {
        const url = this.linkInput.trim();
        this.linkError = '';
        if (!url) return;
        const id = youtubeId(url);
        if (!id) {
            this.linkError = 'Bukan link YouTube. Salin link dari tombol Bagikan di YouTube, mis. https://youtu.be/…';
            return;
        }
        const exists = this.videos.some((video) => !video.removed && video.youtube_id === id) || this.videoLinks.some((link) => link.id === id);
        if (exists) {
            this.linkError = 'Video ini sudah ada di daftar.';
            return;
        }
        if (this.remainingVideoSlots < 1) {
            this.linkError = `Maksimal ${this.maxVideos} video per produk.`;
            return;
        }
        this.videoLinks.push({ uid: uid(), url, id });
        this.linkInput = '';
    },

    removeLink(index) {
        this.videoLinks.splice(index, 1);
    },

    pickVideos(event) {
        this.videoUploads.forEach((video) => URL.revokeObjectURL(video.url));
        this.videoUploads = Array.from(event.target.files).map((file) => ({
            name: file.name,
            size: file.size,
            url: URL.createObjectURL(file),
            tooBig: this.maxVideoBytes > 0 && file.size > this.maxVideoBytes,
        }));
    },

    clearVideoUploads() {
        this.videoUploads.forEach((video) => URL.revokeObjectURL(video.url));
        this.videoUploads = [];
        if (this.$refs.videoInput) this.$refs.videoInput.value = '';
    },

    /** Pesan bila file video terlalu besar untuk server (form tidak dikirim, supaya isian tidak hilang). */
    get videoProblem() {
        const big = this.videoUploads.find((video) => video.tooBig);
        if (big) return `${big.name} (${mb(big.size)} MB) melebihi batas ${mb(this.maxVideoBytes)} MB per video. Kompres dulu atau pakai link YouTube.`;
        if (this.remainingVideoSlots < 0) return `Maksimal ${this.maxVideos} video per produk. Kurangi video yang dipilih.`;
        const total = this.uploadBytes + this.videoUploads.reduce((sum, video) => sum + video.size, 0);
        if (this.maxPostBytes > 0 && total > this.maxPostBytes * 0.95) {
            return `Total file baru ${mb(total)} MB melebihi batas sekali simpan (${mb(this.maxPostBytes)} MB). Unggah video satu per satu.`;
        }
        return '';
    },

    formatMb(bytes) {
        return `${mb(bytes)} MB`;
    },

    checkUploads(event) {
        if (!this.videoProblem) return;
        event.preventDefault();
        window.toast?.(this.videoProblem, 'error');
        this.$refs.videoSection?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    },

    clearUploads() {
        this.uploads.forEach((upload) => URL.revokeObjectURL(upload.url));
        this.uploads = [];
        this.$refs.uploadInput.value = '';
    },

    addVariant() {
        const last = this.variants[this.variants.length - 1];
        this.variants.push({
            uid: crypto.randomUUID?.() ?? Math.random(),
            id: null,
            name: '',
            sku: '',
            price: last?.price ?? config.defaultPrice ?? '',
            compare_at_price: last?.compare_at_price ?? '',
            stock: 0,
            stock_original: null,
            weight: '',
            image_id: '',
            is_active: true,
            tiers: withUid(last?.tiers),
            errors: [],
        });
        this.$nextTick(() => {
            const row = this.$refs.variantRows?.querySelector('[data-variant-row]:last-of-type');
            row?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            row?.querySelector('input:not([type=hidden])')?.focus({ preventScroll: true });
        });
    },

    removeVariant(index) {
        this.variants.splice(index, 1);
    },

    applyBulk() {
        this.variants.forEach((variant) => {
            if (this.bulkPrice !== '') variant.price = this.bulkPrice;
            if (this.bulkStock !== '') variant.stock = this.bulkStock;
        });
        this.bulkPrice = '';
        this.bulkStock = '';
    },

    /* ---- Harga grosir ---- */

    addTier(list, base) {
        const last = list[list.length - 1];
        const lastQty = digits(last?.min_qty);
        const lastPrice = digits(last?.price) || digits(base);
        list.push({
            uid: uid(),
            min_qty: lastQty ? lastQty * (lastQty < 10 ? 2 : 5) : 10,
            price: lastPrice ? String(Math.round((lastPrice * 0.95) / 500) * 500 || lastPrice - 1) : '',
        });
    },

    /** Pesan bila tingkat tidak masuk akal (dicek ulang di server). */
    tierProblem(list, index, base) {
        const tier = list[index];
        const qty = digits(tier.min_qty);
        const price = digits(tier.price);
        const prev = list[index - 1];
        if (!qty || !price) return '';
        if (qty < 2) return 'Jumlah minimal 2 pcs.';
        if (prev && qty <= digits(prev.min_qty)) return 'Jumlah harus lebih banyak dari tingkat sebelumnya.';
        if (digits(base) && price >= digits(base)) return 'Harga grosir harus lebih murah dari harga normal.';
        if (prev && price >= digits(prev.price)) return 'Harga harus lebih murah dari tingkat sebelumnya.';
        return '';
    },

    tierSummary(list, index, base) {
        const qty = digits(list[index].min_qty);
        const price = digits(list[index].price);
        if (!qty || !price) return 'Isi jumlah & harga per pcs.';
        const next = digits(list[index + 1]?.min_qty);
        const range = next > qty ? `${qty}–${next - 1} pcs` : `${qty} pcs ke atas`;
        const save = digits(base) ? Math.round(100 - (price / digits(base)) * 100) : 0;
        return `Pembeli ${range} bayar ${rupiah(price)}/pcs` + (save > 0 ? ` (hemat ${save}%)` : '');
    },

    /**
     * Salin tingkat grosir varian ke semua varian lain. Jumlah sama; harga ikut persen
     * potongannya bila harga varian berbeda (dibulatkan ke Rp100).
     */
    copyTiers(index) {
        const source = this.variants[index];
        const sourcePrice = digits(source.price);
        this.variants.forEach((variant, i) => {
            const targetPrice = digits(variant.price);
            if (i === index || !targetPrice) return; // varian tanpa harga dilewati
            variant.tiers = withUid(source.tiers.map((tier) => {
                const price = digits(tier.price);
                if (!sourcePrice || !targetPrice || targetPrice === sourcePrice) return tier;
                return { min_qty: tier.min_qty, price: String(Math.max(1, Math.round((targetPrice * (price / sourcePrice)) / 100) * 100)) };
            }));
        });
        window.toast?.(`Harga grosir disalin ke ${this.variants.length - 1} varian lain.`, 'success');
    },

    toggleVariants() {
        if (this.hasVariants && this.variants.length === 0) this.addVariant();
    },

    get totalStock() {
        return this.variants
            .filter((variant) => variant.is_active)
            .reduce((sum, variant) => sum + (parseInt(variant.stock, 10) || 0), 0);
    },
});
