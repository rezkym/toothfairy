<?php

namespace App\Support;

use App\Actions\Whatsapp\QueueAppointmentWhatsapp;
use App\Enums\AppointmentWhatsappType;
use App\Enums\WhatsappRecipientChoice;
use App\Models\Appointment;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Pilihan petugas di pop-up "Kirim WhatsApp" untuk satu pendaftaran (domains/09-notifications/spec.md §4.4, D-846): Kirim atau Jangan kirim,
 * pilihan penerima untuk anggota keluarga ber-HP, dan alasan (ubah jam dan batalkan sesi, D-854, D-857). Tanpa nilai bawaan diam-diam: pemanggil menyebut
 * `send` secara eksplisit; pemanggil sistem yang tidak boleh mengirim memakai `new WhatsappSendChoice(false, null)`.
 */
readonly class WhatsappSendChoice
{
    public function __construct(
        public bool $send,
        public ?WhatsappRecipientChoice $recipient,
        public ?string $reason = null,
    ) {}

    /** Aksi satu pendaftaran: field `whatsapp_send` dan `whatsapp_recipient` (aturan: `singleRules`). */
    public static function fromRequest(FormRequest $request): self
    {
        return new self($request->boolean('whatsapp_send'), $request->enum('whatsapp_recipient', WhatsappRecipientChoice::class));
    }

    /** Aksi banyak pasien: id dalam `whatsapp_excluded_ids` tidak dikirimi; pilihan penerima diambil per id dari `whatsapp_recipients`. */
    public static function forSelected(FormRequest $request, int $appointmentId): self
    {
        return new self(
            $request->boolean('whatsapp_send') && ! self::isExcluded($request, $appointmentId),
            self::recipientFor($request, $appointmentId),
        );
    }

    /** Ubah jam sesi dan batal sesi (D-850, D-857): sama dengan `forSelected` ditambah `whatsapp_reason`; id yang bukan pendaftaran terdampak tidak berpengaruh. */
    public static function forSession(FormRequest $request, int $appointmentId): self
    {
        return new self(
            $request->boolean('whatsapp_send') && ! self::isExcluded($request, $appointmentId),
            self::recipientFor($request, $appointmentId),
            $request->input('whatsapp_reason'),
        );
    }

    /** @return array<string, list<mixed>> */
    public static function singleRules(): array
    {
        return [
            'whatsapp_send' => ['required', 'boolean'],
            'whatsapp_recipient' => ['nullable', Rule::enum(WhatsappRecipientChoice::class)],
        ];
    }

    /**
     * Aturan banyak pasien. `$ids` membatasi `whatsapp_excluded_ids` pada id aksi (aksi massal); null = tanpa batas id (ubah jam sesi).
     * `$sendRule` = 'required' untuk aksi massal, 'sometimes' untuk ubah jam sesi (D-856).
     *
     * @param  list<int>|null  $ids
     * @return array<string, list<mixed>>
     */
    public static function bulkRules(string $sendRule, ?array $ids): array
    {
        return [
            'whatsapp_send' => [$sendRule, 'boolean'],
            'whatsapp_excluded_ids' => ['array', 'max:'.ListPagination::MAX_PER_PAGE],
            'whatsapp_excluded_ids.*' => ['integer', 'distinct', ...($ids === null ? [] : [Rule::in($ids)])],
            'whatsapp_recipients' => ['array'],
            'whatsapp_recipients.*' => [Rule::enum(WhatsappRecipientChoice::class)],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'whatsapp_send.required' => trans('appointments.whatsapp_send_required'),
            'whatsapp_send.boolean' => trans('appointments.whatsapp_send_required'),
        ];
    }

    /**
     * Membuat pesan untuk `$appointment` bila petugas memilih Kirim; dipanggil di dalam transaksi aksi, sesudah perubahan status (D-842).
     *
     * @throws ValidationException anggota keluarga ber-HP tanpa pilihan penerima (D-855): transaksi aksi batal
     */
    public function queueFor(
        QueueAppointmentWhatsapp $queue,
        AppointmentWhatsappMessage $composer,
        Appointment $appointment,
        AppointmentWhatsappType $type,
        User $actor,
        ?string $reason = null,
    ): void {
        if (! $this->send) {
            return;
        }

        $this->ensureRecipientChosen($appointment->patient);
        $queue->handle($appointment, $type, $composer->compose($type, $appointment, $reason), $actor, $this->recipient, $reason);
    }

    /** D-667, D-855: hanya anggota keluarga ber-HP yang wajib memilih penerima; pilihan untuk pasien lain diabaikan. */
    private function ensureRecipientChosen(Patient $patient): void
    {
        if ($this->recipient !== null || ! $patient->isFamilyMember() || PhoneNumber::normalizeOptional($patient->phone) === null) {
            return;
        }

        throw ValidationException::withMessages([
            'whatsapp_recipient' => trans('appointments.whatsapp_recipient_required', ['name' => $patient->name]),
        ]);
    }

    private static function isExcluded(FormRequest $request, int $appointmentId): bool
    {
        return in_array($appointmentId, array_map(intval(...), Arr::wrap($request->input('whatsapp_excluded_ids', []))), true);
    }

    private static function recipientFor(FormRequest $request, int $appointmentId): ?WhatsappRecipientChoice
    {
        return $request->enum("whatsapp_recipients.$appointmentId", WhatsappRecipientChoice::class);
    }
}
