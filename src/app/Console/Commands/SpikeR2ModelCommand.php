<?php

namespace App\Console\Commands;

use App\Services\R2ModelSpikeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

final class SpikeR2ModelCommand extends Command
{
    protected $signature = 'nestify:spike-r2-model {path : Absolute or local path to a GLB} {--prefix=spikes/models} {--delete : Delete the uploaded test object after verification}';

    protected $description = 'Upload one validated GLB to R2 and inspect its unauthenticated public delivery metadata';

    public function handle(R2ModelSpikeService $service): int
    {
        try {
            $result = $service->upload((string) $this->argument('path'), (string) $this->option('prefix'));
            $origin = rtrim((string) config('app.frontend_url'), '/');
            $request = Http::timeout(60)->withoutRedirecting();
            if ($origin !== '') {
                $request = $request->withHeaders(['Origin' => $origin]);
            }
            $response = $request->get($result['url']);

            $this->components->info('R2 upload completed. Header validation proves CONTAINER_VALID only.');
            $this->table(['Evidence', 'Value'], [
                ['Storage key', $result['key']],
                ['Uploaded bytes', (string) $result['bytes']],
                ['Reported Content-Type', $result['content_type']],
                ['HTTP status', (string) $response->status()],
                ['Content-Type', (string) $response->header('Content-Type')],
                ['Content-Length', (string) $response->header('Content-Length')],
                ['Accept-Ranges', (string) $response->header('Accept-Ranges')],
                ['Access-Control-Allow-Origin', (string) $response->header('Access-Control-Allow-Origin')],
                ['Access-Control-Expose-Headers', (string) $response->header('Access-Control-Expose-Headers')],
                ['Final public URL', $result['url']],
            ]);
            $this->warn('CORS headers above are server-level evidence, not browser CORS proof.');

            if ($this->option('delete')) {
                $service->delete($result['key']);
                $this->components->info('Uploaded spike object deleted.');
            }

            return $response->successful() ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
