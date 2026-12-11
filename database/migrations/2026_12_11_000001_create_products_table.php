<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Каталог товаров заведения. Офер типа item создаётся из товара и копирует
 * его название, описание и фото (снимок на момент публикации).
 * Товары физически не удаляются — только архивируются (archived_at):
 * на них ссылаются опубликованные оферы.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->string('name', 100);
            $table->text('description')->nullable();
            // Пути на диске public: обработанное фото (WebP, до 1200 px) и миниатюра (400 px).
            $table->string('image_path')->nullable();
            $table->string('thumb_path')->nullable();
            // Обычная цена в тыйынах — подставляется в форму офера, там её можно поменять.
            $table->unsignedInteger('default_original_price')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            // Список «Мои товары»: товары своего заведения, отдельно активные и архив.
            $table->index(['partner_id', 'archived_at']);
        });

        DB::statement('ALTER TABLE products ADD CONSTRAINT products_default_original_price_check
            CHECK (default_original_price IS NULL OR default_original_price > 0)');
        // Миниатюра без фото не бывает и наоборот: обработка всегда создаёт оба файла.
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_image_pair_check
            CHECK ((image_path IS NULL) = (thumb_path IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
