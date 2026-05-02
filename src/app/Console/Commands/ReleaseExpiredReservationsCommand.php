<?php
namespace App\Console\Commands;
use App\Actions\ReleaseExpiredReservations;
use Illuminate\Console\Command;

class ReleaseExpiredReservationsCommand extends Command
{
    protected $signature   = 'release:expired-reservations';
    protected $description = 'Cancel orders pending_payment > 30min and release reserved stock';

    public function handle(ReleaseExpiredReservations $action): void
    {
        $this->info('Releasing expired reservations...');
        $action->execute();
        $this->info('Done.');
    }
}
