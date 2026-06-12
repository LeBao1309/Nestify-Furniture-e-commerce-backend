<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\OutboxEventStatus;
use App\Models\Embedding;
use App\Models\OutboxEvent;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

class ProcessOutboxEvents
{
    private const MAX_ATTEMPTS = 3;

    private const BATCH_SIZE = 50;

    private const CHUNK_SIZE = 3200;

    public function __construct(
        private readonly GenerateEmbedding $generateEmbedding,
    ) {}

    public function execute(): void
    {
        $events = $this->claimPendingEvents();

        foreach ($events as $event) {
            try {
                $this->processEvent($event);

                OutboxEvent::where('id', $event->id)->update([
                    'status'       => OutboxEventStatus::Processed->value,
                    'processed_at' => now(),
                ]);
            } catch (Throwable $e) {
                OutboxEvent::where('id', $event->id)->update([
                    'status'        => OutboxEventStatus::Failed->value,
                    'error_message' => $e->getMessage(),
                ]);

                Log::error('[AI] outbox event processing failed', [
                    'event_id'    => $event->id,
                    'entity_type' => $event->entity_type,
                    'entity_id'   => $event->entity_id,
                    'exception'   => $e::class,
                    'error'       => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Atomically claim a batch of pending/failed events and mark them as processing.
     *
     * @return array<int, object>
     */
    private function claimPendingEvents(): array
    {
        return DB::transaction(function () {
            if (DB::getDriverName() === 'pgsql') {
                $rows = DB::select('
                    SELECT * FROM outbox_events
                    WHERE status IN (?, ?) AND attempts < ?
                    ORDER BY created_at
                    LIMIT ?
                    FOR UPDATE SKIP LOCKED
                ', [
                    OutboxEventStatus::Pending->value,
                    OutboxEventStatus::Failed->value,
                    self::MAX_ATTEMPTS,
                    self::BATCH_SIZE,
                ]);
            } else {
                $rows = DB::table('outbox_events')
                    ->whereIn('status', [OutboxEventStatus::Pending->value, OutboxEventStatus::Failed->value])
                    ->where('attempts', '<', self::MAX_ATTEMPTS)
                    ->orderBy('created_at')
                    ->limit(self::BATCH_SIZE)
                    ->get()
                    ->all();
            }

            foreach ($rows as $row) {
                DB::table('outbox_events')->where('id', $row->id)->update([
                    'status'   => OutboxEventStatus::Processing->value,
                    'attempts' => $row->attempts + 1,
                ]);
            }

            return $rows;
        });
    }

    private function processEvent(object $event): void
    {
        $entity = match ($event->entity_type) {
            'product' => Product::findOrFail($event->entity_id),
            'review'  => Review::findOrFail($event->entity_id),
            default   => throw new InvalidArgumentException("Unsupported entity_type: {$event->entity_type}"),
        };

        $text = match ($event->entity_type) {
            'product' => trim("{$entity->name}. {$entity->description}. ".json_encode($entity->attributes)),
            'review'  => trim("{$entity->title}. {$entity->body}"),
        };

        foreach (str_split($text, self::CHUNK_SIZE) as $index => $chunk) {
            $this->upsertEmbedding($event->entity_type, (int) $event->entity_id, $index, $chunk);
        }
    }

    private function upsertEmbedding(string $entityType, int $entityId, int $chunkIndex, string $chunk): void
    {
        $vector = $this->generateEmbedding->execute($chunk);

        $embedding = Embedding::updateOrCreate(
            ['entity_type' => $entityType, 'entity_id' => $entityId, 'chunk_index' => $chunkIndex],
            ['content' => $chunk, 'model_version' => GenerateEmbedding::MODEL],
        );

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('UPDATE embeddings SET embedding = ?::vector WHERE id = ?', [
                '['.implode(',', $vector).']',
                $embedding->id,
            ]);
        }
    }
}
