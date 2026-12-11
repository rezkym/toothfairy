<?php

use App\Actions\Queue\ReorderQueue;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentEvent;
use App\Models\AppointmentSession;
use App\Models\Branch;
use App\Models\Consent;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;

/** QUEUE-02, TC-21 bagian Feature, D-153: urutan lengkap sesi, posisi status lain tetap, event per perubahan. */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-10 01:30:00', 'UTC'));
    $this->staff = User::factory()->doctor()->withCurrentConsent()->create();
    $this->doctor = $this->staff->doctor()->sole();
    $this->branch = Branch::factory()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id]);
    $this->session = AppointmentSession::factory()->create([
        'doctor_id' => $this->doctor->id, 'branch_id' => $this->branch->id, 'queue_version' => 4,
        'starts_at' => '2036-11-10 01:00:00', 'ends_at' => '2036-11-10 02:00:00',
    ]);
    $this->makeRow = fn (AppointmentStatus $status, int $number, ?int $sortOrder = null): Appointment => Appointment::factory()->registered()->create([
        'appointment_session_id' => $this->session->id, 'status' => $status,
        'queue_number' => $number, 'sort_order' => $sortOrder ?? $number,
    ]);
    $this->rowsBefore = fn (): array => Appointment::query()->orderBy('id')->get()->map->getRawOriginal()->all();
    $this->reason = 'Pasien memerlukan penanganan lebih dahulu.';
});

it('QUEUE-02, TC-21, D-153: reorder registered waiting late sekaligus, nomor tetap, hanya baris berubah mendapat event', function () {
    $serving = ($this->makeRow)(AppointmentStatus::InService, 1, 1);
    $first = ($this->makeRow)(AppointmentStatus::Registered, 2, 2);
    $unchanged = ($this->makeRow)(AppointmentStatus::Waiting, 3, 3);
    $last = ($this->makeRow)(AppointmentStatus::Late, 5, 5);
    $fixed = [$serving];
    foreach ([4 => AppointmentStatus::Completed, 6 => AppointmentStatus::NoShow, 7 => AppointmentStatus::Cancelled, 8 => AppointmentStatus::Rejected] as $number => $status) {
        $fixed[] = ($this->makeRow)($status, $number);
    }
    $fixed[] = Appointment::factory()->create(['appointment_session_id' => $this->session->id]);
    $fixed[] = Appointment::factory()->registered()->create();
    $fixedBefore = array_map(fn (Appointment $row): array => $row->refresh()->getRawOriginal(), $fixed);
    $this->session->update(['current_appointment_id' => $serving->id]);
    $capacityBefore = $this->session->appointments()->consumingCapacity()->count();

    $result = app(ReorderQueue::class)->handle($this->session, [$last->id, $unchanged->id, $first->id], $this->staff, $this->reason);

    expect($result->id)->toBe($this->session->id)->and($result->queue_version)->toBe(5)
        ->and($this->session->refresh()->queue_version)->toBe(5)
        ->and($this->session->current_appointment_id)->toBe($serving->id)
        ->and($this->session->appointments()->consumingCapacity()->count())->toBe($capacityBefore)
        ->and(array_map(fn (Appointment $row): array => $row->refresh()->getRawOriginal(), $fixed))->toBe($fixedBefore);
    foreach ([[$last, 5, 2], [$first, 2, 5]] as [$row, $from, $to]) {
        expect($row->refresh()->sort_order)->toBe($to)->and($row->queue_number)->toBe($from);
        $event = $row->events()->sole();
        expect($event->event_type->value)->toBe('reordered')
            ->and($event->from_sort_order)->toBe($from)->and($event->to_sort_order)->toBe($to)
            ->and($event->from_status)->toBeNull()->and($event->to_status)->toBeNull()
            ->and($event->actor_user_id)->toBe($this->staff->id)->and($event->reason)->toBe($this->reason)
            ->and($event->occurred_at->toISOString())->toBe('2036-11-10T01:30:00.000000Z');
    }
    expect($first->status)->toBe(AppointmentStatus::Registered)->and($last->status)->toBe(AppointmentStatus::Late)
        ->and($unchanged->refresh()->sort_order)->toBe(3)->and($unchanged->status)->toBe(AppointmentStatus::Waiting);
    $this->assertDatabaseCount('appointment_events', 2);
    $this->assertDatabaseCount('visits', 0);
    $this->assertDatabaseCount('activity_log', 0);
    $this->assertDatabaseCount('notifications', 0);
});

