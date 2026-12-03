<?php

use App\Enums\PartnerStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type', 20);
            $table->text('description')->nullable();
            $table->string('address');
            $table->string('district', 20);
            // 6 знаков после запятой — это точность около 10 см, для карты хватает.
            $table->decimal('lat', 9, 6);
            $table->decimal('lng', 9, 6);
            $table->string('phone', 13);
            $table->string('status', 20)->default(PartnerStatus::Pending->value);
            // Базисные пункты: 1200 = 12%. Целое число, чтобы комиссию считать без float.
            $table->unsignedInteger('commission_rate_bp')
                ->default(config('foodrescue.commission.default_rate_bp'));
            $table->decimal('rating_avg', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);
            $table->timestampsTz();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
