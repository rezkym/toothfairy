<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use Database\Factories\VisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

#[Fillable(['appointment_id', 'patient_id', 'doctor_id', 'branch_id', 'started_at', 'finished_at'])]
class Visit extends Model implements HasMedia
{
    /** @use HasFactory<VisitFactory> */
    use HasFactory;

    use InteractsWithMedia;

    /** Lampiran medis kunjungan; disk `medical` [DL-18, domains/06-clinical-records/data.md §1.8]. */
    public const MEDICAL_FILES_COLLECTION = 'medical_files';

    /** @var array<string, int> */
    protected $attributes = ['odontogram_version' => 0];

    /** @return array{started_at: 'datetime', finished_at: 'datetime', odontogram_version: 'integer'} */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'odontogram_version' => 'integer',
        ];
    }

    /**
     * Kunjungan yang lampirannya boleh dilihat `user` [D-186]; padanan query `VisitPolicy::viewMedicalFiles` (role doctor/assistant
     * + `medical-files.manage`; dokter = pemilik, asisten = assignment aktif pada praktik dan cabang aktif; pembaca semua rekam medis
     * semua kunjungan).
     *
     * @param  Builder<Visit>  $query
     */
    public function scopeFilesViewableBy(Builder $query, User $user): void
    {
        $this->restrictToClinicalScope($query, $user, 'medical-files.manage');
    }

    /**
     * Kunjungan yang boleh dibaca `user` dalam scope praktiknya [D-189]; padanan `VisitPolicy::view` tanpa perluasan "pernah menangani"
     * lintas dokter (D-191 (e): daftar Kunjungan petugas dan tab Kontrol tetap dalam scope ini). Permission `medical-records.view`;
     * pembaca semua rekam medis tidak dibatasi.
     *
     * @param  Builder<Visit>  $query
     */
    public function scopeClinicallyViewableBy(Builder $query, User $user): void
    {
        $this->restrictToClinicalScope($query, $user, 'medical-records.view');
    }

    /**
     * Kunjungan yang ditangani dokter `user` (profil dokter milik user itu) [D-191]; dasar "pernah menangani", riwayat lintas dokter,
     * dan daftar riwayat dokter lain.
     *
     * @param  Builder<Visit>  $query
     */
    public function scopeHandledBy(Builder $query, User $user): void
    {
        $query->whereHas('doctor', fn (Builder $doctor) => $doctor->where('user_id', $user->id));
    }

    /**
     * Kunjungan yang boleh tampil di riwayat satu gigi (domains/07-odontogram/spec.md §4.12). Peran dinilai sekali pada kunjungan yang
     * dibuka (`opened`, sudah lolos `VisitPolicy::view`): pembaca semua rekam medis dan yang bertindak sebagai dokter = semua; yang
     * bertindak sebagai asisten = praktik yang sedang ia bantu, ditambah miliknya sendiri bila ia juga dokter. Yang terakhir sengaja
     * lebih sempit daripada Policy karena pembacaan sebagai asisten tidak dicatat sebagai pembacaan lintas dokter.
     *
     * @param  Builder<Visit>  $query
     */
    public function scopeToothHistoryReadableBy(Builder $query, User $user, Visit $opened): void
    {
        if ($user->readsAllClinicalRecords() || ($user->hasRole('doctor') && ! Gate::forUser($user)->allows('actsAsAssistant', $opened))) {
            return;
        }

        $query->where(function (Builder $scope) use ($user): void {
            if ($user->hasRole('doctor')) {
                $scope->handledBy($user);
            }
            $scope->orWhere(function (Builder $practice) use ($user): void {
                $this->whereAssistedPractice($practice, $user);
            });
        });
    }

    /** @param  Builder<Visit>  $query */
    private function restrictToClinicalScope(Builder $query, User $user, string $permission): void
    {
        if ($user->readsAllClinicalRecords()) {
            return;
        }

        $isDoctor = $user->hasRole('doctor');
        if ($user->hasRole('superadmin') || ! ($isDoctor || $user->hasRole('assistant')) || ! $user->can($permission)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $scope) use ($isDoctor, $user): void {
            if ($isDoctor) {
                $scope->whereHas('doctor', fn (Builder $doctor) => $doctor->where('user_id', $user->id));
            } else {
                $this->whereAssistedPractice($scope, $user);
            }
        });
    }

    /**
     * Kunjungan di praktik (dokter + cabang) aktif tempat `user` punya penugasan asisten aktif.
     *
     * @param  Builder<Visit>  $query
     */
    private function whereAssistedPractice(Builder $query, User $user): void
    {
        $query->whereExists(DB::table('doctor_branches')->selectRaw('1')
            ->join('branches', 'branches.id', '=', 'doctor_branches.branch_id')
            ->join('doctors', 'doctors.id', '=', 'doctor_branches.doctor_id')
            ->join('doctor_assistant_assignments as dsa', fn ($join) => $join
                ->on('dsa.doctor_id', '=', 'doctor_branches.doctor_id')->on('dsa.branch_id', '=', 'doctor_branches.branch_id'))
            ->whereColumn('doctor_branches.doctor_id', 'visits.doctor_id')->whereColumn('doctor_branches.branch_id', 'visits.branch_id')
            ->where('doctor_branches.is_active', true)->where('branches.is_active', true)->where('doctors.is_active', true)
            ->where('dsa.assistant_user_id', $user->id)->where('dsa.status', AssignmentStatus::Active->value));
    }

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    /** @return BelongsTo<Doctor, $this> */
    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Hanya entri aktif; entri yang sudah diganti adalah riwayat dan tidak dimuat relasi ini [D-179].
     *
     * @return HasMany<OdontogramEntry, $this>
     */
    public function odontogramEntries(): HasMany
    {
        return $this->hasMany(OdontogramEntry::class)->active();
    }

    /** @return HasMany<PeriodontalMeasurement, $this> */
    public function periodontalMeasurements(): HasMany
    {
        return $this->hasMany(PeriodontalMeasurement::class)->active()->orderBy('tooth_number')->orderBy('id');
    }

    /** @return HasMany<PeriodontalToothVersion, $this> */
    public function periodontalToothVersions(): HasMany
    {
        return $this->hasMany(PeriodontalToothVersion::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::MEDICAL_FILES_COLLECTION)->useDisk('medical');
    }
}
