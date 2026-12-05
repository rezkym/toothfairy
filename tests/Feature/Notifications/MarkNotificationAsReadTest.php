<?php

use App\Actions\Notifications\MarkAllNotificationsAsRead;
use App\Actions\Notifications\MarkNotificationAsRead;
use App\Models\Patient;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function actionNotification(User $user, mixed $readAt = null): DatabaseNotification
{
    return $user->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'test', 'data' => [], 'read_at' => $readAt]);
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2036-11-11 08:00:00', 'UTC'));
    $this->user = User::factory()->create();
});

it('D-159: satu notifikasi milik sendiri dibaca dan klik ulang menjaga timestamp', function () {
    $notification = actionNotification($this->user);
    $action = app(MarkNotificationAsRead::class);
    expect($action->handle($this->user, $notification->id)->id)->toBe($notification->id);
    expect($notification->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z');
    $this->travel(1)->minutes();
    $action->handle($this->user, $notification->id);
    expect($notification->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z');
});

it('D-159: UUID asing hilang atau morph lain tidak ditemukan', function (string $kind) {
    $id = (string) Str::uuid();
    if ($kind === 'foreign') {
        $id = actionNotification(User::factory()->create())->id;
    } elseif ($kind === 'morph') {
        DB::table('notifications')->insert(['id' => $id, 'type' => 'test', 'notifiable_type' => Patient::class, 'notifiable_id' => $this->user->id, 'data' => '{}']);
    }
    $action = app(MarkNotificationAsRead::class);
    expect(fn () => $action->handle($this->user, $id))->toThrow(ModelNotFoundException::class);
    expect(DB::table('notifications')->whereNotNull('read_at')->count())->toBe(0);
})->with(['foreign', 'missing', 'morph']);

it('D-159: semua unread milik sendiri dibaca lewat satu UPDATE tanpa mengubah notifikasi lain', function () {
    $first = actionNotification($this->user);
    $second = actionNotification($this->user);
    $read = actionNotification($this->user, now()->subDay());
    $before = $read->refresh()->getRawOriginal();
    $foreign = actionNotification(User::factory()->create());
    $morphId = (string) Str::uuid();
    DB::table('notifications')->insert(['id' => $morphId, 'type' => 'test', 'notifiable_type' => Patient::class, 'notifiable_id' => $this->user->id, 'data' => '{}']);
    $action = app(MarkAllNotificationsAsRead::class);
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $count = $action->handle($this->user);
        $updates = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $query): bool => str_starts_with($query, 'update `notifications`'));
    } finally {
        DB::disableQueryLog();
    }
    expect($count)->toBe(2)->and($updates)->toHaveCount(1)
        ->and($first->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z')
        ->and($second->refresh()->read_at->toISOString())->toBe('2036-11-11T08:00:00.000000Z')
        ->and($read->refresh()->getRawOriginal())->toBe($before)->and($foreign->refresh()->read_at)->toBeNull();
    $this->assertDatabaseHas('notifications', ['id' => $morphId, 'read_at' => null]);
    expect($action->handle($this->user))->toBe(0);
});
