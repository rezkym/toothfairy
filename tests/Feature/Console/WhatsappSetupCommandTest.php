<?php

use App\Console\Commands\WhatsappSetupCommand;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Laravel\Prompts\Prompt;
use Symfony\Component\Console\Input\InputInterface;

beforeEach(function () {
    $this->originalEnvironmentPath = $this->app->environmentPath();
    $this->setupDirectory = storage_path('framework/testing/whatsapp-setup-'.bin2hex(random_bytes(8)));
    $this->serviceDirectory = $this->setupDirectory.'/whatsapp-service';
    File::makeDirectory($this->serviceDirectory, 0700, true);
    $this->rootEnvironment = $this->setupDirectory.'/.env';
    $this->serviceEnvironment = $this->serviceDirectory.'/.env';
    File::put($this->rootEnvironment, "APP_ENV=local\nWHATSAPP_SERVICE_SECRET=\n");
    File::put($this->serviceEnvironment, "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n");
    File::put($this->serviceDirectory.'/.env.example', "PORT=3001\nWHATSAPP_SERVICE_SECRET=\n");
    $this->app->useEnvironmentPath($this->setupDirectory);

    if (class_exists(WhatsappSetupCommand::class)) {
        $command = new class($this->serviceDirectory) extends WhatsappSetupCommand
        {
            public function __construct(private readonly string $fixtureDirectory)
            {
                parent::__construct();
            }

            protected function serviceDirectory(): string
            {
                return $this->fixtureDirectory;
            }

            protected function configurePrompts(InputInterface $input): void
            {
                parent::configurePrompts($input);

                // APP_ENV=production mematikan runningUnitTests(); pertahankan adapter prompt test.
                Prompt::interactive(true);
                Prompt::fallbackWhen(true);
            }
        };
        $this->app->make(Kernel::class)->registerCommand($command);
    }
});

afterEach(function () {
    $this->app->useEnvironmentPath($this->originalEnvironmentPath);
    (new Filesystem)->deleteDirectory($this->setupDirectory);
});

it('OPS-01, DL-58: menyimpan kunci sama 64 hex tanpa membocorkannya di seluruh output', function () {
    $this->withoutMockingConsoleOutput();

    expect($this->artisan('app:whatsapp-setup'))->toBe(0);
    preg_match('/^WHATSAPP_SERVICE_SECRET=([0-9a-f]{64})$/m', File::get($this->rootEnvironment), $matches);
    expect($matches)->toHaveCount(2);
    $secret = $matches[1];
    $output = Artisan::output();

    expect(File::get($this->serviceEnvironment))->toBe("PORT=3001\nWHATSAPP_SERVICE_SECRET={$secret}\n")
        ->and($output)->not->toContain($secret)
        ->and($output)->toContain('Kunci bersama berhasil disimpan di .env dan whatsapp-service/.env.')
        ->toContain('Nyalakan ulang composer run dev dan layanan WhatsApp (npm --prefix whatsapp-service run start).');
});

it('DL-58: mempertahankan komentar urutan akhir baris dan izin root serta mengamankan file layanan', function (string $ending, string $empty) {
    $root = "# Komentar{$ending}APP_ENV=local{$ending}WHATSAPP_SERVICE_SECRET={$empty}{$ending}OTHER=utuh";
    $service = "# Layanan{$ending}PORT=3001{$ending}WHATSAPP_SERVICE_SECRET={$empty}{$ending}# Akhir{$ending}";
    File::put($this->rootEnvironment, $root);
    File::put($this->serviceEnvironment, $service);
    chmod($this->rootEnvironment, 0640);
    chmod($this->serviceEnvironment, 0644);

    $this->artisan('app:whatsapp-setup')->assertExitCode(0);

    expect(preg_replace('/WHATSAPP_SERVICE_SECRET=[^\r\n]*/', 'WHATSAPP_SERVICE_SECRET=', File::get($this->rootEnvironment)))
        ->toBe(str_replace('WHATSAPP_SERVICE_SECRET='.$empty, 'WHATSAPP_SERVICE_SECRET=', $root))
        ->and(preg_replace('/WHATSAPP_SERVICE_SECRET=[^\r\n]*/', 'WHATSAPP_SERVICE_SECRET=', File::get($this->serviceEnvironment)))
        ->toBe(str_replace('WHATSAPP_SERVICE_SECRET='.$empty, 'WHATSAPP_SERVICE_SECRET=', $service));
    clearstatcache();
    expect(fileperms($this->rootEnvironment) & 0777)->toBe(0640)
        ->and(fileperms($this->serviceEnvironment) & 0777)->toBe(0600);
})->with([["\n", ''], ["\r\n", '""'], ["\n", "''"], ["\n", '   ']]);

