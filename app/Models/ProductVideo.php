<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Video produk: file unggahan (MP4/WebM, diputar langsung di browser) atau link YouTube
 * (diputar lewat youtube-nocookie.com, iframe baru dimuat saat pembeli menekan putar).
 */
#[Fillable(['product_id', 'source', 'path', 'youtube_id', 'size', 'sort_order'])]
class ProductVideo extends Model
{
    public const SOURCE_UPLOAD = 'upload';

    public const SOURCE_YOUTUBE = 'youtube';

    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'size' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleted(function (ProductVideo $video) {
            if ($video->path) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($video->path));
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isYoutube(): bool
    {
        return $this->source === self::SOURCE_YOUTUBE;
    }

    /** URL file video (unggahan) atau halaman YouTube. */
    public function url(): string
    {
        return $this->isYoutube()
            ? 'https://www.youtube.com/watch?v='.$this->youtube_id
            : Storage::disk('public')->url($this->path);
    }

    public function embedUrl(): ?string
    {
        return $this->isYoutube()
            ? 'https://www.youtube-nocookie.com/embed/'.$this->youtube_id.'?autoplay=1&rel=0&playsinline=1&modestbranding=1'
            : null;
    }

    /** Gambar pratinjau: thumbnail YouTube, atau null untuk unggahan (pakai frame pertama video). */
    public function thumbnailUrl(): ?string
    {
        return $this->isYoutube() ? 'https://i.ytimg.com/vi/'.$this->youtube_id.'/hqdefault.jpg' : null;
    }

    /**
     * Ambil ID video dari link YouTube: youtu.be/ID, watch?v=ID, /shorts/ID, /embed/ID, /live/ID.
     */
    public static function parseYoutubeId(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $url)) {
            return $url;
        }

        $parts = parse_url(str_contains($url, '://') ? $url : 'https://'.$url);
        $host = strtolower(preg_replace('/^(www\.|m\.|music\.)/', '', $parts['host'] ?? ''));
        $path = $parts['path'] ?? '';

        $id = match (true) {
            $host === 'youtu.be' => ltrim($path, '/'),
            in_array($host, ['youtube.com', 'youtube-nocookie.com'], true) => (function () use ($parts, $path) {
                parse_str($parts['query'] ?? '', $query);
                if (! empty($query['v']) && is_string($query['v'])) {
                    return $query['v'];
                }

                return preg_match('#^/(?:shorts|embed|live|v)/([^/?]+)#', $path, $m) ? $m[1] : null;
            })(),
            default => null,
        };

        $id = $id !== null ? explode('/', $id)[0] : null;

        return $id !== null && preg_match('/^[A-Za-z0-9_-]{11}$/', $id) ? $id : null;
    }

    /** Batas ukuran unggah per video (KB) = nilai config, tapi tidak melebihi batas PHP server. */
    public static function maxUploadKb(): int
    {
        $limits = [max(1, (int) config('shop.product_videos.max_mb', 50)) * 1024];

        foreach (['upload_max_filesize', 'post_max_size'] as $key) {
            $bytes = self::iniBytes((string) ini_get($key));
            if ($bytes > 0) {
                $limits[] = intdiv($bytes, 1024);
            }
        }

        return min($limits);
    }

    public static function maxVideos(): int
    {
        return max(1, (int) config('shop.product_videos.max', 3));
    }

    private static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1' || $value === '0') {
            return 0;
        }

        $number = (float) $value;

        return (int) match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }
}