it('D-153: posisi baru memakai integer positif terkecil tanpa bentrok dengan status lain meskipun urutan lama sama atau berlubang', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1, 12);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2, 12);
    $third = ($this->makeRow)(AppointmentStatus::Late, 3, 30);
    foreach ([1 => AppointmentStatus::InService, 3 => AppointmentStatus::Completed, 5 => AppointmentStatus::NoShow, 7 => AppointmentStatus::Cancelled, 9 => AppointmentStatus::Rejected, 11 => AppointmentStatus::PendingApproval] as $sortOrder => $status) {
        ($this->makeRow)($status, $sortOrder + 10, $sortOrder);
    }

    app(ReorderQueue::class)->handle($this->session, [$third->id, $first->id, $second->id], $this->staff, $this->reason);

    expect([$third->refresh()->sort_order, $first->refresh()->sort_order, $second->refresh()->sort_order])->toBe([2, 4, 6]);
    expect($this->session->appointments()->orderBy('sort_order')->pluck('sort_order')->all())->toBe([1, 2, 3, 4, 5, 6, 7, 9, 11]);
    expect($third->events()->sole()->from_sort_order)->toBe(30)
        ->and($first->events()->sole()->from_sort_order)->toBe(12)->and($second->events()->sole()->from_sort_order)->toBe(12);
    $this->assertDatabaseCount('appointment_events', 3);
});

it('D-153: urutan sama tetap sukses dan versi naik sekali tanpa event jika angka tidak berubah', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $before = ($this->rowsBefore)();

    app(ReorderQueue::class)->handle($this->session, [$first->id, $second->id], $this->staff, $this->reason);

    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('D-153: route bernama, body tervalidasi, redirect kembali dan toast sesuai kontrak', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Late, 2);
    expect(route('staff.queue.reorder', $this->session, false))->toBe('/staff/queue/'.$this->session->id.'/reorder');
    $reason = str_repeat('a', 255);
    $this->actingAs($this->staff)->from('/staff/queue?session_id='.$this->session->id)
        ->post(route('staff.queue.reorder', $this->session), [
            'ordered_appointment_ids' => [(string) $second->id, (string) $first->id], 'reason' => $reason,
            'queue_number' => 99, 'status' => 'completed', 'sort_order' => 99,
        ])->assertRedirect('/staff/queue?session_id='.$this->session->id)->assertSessionHasNoErrors();

    expect($first->refresh()->sort_order)->toBe(2)->and($second->refresh()->sort_order)->toBe(1)
        ->and($first->queue_number)->toBe(1)->and($second->queue_number)->toBe(2)
        ->and($first->status)->toBe(AppointmentStatus::Registered)->and($second->status)->toBe(AppointmentStatus::Late)
        ->and($first->events()->sole()->reason)->toBe($reason);
    $this->get('/staff/queue')->assertInertia(fn (Assert $page) => $page
        ->hasFlash('toast', ['type' => 'success', 'message' => 'Urutan antrean diperbarui.']));
});

