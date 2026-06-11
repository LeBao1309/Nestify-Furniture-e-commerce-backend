<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ReleaseExpiredReservations;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReleaseExpiredReservationsJob implements ShouldQueue
{
    use Queueable;

    public function handle(ReleaseExpiredReservations $action): void
    {
        $action->execute();
    }
}
