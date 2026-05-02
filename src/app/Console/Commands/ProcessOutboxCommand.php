<?php
namespace App\Console\Commands;
use App\Actions\ProcessOutboxEvents;
use Illuminate\Console\Command;

class ProcessOutboxCommand extends Command
{
    protected $signature   = 'process:outbox';
    protected $description = 'Process pending outbox events for embedding sync';

    public function handle(ProcessOutboxEvents $action): void
    {
        $this->info('Processing outbox events...');
        $action->execute();
        $this->info('Done.');
    }
}
