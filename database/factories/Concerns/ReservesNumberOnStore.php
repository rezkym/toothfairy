<?php

namespace Database\Factories\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * D-547: nomor factory berasal dari penomoran aplikasi yang sama, dipesan saat baris disimpan (bukan saat make atau raw)
 * dan di transaksi yang sama dengan insert, seperti di aplikasi. Nilai yang diberi test (kolom tidak null) dipakai apa adanya.
 * Transaksi yang sedang berjalan dipakai apa adanya (Feature: transaksi RefreshDatabase); bila belum ada (Concurrency,
 * DatabaseTruncation), factory membuka transaksinya sendiri karena ReserveNextNumber menolak tanpa transaksi (D-55).
 *
 * @template TModel of Model
 */
trait ReservesNumberOnStore
{
    /**
     * Mengisi kolom nomor model yang belum bernomor, di dalam transaksi.
     *
     * @param  TModel  $model
     */
    abstract protected function reserveNumber(Model $model): void;

    /** @param  Collection<int, TModel>  $results */
    protected function store(Collection $results): void
    {
        $results->each(function (Model $model): void {
            $reserveAndStore = function () use ($model): void {
                $this->reserveNumber($model);
                parent::store(new Collection([$model]));
            };

            if (DB::transactionLevel() > 0) {
                $reserveAndStore();
            } else {
                DB::transaction($reserveAndStore);
            }
        });
    }
}
