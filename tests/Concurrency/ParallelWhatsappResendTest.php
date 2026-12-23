<?php

use App\Models\User;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

const WQR_READY_SECONDS = 30;
const WQR_POLL_MICROSECONDS = 50000;

it('D-901: dua permintaan Kirim ulang bersamaan menghasilkan satu job dan satu penolakan superseded', function () {
    $this->travelTo(Carbon::parse('2036-11-10 10:00:00 UTC'));
    expect(app()->environment())->toBe('testing')->and(DB::connection()->getDatabaseName())->toBe('toothfairy_poli_gigi_testing');
    $actor = User::factory()->withCurrentConsent()->create(['name' => 'Andi'])->assignRole('superadmin');
    $scenario = WhatsappScenario::make();
    $scenario->appointment->update(['status' => 'rejected']);
    $link = $scenario->link(['sender' => 'main', 'reason' => 'Dokter berhalangan']);
    WhatsappDeliveryAttempt::factory()->create(['kind' => 'notification', 'otp_challenge_id' => null, 'request_id' => $link->request_id, 'attempt_number' => 3, 'delivery_state' => 'failed']);
    $path = route('admin.whatsapp.queue.resend', $link->request_id, false);
    $start = tempnam(sys_get_temp_dir(), 'wa-resend-');
    unlink($start);
    $child = <<<'CHILD'
require 'vendor/autoload.php';
$app=require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('testing')||config('database.default')!=='mysql'||Illuminate\Support\Facades\DB::selectOne('select database() as db')->db!=='toothfairy_poli_gigi_testing'){
    throw new RuntimeException('Database uji tidak cocok.');
}
Illuminate\Support\Carbon::setTestNow('2036-11-10 10:00:00 UTC');
$actor=App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Auth::guard('web')->setUser($actor);
$request=Illuminate\Http\Request::create($argv[2],'POST');
echo "ready\n";
fflush(STDOUT);
while(!is_file($argv[3])){usleep(1000);}
$response=$app->make(Illuminate\Contracts\Http\Kernel::class)->handle($request);
echo json_encode([$response->getStatusCode(),$request->session()->get(Inertia\Support\SessionKey::FLASH_DATA.'.toast')],JSON_THROW_ON_ERROR);
CHILD;
    $children = [];
    try {
        foreach ([1, 2] as $number) {
            $children[] = Process::path(base_path())->env(['APP_ENV' => 'testing', 'APP_MAINTENANCE_DRIVER' => 'file', 'DB_CONNECTION' => 'mysql', 'DB_DATABASE' => 'toothfairy_poli_gigi_testing', 'DB_URL' => '', 'CACHE_STORE' => 'array', 'QUEUE_CONNECTION' => 'database', 'SESSION_DRIVER' => 'array'])->timeout(120)->start([PHP_BINARY, '-r', $child, (string) $actor->id, $path, $start]);
        }
        $deadline = microtime(true) + WQR_READY_SECONDS;
        foreach ($children as $process) {
            while (! str_contains($process->output(), 'ready')) {
                expect($process->running())->toBeTrue($process->errorOutput());
                expect(microtime(true))->toBeLessThan($deadline);
                usleep(WQR_POLL_MICROSECONDS);
            }
        }
        touch($start);
        $responses = [];
        foreach ($children as $process) {
            $result = $process->wait();
            expect($result->exitCode())->toBe(0, $result->errorOutput());
            $responses[] = json_decode(trim(explode("ready\n", $result->output())[1]), true, flags: JSON_THROW_ON_ERROR);
        }
        expect($responses)->toEqualCanonicalizing([
            [302, ['type' => 'success', 'message' => 'Pesan WhatsApp untuk Budi Santoso disusun ulang dan dimasukkan ke antrean.']],
            [302, ['type' => 'warning', 'message' => 'Pesan WhatsApp untuk Budi Santoso tidak dikirim ulang karena sudah ada pesan yang lebih baru untuk pendaftaran ini.']],
        ]);
        $this->assertDatabaseCount('appointment_whatsapp_messages', 2);
        $this->assertDatabaseCount('jobs', 1);
        expect(DB::table('jobs')->value('payload'))->toContain('SendAppointmentWhatsapp');
        expect(DB::table('activity_log')->where('properties->error_code', 'superseded')->count())->toBe(1);
    } finally {
        foreach ($children as $process) {
            if ($process->running()) {
                $process->stop();
            }
        }
        if (is_file($start)) {
            unlink($start);
        }
    }
});
