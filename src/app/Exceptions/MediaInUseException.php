<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Thrown by {@see \App\Services\MediaService::deleteAsset()} when the asset is
 * still referenced by at least one product attachment or category.
 *
 * Decision: extends RuntimeException (unchecked) so callers are not forced to
 * declare it in throws. The controller catches it explicitly and maps it to a
 * 409 JSON response (see Media Library spec).
 */
class MediaInUseException extends \RuntimeException
{
    public function __construct(public readonly int $usageCount)
    {
        parent::__construct("Media asset is used by {$usageCount} place(s).");
    }
}
