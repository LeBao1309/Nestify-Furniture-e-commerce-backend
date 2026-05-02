<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOrderConfirmationJob implements ShouldQueue
{
    use Queueable;
    public function handle(): void { /* TODO */ }
}
