<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\ProcessOutboxEvents;
use App\Enums\EventType;
use App\Enums\OutboxEventStatus;
use App\Models\OutboxEvent;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Console\Command;

class EmbeddingsSync extends Command
{
    protected $signature = 'ai:embeddings-sync
                           {--drain-only : Bỏ qua bước backfill, chỉ drain outbox hiện có}';

    protected $description = 'Backfill + drain embedding cho toàn bộ sản phẩm active và review approved (1 lệnh).';

    public function handle(ProcessOutboxEvents $processOutbox): int
    {
        if (! $this->option('drain-only')) {
            $this->enqueue();
        }

        $this->drain($processOutbox);

        return self::SUCCESS;
    }

    private function enqueue(): void
    {
        $products = 0;
        Product::query()->active()->select('id')->chunkById(200, function ($chunk) use (&$products) {
            foreach ($chunk as $product) {
                OutboxEvent::create([
                    'entity_type' => 'product',
                    'entity_id'   => $product->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $products++;
            }
        });

        $reviews = 0;
        Review::query()->where('status', 'approved')->select('id')->chunkById(200, function ($chunk) use (&$reviews) {
            foreach ($chunk as $review) {
                OutboxEvent::create([
                    'entity_type' => 'review',
                    'entity_id'   => $review->id,
                    'event_type'  => EventType::Updated->value,
                ]);
                $reviews++;
            }
        });

        $this->info("Enqueued {$products} product(s) and {$reviews} review(s).");
    }

    private function drain(ProcessOutboxEvents $processOutbox): void
    {
        $this->info('Draining outbox…');

        $rounds = 0;
        $maxRounds = 500;

        while ($rounds < $maxRounds && $this->pendingCount() > 0) {
            $processOutbox->execute();
            $rounds++;
            $this->line("  Round {$rounds}: processed batch.");
        }

        $failed = OutboxEvent::where('status', OutboxEventStatus::Failed->value)->count();
        $this->info("Done in {$rounds} round(s). Failed: {$failed}.");

        if ($failed > 0) {
            $this->warn('Một số event thất bại — xem laravel.log tìm "[AI] outbox event processing failed".');
        }
    }

    private function pendingCount(): int
    {
        return OutboxEvent::whereIn('status', [
            OutboxEventStatus::Pending->value,
            OutboxEventStatus::Failed->value,
        ])->where('attempts', '<', 3)->count();
    }
}
