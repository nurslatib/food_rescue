<?php

use App\Enums\OfferStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->id();
            // restrict: удаление заведения стёрло бы историю продаж.
            $table->foreignId('partner_id')->constrained()->restrictOnDelete();
            $table->string('kind', 20);
            $table->string('title');
            $table->text('description')->nullable();
            // Цены в тыйынах.
            $table->unsignedInteger('original_price');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('quantity_total');
            $table->unsignedSmallInteger('quantity_available');
            $table->timestampTz('pickup_start');
            $table->timestampTz('pickup_end');
            $table->date('best_before')->nullable();
            $table->string('status', 20)->default(OfferStatus::Active->value);
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'pickup_end']);
            $table->index('partner_id');
        });

        // Последняя страховка на уровне базы. Основные проверки — в Actions,
        // но если в коде будет ошибка, база не даст сохранить невозможные данные.
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_quantity_available_check
            CHECK (quantity_available >= 0 AND quantity_available <= quantity_total)');
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_price_check
            CHECK (price < original_price)');
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
