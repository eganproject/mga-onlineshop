<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Video produk: file unggahan (disk public) atau link YouTube, tampil di galeri
 * halaman produk. `products.video_count` = ringkasan untuk penanda di kartu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('source', 16); // upload | youtube
            $table->string('path')->nullable();
            $table->string('youtube_id', 20)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedTinyInteger('video_count')->default(0)->after('has_variants');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('video_count');
        });
        Schema::dropIfExists('product_videos');
    }
};
