<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // upload = file di disk public (products/videos), youtube = link YouTube.
            $table->string('source', 16);
            $table->string('path')->nullable();
            $table->string('youtube_id', 32)->nullable();
            $table->unsignedInteger('size')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table) {
            // Ringkasan untuk lencana "Video" di kartu produk tanpa query tambahan.
            $table->unsignedTinyInteger('video_count')->default(0)->after('sold_count');
        });
    }

    public function down(): void
    {
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('video_count'));
        Schema::dropIfExists('product_videos');
    }
};
