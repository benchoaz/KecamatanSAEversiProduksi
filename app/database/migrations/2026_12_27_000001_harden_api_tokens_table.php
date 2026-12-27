<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            if (! Schema::hasColumn('api_tokens', 'description')) {
                $table->string('description', 255)->nullable()->after('name');
            }
            if (! Schema::hasColumn('api_tokens', 'token_prefix')) {
                $table->string('token_prefix', 24)->nullable()->after('token');
            }
            if (! Schema::hasColumn('api_tokens', 'token_last4')) {
                $table->string('token_last4', 4)->nullable()->after('token_prefix');
            }
            if (! Schema::hasColumn('api_tokens', 'rate_limit_per_minute')) {
                $table->unsignedSmallInteger('rate_limit_per_minute')->default(60)->after('abilities');
            }
            if (! Schema::hasColumn('api_tokens', 'rotated_from_id')) {
                $table->unsignedBigInteger('rotated_from_id')->nullable()->after('rate_limit_per_minute');
                $table->index('rotated_from_id');
            }
        });

        // Backfill masked hint from legacy plain_token before dropping it
        if (Schema::hasColumn('api_tokens', 'plain_token')) {
            DB::table('api_tokens')
                ->whereNotNull('plain_token')
                ->where('plain_token', '!=', '')
                ->orderBy('id')
                ->chunkById(100, function ($rows) {
                    foreach ($rows as $row) {
                        $plain = (string) $row->plain_token;
                        DB::table('api_tokens')
                            ->where('id', $row->id)
                            ->update([
                                'token_prefix' => substr($plain, 0, min(12, strlen($plain))),
                                'token_last4' => strlen($plain) >= 4 ? substr($plain, -4) : null,
                            ]);
                    }
                });

            Schema::table('api_tokens', function (Blueprint $table) {
                $table->dropColumn('plain_token');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('api_tokens', function (Blueprint $table) {
            if (! Schema::hasColumn('api_tokens', 'plain_token')) {
                $table->string('plain_token', 64)->nullable()->after('token');
            }
        });

        Schema::table('api_tokens', function (Blueprint $table) {
            $dropColumns = array_values(array_filter([
                Schema::hasColumn('api_tokens', 'description') ? 'description' : null,
                Schema::hasColumn('api_tokens', 'token_prefix') ? 'token_prefix' : null,
                Schema::hasColumn('api_tokens', 'token_last4') ? 'token_last4' : null,
                Schema::hasColumn('api_tokens', 'rate_limit_per_minute') ? 'rate_limit_per_minute' : null,
                Schema::hasColumn('api_tokens', 'rotated_from_id') ? 'rotated_from_id' : null,
            ]));

            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
