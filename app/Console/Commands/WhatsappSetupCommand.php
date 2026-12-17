<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class WhatsappSetupCommand extends Command
{
    use ConfirmableTrait;

    private const string SECRET_PATTERN = '/^[\t ]*WHATSAPP_SERVICE_SECRET[\t ]*=[\t ]*([^\r\n]*)/m';

    private const string PASSWORD_PATTERN = '/^[\t ]*WHATSAPP_DB_PASSWORD[\t ]*=[\t ]*([^\r\n]*)/m';

    /** Variabel layanan yang dilengkapi dari contoh bila belum ada (D-736, D-747). */
    private const array SERVICE_VARIABLES = [
        'WHATSAPP_DB_HOST',
        'WHATSAPP_DB_PORT',
        'WHATSAPP_DB_DATABASE',
        'WHATSAPP_DB_USERNAME',
        'WHATSAPP_DB_PASSWORD',
        'WHATSAPP_CALLBACK_URL',
    ];

    private const string SECRET_FILLED_MESSAGE = 'Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.';

    protected $signature = 'app:whatsapp-setup {--force}';

    protected $description = 'Siapkan kunci bersama dan sandi database untuk aplikasi dan layanan WhatsApp';

    public function handle(): int
    {
        if (! $this->confirmToProceed('Aplikasi sedang berjalan di production.')) {
            return self::FAILURE;
        }

        $rootPath = $this->laravel->environmentFilePath();
        $servicePath = $this->serviceDirectory().'/.env';

        try {
            $contents = $this->readEnvironmentFiles($rootPath, $servicePath);

            if ($contents === null || ! $this->validateSecretLines($contents)) {
                return self::FAILURE;
            }

            $rotateKey = $this->option('force') || ! $this->hasExistingSecret($contents);

            if (! $rotateKey && ! $this->hasSameSecret($contents)) {
                $this->error(self::SECRET_FILLED_MESSAGE);

                return self::FAILURE;
            }

            [$serviceBase, $passwordCreated] = $this->completeServiceVariables($contents);

            if (! $rotateKey && $serviceBase === $contents['whatsapp-service/.env']) {
                $this->error(self::SECRET_FILLED_MESSAGE);

                return self::FAILURE;
            }

            $rootMode = fileperms($rootPath);

            if ($rootMode === false) {
                throw new RuntimeException('Environment permissions unavailable.');
            }

            $secret = bin2hex(random_bytes(32));
            $rootContent = $rotateKey ? $this->replaceSecret($contents['.env'], $secret) : $contents['.env'];
            $serviceContent = $rotateKey ? $this->replaceSecret($serviceBase, $secret) : $serviceBase;

            if ($rotateKey) {
                File::replace($rootPath, $rootContent, $rootMode & 0777);
            }
        } catch (Throwable) {
            $this->reportWriteFailure();

            return self::FAILURE;
        }

        if (! $this->writeServiceEnvironment($servicePath, $serviceContent, $rotateKey ? [$rootPath, $contents['.env'], $rootMode & 0777] : null)) {
            return self::FAILURE;
        }

        $this->reportSuccess($rotateKey, $passwordCreated);

        return self::SUCCESS;
    }

    protected function serviceDirectory(): string
    {
        return base_path('whatsapp-service');
    }

    /** @return array{'.env': string, 'whatsapp-service/.env': string, 'example': string|null}|null */
    private function readEnvironmentFiles(string $rootPath, string $servicePath): ?array
    {
        if (! File::exists($rootPath)) {
            $this->error('File .env tidak ditemukan. Salin .env.example ke .env terlebih dahulu.');

            return null;
        }

        $examplePath = $this->serviceDirectory().'/.env.example';
        $hasService = File::exists($servicePath);
        $hasExample = File::exists($examplePath);

        if (! $hasService && ! $hasExample) {
            $this->error('File whatsapp-service/.env.example tidak ditemukan. Siapkan file contoh layanan WhatsApp terlebih dahulu.');

            return null;
        }

        return [
            '.env' => File::get($rootPath),
            'whatsapp-service/.env' => File::get($hasService ? $servicePath : $examplePath),
            'example' => $hasExample ? File::get($examplePath) : null,
        ];
    }

    /** @param array{'.env': string, 'whatsapp-service/.env': string, 'example': string|null} $contents */
    private function validateSecretLines(array $contents): bool
    {
        foreach (['.env', 'whatsapp-service/.env'] as $label) {
            if (preg_match(self::SECRET_PATTERN, $contents[$label]) !== 1) {
                $this->error("Baris WHATSAPP_SERVICE_SECRET tidak ditemukan di {$label}. Tambahkan baris WHATSAPP_SERVICE_SECRET= lalu coba lagi.");

                return false;
            }
        }

        return true;
    }

    /** @param array{'.env': string, 'whatsapp-service/.env': string, 'example': string|null} $contents */
    private function hasExistingSecret(array $contents): bool
    {
        return $this->secretValues($contents['.env']) !== [] || $this->secretValues($contents['whatsapp-service/.env']) !== [];
    }

    /**
     * Kunci dianggap sama bila kedua file hanya memuat satu nilai terisi yang identik.
     *
     * @param  array{'.env': string, 'whatsapp-service/.env': string, 'example': string|null}  $contents
     */
    private function hasSameSecret(array $contents): bool
    {
        $root = $this->secretValues($contents['.env']);
        $service = $this->secretValues($contents['whatsapp-service/.env']);

        return count($root) === 1 && $root === $service;
    }

    /** @return list<string> Nilai kunci terisi tanpa duplikat, tanpa sepasang kutip pembungkus. */
    private function secretValues(string $content): array
    {
        preg_match_all(self::SECRET_PATTERN, $content, $matches);
        $values = [];

        foreach ($matches[1] as $value) {
            $value = trim($value);

            if ($this->isEmptyValue($value)) {
                continue;
            }

            $values[] = preg_replace('/^(["\'])(.*)\1$/', '$2', $value) ?? $value;
        }

        return array_values(array_unique($values));
    }

    private function isEmptyValue(string $value): bool
    {
        return in_array(trim($value), ['', "''", '""'], true);
    }

    /**
     * Menambah baris WHATSAPP_DB_* dan WHATSAPP_CALLBACK_URL yang ada di contoh tetapi belum ada di file layanan,
     * lalu mengisi sandi bila kosong. Baris yang sudah ada tidak diubah selain sandi kosong.
     *
     * @param  array{'.env': string, 'whatsapp-service/.env': string, 'example': string|null}  $contents
     * @return array{string, bool} Isi file layanan baru dan apakah sandi baru dibuat.
     */
    private function completeServiceVariables(array $contents): array
    {
        $service = $contents['whatsapp-service/.env'];
        $ending = str_contains($service, "\r\n") ? "\r\n" : "\n";

        foreach (self::SERVICE_VARIABLES as $name) {
            if ($contents['example'] === null || $this->variableValue($service, $name) !== null) {
                continue;
            }

            $value = $this->variableValue($contents['example'], $name);

            if ($value === null) {
                continue;
            }

            if ($service !== '' && ! str_ends_with($service, "\n")) {
                $service .= $ending;
            }

            $service .= "{$name}={$value}{$ending}";
        }

        $created = false;
        $password = null;
        $service = preg_replace_callback(
            self::PASSWORD_PATTERN,
            function (array $match) use (&$created, &$password): string {
                if (! $this->isEmptyValue($match[1])) {
                    return $match[0];
                }

                $created = true;
                $password ??= bin2hex(random_bytes(32));

                return 'WHATSAPP_DB_PASSWORD='.$password;
            },
            $service,
        ) ?? throw new RuntimeException('Environment replacement failed.');

        return [$service, $created];
    }

    private function variableValue(string $content, string $name): ?string
    {
        return preg_match('/^[\t ]*'.$name.'[\t ]*=[\t ]*([^\r\n]*)/m', $content, $match) === 1 ? $match[1] : null;
    }

    private function replaceSecret(string $content, string $secret): string
    {
        return preg_replace(self::SECRET_PATTERN, 'WHATSAPP_SERVICE_SECRET='.$secret, $content)
            ?? throw new RuntimeException('Environment replacement failed.');
    }

    /** @param array{string, string, int}|null $rollbackRoot Path, isi lama, dan izin .env akar bila sudah diganti. */
    private function writeServiceEnvironment(string $servicePath, string $content, ?array $rollbackRoot): bool
    {
        try {
            File::replace($servicePath, $content, 0600);

            return true;
        } catch (Throwable) {
            // Jangan sertakan exception: pesan dari filesystem dapat memuat data rahasia.
        }

        if ($rollbackRoot === null) {
            $this->error('Sandi database layanan gagal disimpan. Periksa izin akses whatsapp-service/.env, lalu coba lagi.');

            return false;
        }

        // Rename atomik berlaku per file. Kegagalan file kedua memerlukan pemulihan file pertama.
        try {
            File::replace($rollbackRoot[0], $rollbackRoot[1], $rollbackRoot[2]);
        } catch (Throwable) {
            $this->error('Kunci bersama gagal disimpan dan pemulihan gagal. Periksa kedua file sebelum menyalakan layanan.');

            return false;
        }

        $this->reportWriteFailure();

        return false;
    }

    private function reportSuccess(bool $keyChanged, bool $passwordCreated): void
    {
        if ($keyChanged) {
            $this->info('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.');
        } else {
            $this->info('Kunci bersama tidak diubah. whatsapp-service/.env dilengkapi.');
        }

        if ($passwordCreated) {
            $this->info('Sandi database layanan WhatsApp dibuat. Buat database dan akunnya dengan docker/mysql/whatsapp-database.sh (langkah: project_doc/07-environments-whatsapp.md) sebelum menyalakan layanan.');
        }

        $this->info('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');

        if ($keyChanged && $this->laravel->configurationIsCached()) {
            $this->info('Konfigurasi sedang di-cache. Jalankan php artisan config:clear sebelum menyalakan ulang aplikasi.');
        }
    }

    private function reportWriteFailure(): void
    {
        // Jangan sertakan exception: pesan dari filesystem dapat memuat data rahasia.
        $this->error('Kunci bersama gagal disimpan. Periksa izin akses kedua file, lalu coba lagi.');
    }
}
