<?php
namespace App\Jobs;
use App\Actions\ProcessOutboxEvents;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessEmbeddingJob implements ShouldQueue
{
    use Queueable;
    public function handle(ProcessOutboxEvents $action): void { $action->execute(); }
}
