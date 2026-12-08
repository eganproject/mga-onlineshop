<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Video produk di galeri halaman produk: file unggahan (`source` = upload, disk public)
 * atau link YouTube (`source` = youtube, diputar lewat youtube-nocookie.com).
 */
#[Fillable(['product_id', 'source', 'path', 'youtube_id', 'sort_order'])]
class ProductVideo extends Model
{
    public const UPLOAD = 'upload';

    public const YOUTUBE = 'youtube';

    /** Format yang diterima: MP4 (H.264) paling aman diputar di semua HP. */
    public const MIMETYPES = ['video/mp4', 'video/webm', 'video/quicktime'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (ProductVideo $video) => $video->path && DB::afterCommit(
            fn () => Storage::disk('public')->delete($video->path)
        ));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isYoutube(): bool
    {
        return $this->source === self::YOUTUBE;
    }

    /** URL file video (unggahan) atau halaman tonton YouTube. */
    public function url(): string
    {
        return $this->isYoutube()
            ? 'https://www.youtube.com/watch?v='.$this->youtube_id
            : Storage::disk('public')->url($this->path);
    }

    /** Pemutar YouTube tanpa cookie pelacak sebelum diputar. */
    public function embedUrl(bool $autoplay = true): ?string
    {
        if (! $this->isYoutube()) {
            return null;
        }

        return 'https://www.youtube-nocookie.com/embed/'.$this->youtube_id.'?rel=0&playsinline=1'.($autoplay ? '&autoplay=1' : '');
    }

    /** Gambar pratinjau: YouTube punya thumbnail; video unggahan memakai frame pertamanya. */
    public function thumbnailUrl(): ?string
    {
        return $this->isYoutube() ? 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg' : null;
    }

    /** Data untuk galeri (Alpine/PhotoSwipe). */
    public function toMedia(): array
    {
        return [
            'type' => 'video',
            'id' => $this->id,
            'source' => $this->source,
            'url' => $this->url(),
            'embed' => $this->embedUrl(),
            'thumb' => $this->thumbnailUrl(),
        ];
    }

    /**
     * Ambil ID video dari link YouTube: youtube.com/watch?v=, youtu.be/, /shorts/, /embed/, /live/.
     * Null bila bukan link YouTube yang valid.
     */
    public static function youtubeId(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
            return null; // hanya link lengkap, supaya admin tidak salah tempel kode lain
        }

        if (! preg_match('~^(?:https?://)?(?:www\.|m\.|music\.)?(youtube\.com|youtu\.be|youtube-nocookie\.com)(/[^\s]*)?$~i', $url, $m)) {
            return null;
        }

        $host = strtolower($m[1]);
        $parts = parse_url(str_contains($url, '://') ? $url : 'https://'.$url);
        $path = $parts['path'] ?? '';

        if ($host === 'youtu.be') {
            $id = explode('/', ltrim($path, '/'))[0] ?? '';
        } elseif (preg_match('~^/(?:shorts|embed|live|v)/([^/?#]+)~', $path, $pm)) {
            $id = $pm[1];
        } else {
            parse_str($parts['query'] ?? '', $query);
            $id = is_string($query['v'] ?? null) ? $query['v'] : '';
        }

        return preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    /**
     * Batas ukuran satu file video (KB) = nilai config, dibatasi upload_max_filesize &
     * post_max_size PHP di server supaya pesan di form sesuai kenyataan.
     */
    public static function maxUploadKb(): int
    {
        $configured = (int) config('shop.product_videos.max_upload_mb', 50) * 1024;
        $limits = array_filter([
            $configured,
            self::iniKb('upload_max_filesize'),
            self::iniKb('post_max_size'),
        ]);

        return max(1024, min($limits));
    }

    /** Batas total satu kali simpan form (byte), dipakai cek di browser. */
    public static function maxPostBytes(): int
    {
        return (self::iniKb('post_max_size') ?: 0) * 1024;
    }

    private static function iniKb(string $key): int
    {
        $value = trim((string) ini_get($key));
        if ($value === '' || $value === '0' || $value === '-1') {
            return 0;
        }

        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 * 1024,
            'm' => $number * 1024,
            'k' => $number,
            default => $number / 1024,
        };
    }
}
