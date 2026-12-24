<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\AssignmentStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string $password
 * @property bool $must_change_password
 * @property AccountStatus $account_status
 * @property bool $is_primary_superadmin Penanda Superadmin utama; tidak fillable, diisi eksplisit [D-220 (1), D-221]
 * @property int|null $created_for_branch_id Cabang pembuat akun asisten buatan Admin cabang; null untuk akun lain [D-627]
 * @property CarbonImmutable|null $last_login_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'phone', 'password', 'must_change_password', 'account_status', 'last_login_at', 'created_for_branch_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    /** @return HasOne<Doctor, $this> */
    public function doctor(): HasOne
    {
        return $this->hasOne(Doctor::class);
    }

    /**
     * Penugasan akun ini sebagai asisten dokter (semua status) [MT-T10.4-03: lingkup Admin cabang atas akun asisten].
     *
     * @return HasMany<DoctorAssistantAssignment, $this>
     */
    public function assistantAssignments(): HasMany
    {
        return $this->hasMany(DoctorAssistantAssignment::class, 'assistant_user_id');
    }

    /** @return BelongsToMany<Branch, $this> */
    public function adminBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'admin_branches', 'admin_user_id', 'branch_id')->withTimestamps();
    }

    /**
     * Cabang AKTIF yang dipegang Admin, urut ID [D-627, D-628]: pilihan cabang isian baru dan batas id yang diterima server.
     *
     * @return Collection<int, Branch>
     */
    public function activeAdminBranches(): Collection
    {
        return $this->loadMissing('adminBranches')->adminBranches->where('is_active', true)->sortBy('id')->values();
    }

    /**
     * Id cabang aktif yang dipegang Admin, urut ID [D-627, D-628]: batas id yang diterima server pada isian cabang.
     *
     * @return list<int>
     */
    public function activeAdminBranchIds(): array
    {
        return array_values($this->activeAdminBranches()->map(fn (Branch $branch): int => $branch->id)->all());
    }

    /**
     * Cabang yang dipegang Admin [D-244 butir 1]. Relasi dimuat sekali dan dipakai ulang oleh setiap pemeriksaan izin
     * pada instance yang sama (`Gate::before`); `refresh()` memuat ulang relasi yang sudah dimuat.
     */
    public function administersBranch(Branch|int $branch): bool
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return $this->loadMissing('adminBranches')->adminBranches->contains('id', $branchId);
    }

    /**
     * Admin tanpa cabang [D-244 butir 3, ACCESS-09]: ber-role `admin`, bukan Superadmin/dokter/asisten, dan tanpa baris
     * `admin_branches`. Akun seperti ini ditolak semua kemampuan dan menerima daftar izin kosong di frontend.
     * Role dicek lebih dulu agar pengguna non-Admin tidak pernah menyentuh `admin_branches`.
     */
    public function isAdminWithoutBranch(): bool
    {
        return $this->hasRole('admin')
            && ! $this->hasAnyRole(['superadmin', 'doctor', 'assistant'])
            && $this->loadMissing('adminBranches')->adminBranches->isEmpty();
    }

    /**
     * Hak baca klinis tingkat role [domains/06-clinical-records/backend.md §4.1, D-244 butir 4]: pembaca semua rekam medis, atau dokter/asisten
     * berizin `medical-records.view`; bukan Admin (kecuali akun itu juga dokter/asisten). Scope per kunjungan tetap diperiksa Policy/query.
     */
    public function mayViewClinicalRecords(): bool
    {
        return $this->readsAllClinicalRecords()
            || (! $this->hasRole('superadmin') && $this->hasAnyRole(['doctor', 'assistant']) && $this->can('medical-records.view'));
    }

    /**
     * Superadmin berizin `medical-records.view` membaca semua rekam medis di semua cabang, tanpa hak ubah
     * (domains/06-clinical-records/spec.md §2); setiap pembukaan dicatat `LogSuperadminMedicalRead`.
     */
    public function readsAllClinicalRecords(): bool
    {
        return $this->hasRole('superadmin') && $this->can('medical-records.view');
    }

    /**
     * Admin yang dibatasi cabang [D-242, D-244]: ber-role `admin` dan bukan Superadmin. Pemegang izin non-Admin (D-244 P4)
     * dan Superadmin tidak dibatasi.
     */
    public function isBranchScopedAdmin(): bool
    {
        return $this->hasRole('admin') && ! $this->hasRole('superadmin');
    }

    /**
     * Dokter yang hanya mengurus tindakan dan RME [D-266]: ber-role `doctor` tanpa `assistant`, `admin`, atau `superadmin`.
     * Dokter seperti ini tidak mendaftarkan walk-in dan tidak mengubah jadwal janji pasien. Akun ganda (mis. dokter yang juga
     * asisten) tetap memegang tugas operasional dari peran lainnya.
     */
    public function isClinicalOnlyDoctor(): bool
    {
        return $this->hasRole('doctor') && ! $this->hasAnyRole(['assistant', 'admin', 'superadmin']);
    }

    /**
     * Kalender dashboard asisten [D-307]: ber-role `assistant` dan bukan dokter, admin, atau Superadmin. Akun ganda [D-133]
     * tetap memakai `staff/dashboard` lama.
     */
    public function usesAssistantCalendar(): bool
    {
        return $this->hasRole('assistant') && ! $this->hasAnyRole(['doctor', 'admin', 'superadmin']);
    }

    public function ownsPatient(Patient $patient): bool
    {
        return $patient->account_user_id === $this->id;
    }

    public function canOperatePractice(Doctor $doctor, Branch $branch): bool
    {
        if ($this->hasRole('superadmin')) {
            return true;
        }

        // Praktik sah = pasangan, dokter, dan cabang aktif [D-511]; syarat yang sama dengan `DoctorBranch::scopeOperableBy`.
        if (! DoctorBranch::query()->where('doctor_id', $doctor->id)->where('branch_id', $branch->id)->where('is_active', true)
            ->whereHas('doctor', fn (Builder $query) => $query->where('is_active', true))
            ->whereHas('branch', fn (Builder $query) => $query->where('is_active', true))->exists()) {
            return false;
        }

        if ($doctor->user_id === $this->id) {
            return true;
        }

        // Admin cabang [D-242, D-244 butir 4]: praktik aktif di cabang miliknya; Admin tanpa cabang tidak punya baris `admin_branches`.
        if ($this->hasRole('admin') && $this->administersBranch($branch)) {
            return true;
        }

        return $this->hasRole('assistant') && DoctorAssistantAssignment::query()
            ->where('assistant_user_id', $this->id)
            ->where('doctor_id', $doctor->id)
            ->where('branch_id', $branch->id)
            ->where('status', AssignmentStatus::Active)
            ->exists();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'account_status' => AccountStatus::class,
            'is_primary_superadmin' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
