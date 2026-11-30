<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\Branch;
use App\Models\User;
use App\Support\ListPagination;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;

/**
 * Query halaman `staff/assistants`: satu kata cari `q` untuk dua daftar, dan urut kolom tiap daftar dengan kunci sendiri
 * (`assistants_sort`/`assistants_direction`, `invites_sort`/`invites_direction`) [D-265] dan jumlah baris per halaman sendiri
 * (`assistants_per_page`, `invites_per_page`, D-286). Izin tetap diperiksa controller.
 */
class AssistantInviteIndexRequest extends SearchListRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            ...ListPagination::rules('assistants_per_page'), ...ListPagination::rules('invites_per_page'),
            ...$this->assistantListSort()->rules(), ...$this->inviteListSort()->rules(),
        ];
    }

    /** Kolom daftar asisten (id kolom di `assistant-columns.tsx`); bawaan: nama asisten A–Z lalu `id`. */
    public function assistantListSort(): ListSort
    {
        return new ListSort(
            columns: [
                'name' => $this->orderByAssistantName(...),
                'branch' => fn (Builder $query, string $direction) => $this->orderByBranchName($query, $direction, 'doctor_assistant_assignments'),
                'since' => 'created_at',
            ],
            defaultOrder: function (Builder $query): void {
                $this->orderByAssistantName($query, 'asc');
                $query->orderBy('id');
            },
            sortKey: 'assistants_sort',
            directionKey: 'assistants_direction',
        );
    }

    /** Kolom daftar undangan (id kolom di `invite-columns.tsx`); bawaan: terbaru dulu. */
    public function inviteListSort(): ListSort
    {
        return new ListSort(
            columns: [
                'branch' => fn (Builder $query, string $direction) => $this->orderByBranchName($query, $direction, 'doctor_assistant_invites'),
                'expires' => 'expires_at',
            ],
            defaultOrder: function (Builder $query): void {
                $query->orderByDesc('id');
            },
            sortKey: 'invites_sort',
            directionKey: 'invites_direction',
        );
    }

    /**
     * @param  Builder<*>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function orderByAssistantName(Builder $query, string $direction): void
    {
        $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'doctor_assistant_assignments.assistant_user_id'), $direction);
    }

    /**
     * @param  Builder<*>  $query
     * @param  'asc'|'desc'  $direction
     */
    private function orderByBranchName(Builder $query, string $direction, string $table): void
    {
        $query->orderBy(Branch::query()->select('name')->whereColumn('branches.id', "{$table}.branch_id"), $direction);
    }
}
