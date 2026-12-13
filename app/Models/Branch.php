<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['clinic_id', 'name', 'address', 'contact_phone', 'timezone', 'is_active'])]
class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /**
     * Nilai yang dicatat audit tambah/ubah cabang [D-241, OQ-31]; nomor kontak sengaja tidak termasuk [D-612].
     *
     * @return array{name: string, address: string|null, timezone: string, is_active: bool}
     */
    public function auditValues(): array
    {
        return ['name' => $this->name, 'address' => $this->address, 'timezone' => $this->timezone, 'is_active' => $this->is_active];
    }

    /** @return BelongsTo<Clinic, $this> */
    public function clinic(): BelongsTo
    {
        return $this->belongsTo(Clinic::class);
    }

    /** @return BelongsToMany<Doctor, $this> */
    public function doctors(): BelongsToMany
    {
        return $this->belongsToMany(Doctor::class, 'doctor_branches')
            ->withPivot(['id', 'is_active'])
            ->withTimestamps();
    }

    /** @return BelongsToMany<User, $this> */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'admin_branches', 'branch_id', 'admin_user_id')->withTimestamps();
    }

    /** @return HasMany<PracticeSchedule, $this> */
    public function practiceSchedules(): HasMany
    {
        return $this->hasMany(PracticeSchedule::class);
    }

    /** @return HasMany<ScheduleException, $this> */
    public function scheduleExceptions(): HasMany
    {
        return $this->hasMany(ScheduleException::class);
    }

    /** @return HasMany<AppointmentSession, $this> */
    public function appointmentSessions(): HasMany
    {
        return $this->hasMany(AppointmentSession::class);
    }
}
