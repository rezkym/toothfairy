<?php

namespace App\Concerns;

/** Isian wajib pembuatan kode reset manual untuk semua pelaku (D-24): teks bebas singkat, tanpa daftar pilihan. */
trait ManualResetIssueRules
{
    /** @return array<string, array<int, string>> */
    protected function issueRules(): array
    {
        return [
            'verification_method' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
