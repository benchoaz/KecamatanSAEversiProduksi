<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commodity_prices')) {
            Schema::create('commodity_prices', function (Blueprint $table) {
                $table->id();
                $table->string('area_code', 50)->default('probolinggokab');
                $table->string('area_name', 120)->default('Kabupaten Probolinggo');
                $table->string('market_code', 32)->default('85');
                $table->string('market_name', 120)->default('Pasar Semampir (Kraksaan)');
                $table->string('commodity_slug', 100);
                $table->string('commodity_name', 140);
                $table->string('category', 80)->nullable();
                $table->string('unit', 40)->default('kg');
                $table->boolean('is_featured')->default(false);
                $table->unsignedSmallInteger('sort_order')->default(999);
                $table->unsignedInteger('price_yesterday')->default(0);
                $table->unsignedInteger('price_today')->default(0);
                $table->integer('change_amount')->default(0);
                $table->decimal('change_percent', 7, 2)->default(0);
                $table->string('trend', 12)->default('flat'); // up, down, flat
                $table->date('effective_date');
                $table->string('source', 40)->default('siskaperbapo'); // siskaperbapo, manual_kecamatan
                $table->string('notes', 255)->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamp('fetched_at')->nullable();
                $table->timestamps();

                $table->unique(
                    ['area_code', 'market_code', 'commodity_slug', 'effective_date'],
                    'uq_commodity_area_market_slug_date'
                );
                $table->index(['area_code', 'market_code', 'effective_date'], 'idx_commodity_lookup');
                $table->index(['is_featured', 'sort_order'], 'idx_commodity_featured');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('commodity_prices');
    }
};
