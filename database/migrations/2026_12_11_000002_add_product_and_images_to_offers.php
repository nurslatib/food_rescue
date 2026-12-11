<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Офер-товар ссылается на товар каталога и хранит снимок его фото.
 * title и description снимка уже есть в offers, добавляются только пути к фото:
 * правка или новое фото товара не меняют опубликованные оферы.
 * Старые оферы типа item без товара остаются как есть (product_id = NULL).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->foreignId('product_id')->nullable()->after('partner_id')
                ->constrained()->restrictOnDelete();
            $table->string('image_path')->nullable()->after('description');
            $table->string('thumb_path')->nullable()->after('image_path');

            $table->index('product_id');
        });

        // У сюрприз-бокса состав заранее неизвестен — товара каталога у него не бывает.
        DB::statement("ALTER TABLE offers ADD CONSTRAINT offers_surprise_box_without_product_check
            CHECK (kind <> 'surprise_box' OR product_id IS NULL)");
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_image_pair_check
            CHECK ((image_path IS NULL) = (thumb_path IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_image_pair_check');
        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_surprise_box_without_product_check');

        Schema::table('offers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('product_id');
            $table->dropColumn(['image_path', 'thumb_path']);
        });
    }
};
