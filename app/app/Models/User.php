<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Traits\Auditable;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasName
{
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Determine if the user can access the given Filament panel.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        if (strtolower((string) ($this->status ?? self::STATUS_AKTIF)) !== self::STATUS_AKTIF) {
            return false;
        }

        if ($panel->getId() === 'admin') {
            return $this->isSuperAdmin() ||
                   $this->isOperatorKecamatan() ||
                   $this->isVerifikator() ||
                   $this->isModuleAdmin();
        }

        if ($panel->getId() === 'desa') {
            return $this->isOperatorDesa() || $this->isSuperAdmin();
        }

        return false;
    }

    /**
     * Get the name of the user for Filament.
     */
    public function getFilamentName(): string
    {
        return $this->nama_lengkap ?? $this->username;
    }

    // Always load role with user to prevent N+1 queries
    protected $with = ['role'];

    protected $fillable = [
        'nama_lengkap',
        'username',
        'password',
        'role_id',
        'desa_id',
        'status',
        'last_login',
        'force_logout_at',
        'must_change_password',
        'foto',
        'no_hp',
    ];

    const STATUS_AKTIF = 'aktif';

    const STATUS_NONAKTIF = 'nonaktif';

    // Role Constants
    const ROLE_SUPER_ADMIN = 'Super Admin';

    const ROLE_SUPER_ADMIN_KABUPATEN = 'super_admin_kabupaten';

    const ROLE_OPERATOR_KECAMATAN = 'Operator Kecamatan';

    const ROLE_OPERATOR_DESA = 'Operator Desa';

    const ROLE_OPERATOR_LAYANAN_DESA = 'operator_layanan_desa';

    const ROLE_VERIFIKATOR = 'Verifikator';

    const ROLE_AUDITOR = 'Auditor';

    const ROLE_ADMIN_PELAYANAN = 'pelayanan_admin';

    const ROLE_TRANTIBUM_ADMIN = 'trantibum_admin';

    const ROLE_UMKM_ADMIN = 'umkm_admin';

    const ROLE_LOKER_ADMIN = 'loker_admin';

    public const CORE_ASSIGNABLE_ROLES = [
        self::ROLE_SUPER_ADMIN,
        self::ROLE_SUPER_ADMIN_KABUPATEN,
        self::ROLE_OPERATOR_KECAMATAN,
        self::ROLE_OPERATOR_DESA,
        self::ROLE_OPERATOR_LAYANAN_DESA,
        self::ROLE_VERIFIKATOR,
        self::ROLE_AUDITOR,
    ];

    public const DESA_SCOPED_ROLES = [
        self::ROLE_OPERATOR_DESA,
        'operator_desa',
        self::ROLE_OPERATOR_LAYANAN_DESA,
    ];

    public function isModuleAdmin()
    {
        return in_array($this->role_name ?? '', [
            self::ROLE_ADMIN_PELAYANAN,
            self::ROLE_TRANTIBUM_ADMIN,
            self::ROLE_UMKM_ADMIN,
            self::ROLE_LOKER_ADMIN,
            'Admin Pelayanan',
        ]);
    }

    public function isAdminPelayanan()
    {
        return in_array($this->role_name ?? '', ['pelayanan_admin', 'Admin Pelayanan']);
    }

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'last_login' => 'datetime',
        'force_logout_at' => 'datetime',
        'must_change_password' => 'boolean',
    ];

    // Cache role name to avoid repeated lookups
    protected $appends = ['role_name'];

    public function getRoleNameAttribute()
    {
        return $this->role->name ?? $this->role->nama_role ?? null;
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function desa()
    {
        return $this->belongsTo(Desa::class);
    }

    // Helper to check role (accepts string, array, or BackedEnum)
    public function hasRole($roleName, $guard = null)
    {
        $names = is_array($roleName) ? $roleName : [$roleName];
        $normalized = array_map(
            fn ($r) => $r instanceof \BackedEnum ? (string) $r->value : (string) $r,
            $names
        );

        // 1. Direct check against the loaded 'role' relationship (Legacy support)
        // This is often faster as the role is eager-loaded via $with = ['role']
        if ($this->role && (in_array($this->role->name, $normalized, true) || in_array($this->role->nama_role ?? '', $normalized, true))) {
            return true;
        }

        // 2. Check via Spatie's roles relationship if the trait is used
        if (method_exists($this, 'roles')) {
            try {
                // We use exists() to avoid loading all roles if not needed
                if ($this->roles()->whereIn('name', $normalized)->exists()) {
                    return true;
                }
            } catch (\Exception $e) {
                // Fallback to local check if Spatie roles are not accessible
            }
        }

        return false;
    }

    public function isSuperAdmin()
    {
        return $this->hasRole('Super Admin');
    }

    public function isKabupatenSuperAdmin(): bool
    {
        $roleName = strtolower(trim((string) ($this->role?->name ?? $this->role?->nama_role ?? '')));

        return $roleName === self::ROLE_SUPER_ADMIN_KABUPATEN
            || $this->hasRole(self::ROLE_SUPER_ADMIN_KABUPATEN);
    }

    public function isCoreSuperAdmin(): bool
    {
        return $this->isSuperAdmin()
            || $this->username === 'admin'
            || $this->isKabupatenSuperAdmin();
    }

    public function canManageUsers(): bool
    {
        return $this->isCoreSuperAdmin() || $this->isOperatorKecamatan();
    }

    public function isDesaScoped(): bool
    {
        return in_array(
            strtolower(trim((string) ($this->role_name ?? ''))),
            array_map('strtolower', self::DESA_SCOPED_ROLES),
            true
        );
    }

    public function isOperatorKecamatan()
    {
        return $this->hasRole('Operator Kecamatan');
    }

    public function isOperatorDesa()
    {
        return $this->hasRole(self::ROLE_OPERATOR_DESA);
    }

    public function isOperatorLayananDesa(): bool
    {
        return $this->hasRole(self::ROLE_OPERATOR_LAYANAN_DESA);
    }

    public function isVerifikator()
    {
        return $this->hasRole(self::ROLE_VERIFIKATOR);
    }

    public function isAuditor()
    {
        return $this->hasRole(self::ROLE_AUDITOR);
    }

    public function submissions()
    {
        return $this->hasMany(Submission::class, 'submitted_by');
    }

    // Relationships to listing owners
    public function umkms()
    {
        return $this->hasMany(Umkm::class, 'owner_user_id');
    }

    public function lokers()
    {
        return $this->hasMany(Loker::class, 'owner_user_id');
    }

    public function jasas()
    {
        return $this->hasMany(UmkmLocal::class, 'owner_user_id')->where('module', UmkmLocal::MODULE_JASA);
    }

    public function umkmLocals()
    {
        return $this->hasMany(UmkmLocal::class, 'owner_user_id');
    }

    public function auditLogs()
    {
        return $this->hasMany(AuditLog::class, 'user_id');
    }

    public function desaServiceOperators()
    {
        return $this->hasMany(DesaServiceOperator::class, 'user_id');
    }
}
