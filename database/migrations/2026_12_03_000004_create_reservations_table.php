<?php

use App\Enums\ReservationStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            // Цена фиксируется в момент брони: если заведение потом изменит офер,
            // покупатель заплатит столько, сколько видел.
            $table->unsignedInteger('unit_price');
            $table->unsignedInteger('total_price');
            $table->unsignedInteger('commission_amount')->nullable();
            $table->char('pickup_code', config('foodrescue.reservation.pickup_code_length'));
            $table->string('status', 20)->default(ReservationStatus::Reserved->value);
            // Каждой смене статуса — своя метка времени. Метки не перезаписываются,
            // на них потом строится витрина для аналитики.
            $table->timestampTz('reserved_at');
            $table->timestampTz('picked_up_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampTz('no_show_at')->nullable();
            $table->timestampsTz();

            $table->unique(['offer_id', 'pickup_code']);
            $table->index(['offer_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        DB::statement('ALTER TABLE reservations ADD CONSTRAINT reservations_quantity_check
            CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