it('QUEUE-02, D-113/153: alasan wajib berupa teks maksimal 255 karakter dengan pesan standar', function (mixed $reason, string $message) {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $before = ($this->rowsBefore)();
    $this->actingAs($this->staff)->postJson('/staff/queue/'.$this->session->id.'/reorder', [
        'ordered_appointment_ids' => [$second->id, $first->id], 'reason' => $reason,
    ])->assertUnprocessable()->assertJsonValidationErrors(['reason' => $message]);
    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    'null' => [null, 'Alasan wajib diisi.'],
    'kosong' => ['', 'Alasan wajib diisi.'],
    'spasi' => ['   ', 'Alasan wajib diisi.'],
    'terlalu panjang' => [str_repeat('a', 256), 'Alasan tidak boleh lebih dari 255 karakter.'],
    'bukan teks' => [123, 'Alasan harus berupa teks.'],
]);

it('D-153: bentuk daftar harus list minimal dua ID integer unik tanpa perubahan pada penolakan', function (string $case, string $errorKey) {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $ids = match ($case) {
        'hilang' => null, 'kosong' => [], 'satu' => [$first->id], 'teks' => 'abc',
        'bukan list' => ['first' => $first->id, 'second' => $second->id],
        'pecahan' => [$first->id, 1.5], 'bersarang' => [$first->id, [$second->id]],
        'ganda' => [$first->id, (string) $first->id],
    };
    $before = ($this->rowsBefore)();
    $this->actingAs($this->staff)->postJson('/staff/queue/'.$this->session->id.'/reorder', [
        'ordered_appointment_ids' => $ids, 'reason' => $this->reason,
    ])->assertUnprocessable()->assertJsonValidationErrors($errorKey);
    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with([
    ['hilang', 'ordered_appointment_ids'], ['kosong', 'ordered_appointment_ids'],
    ['satu', 'ordered_appointment_ids'], ['teks', 'ordered_appointment_ids'], ['bukan list', 'ordered_appointment_ids'],
    ['pecahan', 'ordered_appointment_ids.1'], ['bersarang', 'ordered_appointment_ids.1'], ['ganda', 'ordered_appointment_ids.0'],
]);

it('QUEUE-02, D-153: daftar asing sesi lain tidak lengkap atau memuat status tetap ditolak atomik setelah kunci', function (string $case) {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $third = ($this->makeRow)(AppointmentStatus::Late, 3);
    $extraId = match ($case) {
        'ID hilang' => $third->id + 1000,
        'sesi lain' => Appointment::factory()->registered()->create()->id,
        'tidak lengkap', 'ganda' => $first->id,
        default => ($this->makeRow)(AppointmentStatus::from($case), 4)->id,
    };
    $ids = $case === 'tidak lengkap' ? [$second->id, $first->id] : [$second->id, $first->id, $extraId];
    $before = ($this->rowsBefore)();
    try {
        app(ReorderQueue::class)->handle($this->session, $ids, $this->staff, $this->reason);
        $this->fail('Daftar tidak valid harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->status)->toBe(422)->and($exception->errors())->toBe([
            'ordered_appointment_ids' => ['Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.'],
        ]);
    }
    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['ID hilang', 'sesi lain', 'tidak lengkap', 'ganda', 'pending_approval', 'rejected', 'in_service', 'completed', 'no_show', 'cancelled']);

it('D-153: HTTP daftar lengkap yang sudah basi memberi galat key daftar tanpa perubahan reorder', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $ids = [$second->id, $first->id];
    // Meniru aksi lain yang selesai sebelum reorder memperoleh kunci; daftar UI tidak lagi lengkap/sah.
    $second->update(['status' => AppointmentStatus::NoShow]);
    $before = ($this->rowsBefore)();
    $this->actingAs($this->staff)->postJson('/staff/queue/'.$this->session->id.'/reorder', [
        'ordered_appointment_ids' => $ids, 'reason' => $this->reason,
    ])->assertUnprocessable()->assertJsonValidationErrors([
        'ordered_appointment_ids' => 'Urutan antrean tidak valid atau sudah berubah. Muat ulang antrean lalu coba lagi.',
    ]);
    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('D-153: batas posisi 65535 sah dan kekurangan slot ditolak atomik tanpa overflow', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1, 65534);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2, 65535);
    // Seluruh slot sebelum batas ditempati status tetap; insert batch menghindari ribuan factory/test tambahan (D-111).
    $base = $first->getRawOriginal();
    unset($base['id']);
    $base = [...$base, 'status' => AppointmentStatus::Cancelled->value, 'queue_number' => null];
    foreach (array_chunk(range(1, 65533), 1000) as $positions) {
        DB::table('appointments')->insert(array_map(fn (int $position): array => [
            ...$base, 'reference_number' => 'BK-LIMIT-'.$position, 'sort_order' => $position,
        ], $positions));
    }
    app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, $this->reason);
    expect($first->refresh()->sort_order)->toBe(65535)->and($second->refresh()->sort_order)->toBe(65534);
    DB::table('appointments')->insert([...$base, 'reference_number' => 'BK-LIMIT-65534', 'sort_order' => 65534]);

    try {
        app(ReorderQueue::class)->handle($this->session, [$first->id, $second->id], $this->staff, $this->reason);
        $this->fail('Slot habis harus ditolak.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'ordered_appointment_ids' => ['Urutan antrean tidak dapat disimpan. Silakan hubungi petugas klinik.'],
        ]);
    }
    expect($first->refresh()->sort_order)->toBe(65535)->and($second->refresh()->sort_order)->toBe(65534)
        ->and($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 2);
});

