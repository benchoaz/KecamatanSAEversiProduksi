<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();

        // 1. Repoint users.role_id foreign key from legacy_roles -> roles (Spatie)
        if ($driver !== 'sqlite' && Schema::hasTable('users') && Schema::hasTable('roles')) {
            $fkRows = DB::select(
                "SELECT CONSTRAINT_NAME, REFERENCED_TABLE_NAME
                 FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME = 'users'
                   AND COLUMN_NAME = 'role_id'
                   AND REFERENCED_TABLE_NAME IS NOT NULL"
            );

            $needsRepoint = false;
            foreach ($fkRows as $fk) {
                if ($fk->REFERENCED_TABLE_NAME !== 'roles') {
                    $needsRepoint = true;
                    DB::statement("ALTER TABLE `users` DROP FOREIGN KEY `{$fk->CONSTRAINT_NAME}`");
                }
            }

            if ($needsRepoint || empty($fkRows)) {
                // Ensure every existing user's role_id maps to an existing roles.id
                $validRoleIds = DB::table('roles')->pluck('id')->all();
                $fallbackRoleId = DB::table('roles')->where('name', 'Super Admin')->value('id')
                    ?? ($validRoleIds[0] ?? null);

                DB::statement('ALTER TABLE `users` MODIFY `role_id` BIGINT UNSIGNED NULL');

                if (! empty($validRoleIds)) {
                    DB::table('users')
                        ->whereNotNull('role_id')
                        ->whereNotIn('role_id', $validRoleIds)
                        ->update(['role_id' => $fallbackRoleId]);
                }

                // Re-add FK only if not already pointing to roles
                $existingRolesFk = DB::select(
                    "SELECT CONSTRAINT_NAME
                     FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                     WHERE TABLE_SCHEMA = DATABASE()
                       AND TABLE_NAME = 'users'
                       AND COLUMN_NAME = 'role_id'
                       AND REFERENCED_TABLE_NAME = 'roles'"
                );

                if (empty($existingRolesFk)) {
                    DB::statement(
                        'ALTER TABLE `users`
                         ADD CONSTRAINT `users_role_id_foreign`
                         FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
                         ON DELETE SET NULL'
                    );
                }
            }
        }

        // 2. Widen personil_desa.status ENUM & add termination columns
        if (Schema::hasTable('personil_desa')) {
            if ($driver !== 'sqlite' && Schema::hasColumn('personil_desa', 'status')) {
                DB::statement(
                    "ALTER TABLE `personil_desa`
                     MODIFY COLUMN `status`
                     ENUM('draft','dikirim','dikembalikan','diterima','permohonan_revisi')
                     NOT NULL DEFAULT 'draft'"
                );
            }

            Schema::table('personil_desa', function (Blueprint $table) {
                if (! Schema::hasColumn('personil_desa', 'status_keaktifan')) {
                    $table->string('status_keaktifan', 30)->default('aktif');
                }
                if (! Schema::hasColumn('personil_desa', 'tanggal_nonaktif')) {
                    $table->date('tanggal_nonaktif')->nullable();
                }
                if (! Schema::hasColumn('personil_desa', 'alasan_nonaktif')) {
                    $table->text('alasan_nonaktif')->nullable();
                }
            });
        }

        // 3. Add nullable verified_by & verified_at to dokumen_desa
        if (Schema::hasTable('dokumen_desa')) {
            Schema::table('dokumen_desa', function (Blueprint $table) {
                if (! Schema::hasColumn('dokumen_desa', 'verified_by')) {
                    $table->unsignedBigInteger('verified_by')->nullable();
                }
                if (! Schema::hasColumn('dokumen_desa', 'verified_at')) {
                    $table->timestamp('verified_at')->nullable();
                }
            });
        }

        // 4. Widen submission.status ENUM to include reviewed & rejected
        if (Schema::hasTable('submission') && $driver !== 'sqlite' && Schema::hasColumn('submission', 'status')) {
            DB::statement(
                "ALTER TABLE `submission`
                 MODIFY COLUMN `status`
                 ENUM('draft','ready','submitted','returned','resubmitted','reviewed','approved','rejected')
                 NOT NULL DEFAULT 'draft'"
            );
        }

        // 5. Add nullable created_by to pembangunan_logbooks
        if (Schema::hasTable('pembangunan_logbooks')) {
            Schema::table('pembangunan_logbooks', function (Blueprint $table) {
                if (! Schema::hasColumn('pembangunan_logbooks', 'created_by')) {
                    $table->unsignedBigInteger('created_by')->nullable();
                }
            });
        }

        // 6. Make riwayat_jabatan_personil.tmt_baru nullable if present
        if (Schema::hasTable('riwayat_jabatan_personil') && Schema::hasColumn('riwayat_jabatan_personil', 'tmt_baru') && $driver !== 'sqlite') {
            DB::statement('ALTER TABLE `riwayat_jabatan_personil` MODIFY COLUMN `tmt_baru` DATE NULL');
        }
    }

    public function down(): void
    {
        // Forward-safe migration: do not destructively shrink enums or drop active columns
    }
};
