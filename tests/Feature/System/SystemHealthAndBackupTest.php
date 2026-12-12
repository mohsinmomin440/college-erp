<?php

declare(strict_types=1);

use App\Enums\RoleName;
use App\Livewire\System\HealthPage;
use App\Services\System\SystemHealthService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(fn () => seedRoles());

it('restricts system health page to Super Admin and renders stale scheduler state', function (): void {
    Cache::forget(SystemHealthService::HEARTBEAT_CACHE_KEY);

    $admin = userWithRole(RoleName::Admin);
    $superAdmin = userWithRole(RoleName::SuperAdmin);

    $this->actingAs($admin)->get(route('system.health'))->assertForbidden();

    $this->actingAs($superAdmin)
        ->get(route('system.health'))
        ->assertOk()
        ->assertSee('System Health')
        ->assertSee('Stale');

    app(SystemHealthService::class)->recordHeartbeat();

    $this->actingAs($superAdmin)
        ->get(route('system.health'))
        ->assertOk()
        ->assertSee('Healthy');
});

it('allows Super Admin to retry and forget failed jobs with audit trail', function (): void {
    $superAdmin = userWithRole(RoleName::SuperAdmin);

    $uuid1 = (string) Str::uuid();
    $uuid2 = (string) Str::uuid();

    foreach ([$uuid1, $uuid2] as $uuid) {
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SampleJob'], JSON_THROW_ON_ERROR),
            'exception' => "RuntimeException: Simulated failure\nStack trace line",
            'failed_at' => now(),
        ]);
    }

    $this->actingAs($superAdmin);

    Livewire::test(HealthPage::class)
        ->assertSee('App\\Jobs\\SampleJob')
        ->call('retryJob', $uuid1)
        ->call('forgetJob', $uuid2);

    expect(DB::table('failed_jobs')->whereIn('uuid', [$uuid1, $uuid2])->count())->toBe(0);
    expect(DB::table('activity_log')->where('event', 'queue_retry')->count())->toBe(1);
    expect(DB::table('activity_log')->where('event', 'queue_forget')->count())->toBe(1);
});

it('writes a compressed SQL backup, prunes beyond 14 files, and fails cleanly when mysqldump errors', function (): void {
    Storage::fake('local');

    foreach (range(1, 14) as $index) {
        $name = 'backups/old-'.str_pad((string) $index, 2, '0', STR_PAD_LEFT).'.sql.gz';
        Storage::disk('local')->put($name, 'old-data');
        touch(Storage::disk('local')->path($name), now()->subDays(20 - $index)->timestamp);
    }

    Process::fake([
        '*' => Process::result(output: "-- MySQL dump\nCREATE TABLE test (id INT);"),
    ]);

    $this->artisan('erp:backup')->assertSuccessful();

    $backups = Storage::disk('local')->files('backups');
    expect($backups)->toHaveCount(14);
    expect(Storage::disk('local')->exists('backups/old-01.sql.gz'))->toBeFalse();

    $newest = collect($backups)->first(fn (string $path): bool => ! str_contains($path, 'old-'));
    expect($newest)->not->toBeNull();
    expect(gzdecode((string) Storage::disk('local')->get((string) $newest)))->toContain('CREATE TABLE test');

    Process::fake([
        '*' => Process::result(errorOutput: 'mysqldump: not found', exitCode: 127),
    ]);

    $this->artisan('erp:backup')->assertFailed();
});
