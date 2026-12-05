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

    protected $signature = 'app:whatsapp-setup {--force}';

    protected $description = 'Siapkan kunci bersama untuk aplikasi dan layanan WhatsApp';

    public function handle(): int
    {
        if (! $this->confirmToProceed('Aplikasi sedang berjalan di production.')) {
            return self::FAILURE;
        }

        $rootPath = $this->laravel->environmentFilePath();
        $servicePath = $this->serviceDirectory().'/.env';

        try {
            $contents = $this->readEnvironmentFiles($rootPath, $servicePath);

            if ($contents === null || ! $this->validateSecrets($contents)) {
                return self::FAILURE;
            }

            $rootMode = fileperms($rootPath);

            if ($rootMode === false) {
                throw new RuntimeException('Environment permissions unavailable.');
            }

            $secret = bin2hex(random_bytes(32));
            $rootContent = $this->replaceSecret($contents['.env'], $secret);
            $serviceContent = $this->replaceSecret($contents['whatsapp-service/.env'], $secret);
            File::replace($rootPath, $rootContent, $rootMode & 0777);
        } catch (Throwable) {
            $this->reportWriteFailure();

            return self::FAILURE;
        }

        try {
            File::replace($servicePath, $serviceContent, 0600);
        } catch (Throwable) {
            // Rename atomik berlaku per file. Kegagalan file kedua memerlukan pemulihan file pertama.
            try {
                File::replace($rootPath, $contents['.env'], $rootMode & 0777);
            } catch (Throwable) {
                $this->error('Kunci bersama gagal disimpan dan pemulihan gagal. Periksa kedua file sebelum menyalakan layanan.');

                return self::FAILURE;
            }

            $this->reportWriteFailure();

            return self::FAILURE;
        }

        $this->info('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.');
        $this->info('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');

        if ($this->laravel->configurationIsCached()) {
            $this->info('Konfigurasi sedang di-cache. Jalankan php artisan config:clear sebelum menyalakan ulang aplikasi.');
        }

        return self::SUCCESS;
    }

    protected function serviceDirectory(): string
    {
        return base_path('whatsapp-service');
    }

    /** @return array{'.env': string, 'whatsapp-service/.env': string}|null */
    private function readEnvironmentFiles(string $rootPath, string $servicePath): ?array
    {
        if (! File::exists($rootPath)) {
            $this->error('File .env tidak ditemukan. Salin .env.example ke .env terlebih dahulu.');

            return null;
        }

        $sourcePath = File::exists($servicePath) ? $servicePath : $this->serviceDirectory().'/.env.example';

        if (! File::exists($sourcePath)) {
            $this->error('File whatsapp-service/.env.example tidak ditemukan. Siapkan file contoh layanan WhatsApp terlebih dahulu.');

            return null;
        }

        return ['.env' => File::get($rootPath), 'whatsapp-service/.env' => File::get($sourcePath)];
    }

    /** @param array{'.env': string, 'whatsapp-service/.env': string} $contents */
    private function validateSecrets(array $contents): bool
    {
        $hasExistingSecret = false;

        foreach ($contents as $label => $content) {
            if (preg_match_all(self::SECRET_PATTERN, $content, $matches) === 0) {
                $this->error("Baris WHATSAPP_SERVICE_SECRET tidak ditemukan di {$label}. Tambahkan baris WHATSAPP_SERVICE_SECRET= lalu coba lagi.");

                return false;
            }

            foreach ($matches[1] as $value) {
                if (! in_array(trim($value), ['', "''", '""'], true)) {
                    $hasExistingSecret = true;
                }
            }
        }

        if ($hasExistingSecret && ! $this->option('force')) {
            $this->error('Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.');

            return false;
        }

        return true;
    }

    private function replaceSecret(string $content, string $secret): string
    {
        return preg_replace(self::SECRET_PATTERN, 'WHATSAPP_SERVICE_SECRET='.$secret, $content)
            ?? throw new RuntimeException('Environment replacement failed.');
    }

    private function reportWriteFailure(): void
    {
        // Jangan sertakan exception: pesan dari filesystem dapat memuat data rahasia.
        $this->error('Kunci bersama gagal disimpan. Periksa izin akses kedua file, lalu coba lagi.');
    }
}