it('domains/05-queue/data.md §3, D-153: SELECT pertama Action mengunci sesi dan Gate diperiksa setelah kunci', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $queries = [];
    DB::listen(function (QueryExecuted $query) use (&$queries): void {
        if (str_starts_with(strtolower($query->sql), 'select')) {
            $queries[] = strtolower($query->sql);
        }
    });
    $authorizedAfterLock = false;
    Gate::after(function (User $user, string $ability) use (&$queries, &$authorizedAfterLock): void {
        if ($ability === 'reorder') {
            $authorizedAfterLock = str_contains($queries[0] ?? '', 'appointment_sessions') && str_contains($queries[0] ?? '', 'for update');
        }
    });
    app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, $this->reason);
    expect($queries[0])->toContain('`appointment_sessions`')->toContain('for update');
    expect($authorizedAfterLock)->toBeTrue();
});

it('QUEUE-02, D-153: event kedua gagal membatalkan seluruh baris event terdahulu dan queue_version', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $before = ($this->rowsBefore)();
    $sessionBefore = $this->session->refresh()->getRawOriginal();
    $eventCount = 0;
    Event::listen('eloquent.creating: '.AppointmentEvent::class, function () use (&$eventCount): void {
        if (++$eventCount === 2) {
            throw new RuntimeException('Event kedua gagal');
        }
    });
    expect(fn () => app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, $this->reason))
        ->toThrow(RuntimeException::class, 'Event kedua gagal');
    expect($eventCount)->toBe(2)->and(($this->rowsBefore)())->toBe($before)
        ->and($this->session->refresh()->getRawOriginal())->toBe($sessionBefore);
    $this->assertDatabaseCount('appointment_events', 0);
});

it('domains/02-access-organization/spec.md §6.3, D-147/153: queue.manage wajib termasuk Superadmin, appointments.manage tidak menggantikannya', function (string $role) {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    Role::findByName($role)->revokePermissionTo('queue.manage');
    $actor = $role === 'doctor' ? $this->staff : User::factory()->withCurrentConsent()->create()->assignRole($role);
    $before = ($this->rowsBefore)();
    $this->actingAs($actor)->postJson('/staff/queue/'.$this->session->id.'/reorder', [
        'ordered_appointment_ids' => [$second->id, $first->id], 'reason' => $this->reason,
    ])->assertForbidden();
    expect(fn () => app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $actor, $this->reason))
        ->toThrow(AuthorizationException::class);
    expect(($this->rowsBefore)())->toBe($before)->and($this->session->refresh()->queue_version)->toBe(4);
    $this->assertDatabaseCount('appointment_events', 0);
})->with(['doctor', 'superadmin']);

