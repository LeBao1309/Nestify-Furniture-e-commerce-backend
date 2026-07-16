<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Throwable;

class CleanupStagedModelsCommand extends Command
{
    protected $signature = 'models:cleanup-staging {--hours=3 : Delete staged models older than this many hours}';

    protected $description = 'Delete abandoned staged GLB uploads from R2';

    public function handle(): int
    {
        $hours = filter_var($this->option('hours'), FILTER_VALIDATE_INT);
        if ($hours === false || $hours < 1) {
            $this->components->error('--hours phải là số nguyên lớn hơn hoặc bằng 1.');

            return self::INVALID;
        }

        $disk = Storage::disk('r2');
        $cutoff = now()->subHours($hours)->timestamp;
        $deleted = 0;

        foreach ($disk->allFiles('models/staging') as $key) {
            try {
                if ($disk->lastModified($key) < $cutoff) {
                    $disk->delete($key);
                    $deleted++;
                }
            } catch (Throwable $e) {
                report($e);
                $this->components->warn("Không thể kiểm tra hoặc xóa {$key}.");
            }
        }

        $this->components->info("Đã xóa {$deleted} mô hình staging quá hạn.");

        return self::SUCCESS;
    }
}
