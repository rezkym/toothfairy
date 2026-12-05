<?php

namespace App\Console\Commands;

use App\Concerns\PasswordValidationRules;
use App\Enums\AccountStatus;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreateSuperadminCommand extends Command
{
    use PasswordValidationRules;

    protected $signature = 'app:create-superadmin';

    protected $description = 'Buat akun Superadmin melalui input interaktif';

    public function handle(): int
    {
        $input = [
            'name' => (string) $this->ask('Nama lengkap'),
            'phone' => (string) $this->ask('Nomor HP'),
            'password' => (string) $this->secret('Password'),
            'password_confirmation' => (string) $this->secret('Konfirmasi password'),
        ];

        try {
            $input['phone'] = PhoneNumber::normalize($input['phone']);

            Validator::make($input, [
                'name' => ['required', 'string', 'max:150'],
                'phone' => ['required', 'string', 'unique:users,phone'],
                'password' => $this->passwordRules(),
            ])->validate();
        } catch (ValidationException $exception) {
            $this->error($exception->validator->errors()->first());

            return self::FAILURE;
        }

        DB::transaction(function () use ($input): void {
            $user = User::query()->create([
                'name' => $input['name'],
                'phone' => $input['phone'],
                'password' => $input['password'],
                'must_change_password' => true,
                'account_status' => AccountStatus::Active,
            ]);

            // Superadmin utama = akun pertama bila belum ada akun bertanda; tidak fillable, diisi eksplisit [D-220 (1), D-221 c].
            $user->forceFill([
                'is_primary_superadmin' => ! User::query()->where('is_primary_superadmin', true)->lockForUpdate()->exists(),
            ])->save();
            $user->assignRole('superadmin');
        });

        $this->info('Akun Superadmin berhasil dibuat.');

        return self::SUCCESS;
    }
}