it('D-147/153: asisten pasangan aktif boleh tanpa appointments.manage dan langsung ditolak setelah assignment dicabut', function () {
    $assistant = User::factory()->assistantOf($this->doctor, $this->branch)->create();
    Role::findByName('assistant')->revokePermissionTo('appointments.manage');
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $assistant, $this->reason);
    expect($first->refresh()->sort_order)->toBe(2)->and($second->events()->sole()->actor_user_id)->toBe($assistant->id);
    expect(Gate::forUser($assistant)->allows('reorder', $this->session))->toBeTrue();
    DoctorAssistantAssignment::query()->where('assistant_user_id', $assistant->id)->update(['status' => 'revoked']);
    try {
        app(ReorderQueue::class)->handle($this->session, [$first->id, $second->id], $assistant, $this->reason);
        $this->fail('Scope dicabut harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    expect($first->refresh()->sort_order)->toBe(2)->and($this->session->refresh()->queue_version)->toBe(5);
    $this->assertDatabaseCount('appointment_events', 2);
});

it('D-90/153: dokter nonaktif ditolak setelah relasi sesi dimuat sebelumnya, Superadmin berizin boleh', function () {
    $first = ($this->makeRow)(AppointmentStatus::Registered, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $this->session->load(['doctor', 'branch']);
    expect(Gate::forUser($this->staff)->allows('reorder', $this->session))->toBeTrue();
    $this->doctor->update(['is_active' => false]);
    try {
        app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, $this->reason);
        $this->fail('Dokter nonaktif harus ditolak.');
    } catch (AuthorizationException $exception) {
        expect($exception->status())->toBe(404);
    }
    $admin = User::factory()->withCurrentConsent()->create()->assignRole('superadmin');
    app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $admin, $this->reason);
    expect($first->refresh()->sort_order)->toBe(2)->and($this->session->refresh()->queue_version)->toBe(5);
});

it('D-62/64/153: login password dan consent tetap menjadi gerbang route reorder', function () {
    $url = '/staff/queue/'.$this->session->id.'/reorder';
    $this->post($url)->assertRedirect(route('login'));
    $this->staff->update(['must_change_password' => true]);
    $this->actingAs($this->staff)->post($url)->assertRedirect(route('temporary-password.edit'));
    $this->staff->update(['must_change_password' => false]);
    Consent::query()->where('user_id', $this->staff->id)->delete();
    $this->post($url)->assertRedirect(route('consent.edit'));
    expect($this->session->refresh()->queue_version)->toBe(4);
});

it('D-148/153: Panggil berikutnya memilih waiting terbaru bila reorder terjadi sebelum kunci sesi diperoleh', function () {
    $first = ($this->makeRow)(AppointmentStatus::Waiting, 1);
    $second = ($this->makeRow)(AppointmentStatus::Waiting, 2);
    $reordered = false;
    // Interleaving deterministik pada batas kunci; tanpa proses paralel/DB commit sungguhan di suite Feature (06-testing.md §Concurrency).
    DB::connection()->beforeExecuting(function (string $query) use (&$reordered, $first, $second): void {
        if (! $reordered && str_contains($query, 'appointment_sessions') && str_contains($query, 'for update')) {
            $reordered = true;
            app(ReorderQueue::class)->handle($this->session, [$second->id, $first->id], $this->staff, $this->reason);
        }
    });
    $this->actingAs($this->staff)->post(route('staff.queue.call-next', $this->session))->assertRedirect()->assertSessionHasNoErrors();
    expect($reordered)->toBeTrue()->and($second->refresh()->status)->toBe(AppointmentStatus::InService)
        ->and($first->refresh()->status)->toBe(AppointmentStatus::Waiting)
        ->and($this->session->refresh()->current_appointment_id)->toBe($second->id)->and($this->session->queue_version)->toBe(6);
    $this->assertDatabaseCount('visits', 1);
    $this->assertDatabaseCount('appointment_events', 3);
});
