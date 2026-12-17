<?php

namespace App\Actions\Admin;

use App\Enums\WhatsappDeliveryState;
use App\Enums\WhatsappMessageKind;
use App\Models\WhatsappDeliveryAttempt;
use App\Support\ListPagination;
use App\Support\ListSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

class ListWhatsappDeliveries
{
    /**
     * Pengiriman OTP (`kind = otp`; catatan pemberitahuan tidak tampil) terbaru dulu, ID sebagai penentu akhir [D-202, D-255]. Kata kunci dicocokkan hanya ke kolom yang tampil dan
     * bukan data pasien: kode galat dan label status (D-20). Nomor tujuan tidak dicari (tampil tersamar, 04-security-privacy.md §Privasi (WhatsApp)). Nomor
     * tujuan dimuat bersama (`otpChallenge`) agar Resource dapat menyamarkan baris lama tanpa query per baris.
     *
     * @return LengthAwarePaginator<int, WhatsappDeliveryAttempt>
     */
    public function handle(?string $keyword, int $perPage = ListPagination::PER_PAGE): LengthAwarePaginator
    {
        return WhatsappDeliveryAttempt::query()
            ->where('kind', WhatsappMessageKind::Otp)
            ->with('otpChallenge:id,phone')
            ->when($keyword !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->where('error_code', 'like', ListSearch::pattern((string) $keyword))
                ->orWhereIn('delivery_state', $this->statesLabelled((string) $keyword))))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($perPage)->withQueryString();
    }

    /** @return array<int, string> Nilai status yang labelnya memuat kata kunci. */
    private function statesLabelled(string $keyword): array
    {
        return collect(WhatsappDeliveryState::cases())
            ->filter(fn (WhatsappDeliveryState $state): bool => mb_stripos($state->label(), $keyword) !== false)
            ->map(fn (WhatsappDeliveryState $state): string => $state->value)
            ->values()->all();
    }
}
