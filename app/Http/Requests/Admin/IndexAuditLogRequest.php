<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\Audit\AuditLogViewerScope;
use App\Support\ListPagination;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** D-218: query filter halaman audit log, termasuk jumlah baris per halaman `per_page` (D-286); izin `audit-log.view` (tanpa bypass role) dan salah satu role petugas [D-439, D-581]. */
class IndexAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('audit-log.view')->allowed() && $this->user()?->hasAnyRole(['superadmin', 'admin', 'doctor', 'assistant']) === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'log_name' => ['nullable', Rule::in($this->allowedLogNames())],
            'causer' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
            ...ListPagination::rules(),
            ...$this->listSort()->rules(),
        ];
    }

    /**
     * Urut kolom [D-265]: hanya Waktu dan Pengguna (Aksi, Objek, dan Detail adalah nilai turunan). Urutan bawaan: terbaru dulu, lalu `id`.
     * Pengguna = nama akun pelaku lewat subquery (tamu tanpa pelaku = kosong); lingkup pemirsa diterapkan sebelum `apply()`.
     */
    public function listSort(): ListSort
    {
        return new ListSort(
            columns: [
                'time' => 'created_at',
                'causer' => function (Builder $query, string $direction): void {
                    $query->orderBy(
                        User::query()->select('name')
                            ->whereColumn('users.id', 'activity_log.causer_id')
                            ->where('activity_log.causer_type', (new User)->getMorphClass()),
                        $direction,
                    );
                },
            ],
            defaultOrder: function (Builder $query): void {
                $query->orderByDesc('created_at')->orderByDesc('id');
            },
        );
    }

    /**
     * Hanya jenis log dalam lingkup pemirsa [D-244 P7, D-250]; Superadmin dan pemegang tanpa role semua jenis.
     *
     * @return list<int|string>
     */
    public function allowedLogNames(): array
    {
        $user = $this->user();

        return ($user === null ? null : AuditLogViewerScope::for($user)->allowedLogNames()) ?? array_keys(trans('audit-log.logs'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('audit-log.attributes');
    }
}
