<?php

namespace App\Support;

use App\Enums\BranchOpeningState;
use Carbon\CarbonImmutable;

/** Hasil pembacaan jam buka satu cabang pada satu tanggal lokal; jam lokal `HH:MM` dan rentang UTC hanya terisi saat buka. */
final readonly class BranchOpening
{
    public function __construct(
        public BranchOpeningState $state,
        public ?string $opensAt = null,
        public ?string $closesAt = null,
        public ?CarbonImmutable $startsAtUtc = null,
        public ?CarbonImmutable $endsAtUtc = null,
    ) {}

    public function isOpen(): bool
    {
        return $this->state === BranchOpeningState::Open;
    }

    public function isConfigured(): bool
    {
        return $this->state !== BranchOpeningState::NotConfigured;
    }
}
