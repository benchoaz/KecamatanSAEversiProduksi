<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('desa_service_operators')) {
            Schema::create('desa_service_operators', function (Blueprint $table) {
                $table->id();
                $table->foreignId('desa_id')->constrained('desa')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('nama', 150);
                $table->string('jabatan', 120)->nullable();
                $table->string('whatsapp', 25)->unique();
                $table->boolean('is_primary')->default(false);
                $table->string('status', 30)->default('menunggu_verifikasi');
                $table->string('otp_code', 10)->nullable();
                $table->timestamp('otp_expires_at')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['desa_id', 'status']);
            });
        }

        if (! Schema::hasTable('desa_confirmations')) {
            Schema::create('desa_confirmations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('public_service_id')->constrained('public_services')->cascadeOnDelete();
                $table->foreignId('desa_id')->nullable()->constrained('desa')->nullOnDelete();
                $table->foreignId('operator_id')->nullable()->constrained('desa_service_operators')->nullOnDelete();
                $table->string('decision', 30);
                $table->text('reason')->nullable();
                $table->string('responded_from', 30)->nullable();
                $table->string('channel', 25)->default('whatsapp');
                $table->timestamp('notified_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->index(['public_service_id', 'decision']);
            });
        }

        Schema::table('public_services', function (Blueprint $table) {
            if (! Schema::hasColumn('public_services', 'desa_confirmation_status')) {
                $table->string('desa_confirmation_status', 30)->default('tidak_perlu')->after('status');
            }
            if (! Schema::hasColumn('public_services', 'desa_confirmed_at')) {
                $table->timestamp('desa_confirmed_at')->nullable()->after('desa_confirmation_status');
            }
            if (! Schema::hasColumn('public_services', 'desa_confirmed_by')) {
                $table->foreignId('desa_confirmed_by')->nullable()->after('desa_confirmed_at')
                    ->constrained('desa_service_operators')->nullOnDelete();
            }
            if (! Schema::hasColumn('public_services', 'desa_confirm_token')) {
                $table->string('desa_confirm_token', 64)->nullable()->unique()->after('desa_confirmed_by');
            }
            if (! Schema::hasColumn('public_services', 'submitted_by_user_id')) {
                $table->foreignId('submitted_by_user_id')->nullable()->after('desa_confirm_token')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('public_services', 'risk_flag')) {
                $table->boolean('risk_flag')->default(false)->after('submitted_by_user_id');
            }
            if (! Schema::hasColumn('public_services', 'desa_sla_reminded_at')) {
                $table->timestamp('desa_sla_reminded_at')->nullable()->after('risk_flag');
            }
            if (! Schema::hasColumn('public_services', 'desa_sla_escalated_at')) {
                $table->timestamp('desa_sla_escalated_at')->nullable()->after('desa_sla_reminded_at');
            }
        });

        Schema::table('master_layanan', function (Blueprint $table) {
            if (! Schema::hasColumn('master_layanan', 'requires_desa_confirmation')) {
                $table->boolean('requires_desa_confirmation')->default(false)->after('has_nodes');
            }
            if (! Schema::hasColumn('master_layanan', 'desa_sla_hours')) {
                $table->unsignedSmallInteger('desa_sla_hours')->default(2)->after('requires_desa_confirmation');
            }
        });

        // Bootstrap Spatie role & permissions safely
        if (Schema::hasTable('roles')) {
            $role = DB::table('roles')->where('name', 'operator_layanan_desa')->where('guard_name', 'web')->first();
            if (! $role) {
                $roleId = DB::table('roles')->insertGetId([
                    'name' => 'operator_layanan_desa',
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $roleId = $role->id;
            }

            if (Schema::hasTable('permissions') && Schema::hasTable('role_has_permissions')) {
                $superAdminRoleId = DB::table('roles')->where('name', 'Super Admin')->where('guard_name', 'web')->value('id');
                $permNames = ['view_old_inbox', 'confirm_old_submission', 'assist_old_submission'];

                foreach ($permNames as $permName) {
                    $perm = DB::table('permissions')->where('name', $permName)->where('guard_name', 'web')->first();
                    if (! $perm) {
                        $permId = DB::table('permissions')->insertGetId([
                            'name' => $permName,
                            'guard_name' => 'web',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        $permId = $perm->id;
                    }

                    DB::table('role_has_permissions')->insertOrIgnore([
                        'permission_id' => $permId,
                        'role_id' => $roleId,
                    ]);
                    if ($superAdminRoleId) {
                        DB::table('role_has_permissions')->insertOrIgnore([
                            'permission_id' => $permId,
                            'role_id' => $superAdminRoleId,
                        ]);
                    }
                }
            }
        }

        // Enable mandatory confirmation for village-letter-based services (PRD §6)
        if (Schema::hasTable('master_layanan')) {
            DB::table('master_layanan')
                ->where(function ($q) {
                    foreach (['sktm', 'domisili', 'nikah', 'bpjs', 'pindah', 'kedatangan'] as $kw) {
                        $q->orWhere('slug', 'like', "%{$kw}%")
                            ->orWhere('nama_layanan', 'like', "%{$kw}%");
                    }
                })
                ->update(['requires_desa_confirmation' => true]);
        }

        try {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        } catch (\Throwable $e) {
            // ignore during isolated migration
        }
    }

    public function down(): void
    {
        Schema::table('master_layanan', function (Blueprint $table) {
            $cols = [];
            foreach (['requires_desa_confirmation', 'desa_sla_hours'] as $c) {
                if (Schema::hasColumn('master_layanan', $c)) {
                    $cols[] = $c;
                }
            }
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('public_services', function (Blueprint $table) {
            if (Schema::hasColumn('public_services', 'desa_confirmed_by')) {
                $table->dropForeign(['desa_confirmed_by']);
            }
            if (Schema::hasColumn('public_services', 'submitted_by_user_id')) {
                $table->dropForeign(['submitted_by_user_id']);
            }
            $cols = [];
            foreach ([
                'desa_confirmation_status',
                'desa_confirmed_at',
                'desa_confirmed_by',
                'desa_confirm_token',
                'submitted_by_user_id',
                'risk_flag',
                'desa_sla_reminded_at',
                'desa_sla_escalated_at',
            ] as $c) {
                if (Schema::hasColumn('public_services', $c)) {
                    $cols[] = $c;
                }
            }
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::dropIfExists('desa_confirmations');
        Schema::dropIfExists('desa_service_operators');
    }
};