it('DL-58: membuat file layanan dari contoh jika belum ada', function () {
    File::delete($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')->assertExitCode(0);

    expect(File::get($this->serviceEnvironment))->toMatch('/^PORT=3001\nWHATSAPP_SERVICE_SECRET=[0-9a-f]{64}\n$/');
    clearstatcache();
    expect(fileperms($this->serviceEnvironment) & 0777)->toBe(0600);
});

it('DL-58: menolak kunci lama di salah satu file tanpa mengubah kedua file', function (string $file, string $value) {
    File::put($this->{$file}, "WHATSAPP_SERVICE_SECRET={$value}\n");
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Kunci WhatsApp sudah terisi. Gunakan --force untuk mengganti kunci di kedua file. Setelah diganti, nyalakan ulang aplikasi dan layanan WhatsApp yang sedang berjalan.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
})->with([['rootEnvironment', 'lama'], ['serviceEnvironment', '"lama dengan spasi"']]);

it('DL-58: force mengganti nilai lama berkutip dan spasi assignment di kedua file', function () {
    File::put($this->rootEnvironment, "# WHATSAPP_SERVICE_SECRET=komentar\n WHATSAPP_SERVICE_SECRET = 'lama-root'\n");
    File::put($this->serviceEnvironment, "PORT=3001\nWHATSAPP_SERVICE_SECRET=\"lama-service\"\n");

    $this->artisan('app:whatsapp-setup', ['--force' => true])->assertExitCode(0);

    preg_match('/^WHATSAPP_SERVICE_SECRET=([0-9a-f]{64})$/m', File::get($this->serviceEnvironment), $matches);
    expect($matches)->toHaveCount(2);
    expect(File::get($this->rootEnvironment))->toBe("# WHATSAPP_SERVICE_SECRET=komentar\nWHATSAPP_SERVICE_SECRET={$matches[1]}\n");
});

it('DL-58: production meminta konfirmasi dan penolakan tidak mengubah file', function (bool $confirmed) {
    $this->app->instance('env', 'production');
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsConfirmation('Are you sure you want to run this command?', $confirmed ? 'yes' : 'no')
        ->assertExitCode($confirmed ? 0 : 1);

    if (! $confirmed) {
        expect(File::get($this->rootEnvironment))->toBe($root)
            ->and(File::get($this->serviceEnvironment))->toBe($service);
    } else {
        expect(File::get($this->rootEnvironment))->not->toBe($root);
    }
})->with([false, true]);

it('DL-58: force melewati konfirmasi production seperti ConfirmableTrait', function () {
    $this->app->instance('env', 'production');

    $this->artisan('app:whatsapp-setup', ['--force' => true])->assertExitCode(0);
});

it('DL-58: baris kunci hilang menghentikan penulisan kedua file', function (string $file) {
    File::put($this->{$file}, "# WHATSAPP_SERVICE_SECRET=\nPORT=3001\n");
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);
    $label = $file === 'rootEnvironment' ? '.env' : 'whatsapp-service/.env';

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput("Baris WHATSAPP_SERVICE_SECRET tidak ditemukan di {$label}. Tambahkan baris WHATSAPP_SERVICE_SECRET= lalu coba lagi.")
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::get($this->serviceEnvironment))->toBe($service);
})->with(['rootEnvironment', 'serviceEnvironment']);

it('DL-58: root tidak ada ditolak tanpa membuatnya atau mengubah layanan', function () {
    File::delete($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('File .env tidak ditemukan. Salin .env.example ke .env terlebih dahulu.')
        ->assertExitCode(1);

    expect(File::exists($this->rootEnvironment))->toBeFalse()
        ->and(File::get($this->serviceEnvironment))->toBe($service);
});

it('DL-58: contoh layanan hilang ditolak sebelum root diubah', function () {
    File::delete([$this->serviceEnvironment, $this->serviceDirectory.'/.env.example']);
    $root = File::get($this->rootEnvironment);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('File whatsapp-service/.env.example tidak ditemukan. Siapkan file contoh layanan WhatsApp terlebih dahulu.')
        ->assertExitCode(1);

    expect(File::get($this->rootEnvironment))->toBe($root)
        ->and(File::exists($this->serviceEnvironment))->toBeFalse();
});

it('DL-58: konfigurasi cache hanya diberi petunjuk tanpa menghapus cache', function () {
    $this->app->instance('config_loaded_from_cache', true);

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput('Konfigurasi sedang di-cache. Jalankan php artisan config:clear sebelum menyalakan ulang aplikasi.')
        ->assertExitCode(0);

    expect($this->app->configurationIsCached())->toBeTrue();
});

it('DL-58: gagal menulis layanan memulihkan root tanpa membocorkan secret', function (bool $rollbackFails) {
    $root = File::get($this->rootEnvironment);
    $service = File::get($this->serviceEnvironment);
    $filesystem = new Filesystem;
    File::shouldReceive('get')->andReturnUsing(fn (string $path) => $filesystem->get($path));
    File::shouldReceive('exists')->andReturnUsing(fn (string $path) => $filesystem->exists($path));
    File::shouldReceive('replace')->once()->with($this->rootEnvironment, Mockery::type('string'), Mockery::type('int'))
        ->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
    File::shouldReceive('replace')->once()->with($this->serviceEnvironment, Mockery::type('string'), 0600)
        ->andThrow(new RuntimeException('secret-sensitive-exception'));
    $rollback = File::shouldReceive('replace')->once()->with($this->rootEnvironment, $root, Mockery::type('int'));
    if ($rollbackFails) {
        $rollback->andThrow(new RuntimeException('secret-sensitive-rollback'));
    } else {
        $rollback->andReturnUsing(fn (string $path, string $content, int $mode) => $filesystem->replace($path, $content, $mode));
    }

    $this->artisan('app:whatsapp-setup')
        ->expectsOutput($rollbackFails
            ? 'Kunci bersama gagal disimpan dan pemulihan gagal. Periksa kedua file sebelum menyalakan layanan.'
            : 'Kunci bersama gagal disimpan. Periksa izin akses kedua file, lalu coba lagi.')
        ->doesntExpectOutputToContain('secret-sensitive')
        ->assertExitCode(1);

    if (! $rollbackFails) {
        expect($filesystem->get($this->rootEnvironment))->toBe($root);
    }
    expect($filesystem->get($this->serviceEnvironment))->toBe($service);
    File::swap($filesystem);
})->with([false, true]);
