<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CleanupStagedModelsCommandTest extends TestCase
{
    public function test_it_deletes_only_expired_staging_models(): void
    {
        Carbon::setTestNow('2026-07-16 12:00:00');
        Storage::fake('r2');
        $disk = Storage::disk('r2');

        $old = 'models/staging/1/old.glb';
        $recent = 'models/staging/1/recent.glb';
        $production = 'models/variants/1/final-scaled.glb';
        $disk->put($old, 'old');
        $disk->put($recent, 'recent');
        $disk->put($production, 'production');
        touch($disk->path($old), now()->subHours(4)->timestamp);
        touch($disk->path($recent), now()->subHour()->timestamp);
        touch($disk->path($production), now()->subDay()->timestamp);

        $this->artisan('models:cleanup-staging --hours=3')
            ->expectsOutputToContain('Đã xóa 1 mô hình staging quá hạn.')
            ->assertSuccessful();

        $disk->assertMissing($old);
        $disk->assertExists($recent);
        $disk->assertExists($production);
    }

    public function test_it_rejects_invalid_retention_window(): void
    {
        Storage::fake('r2');

        $this->artisan('models:cleanup-staging --hours=0')->assertExitCode(2);
    }
}
