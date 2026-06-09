<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * Thrown when the Cloudinary upload API call fails.
 *
 * Decision: extends RuntimeException (unchecked) so callers are not forced to
 * declare it in throws, keeping controller code clean. The controller catches it
 * explicitly and maps it to a 503 JSON response.
 *
 * The $reason parameter is the Cloudinary error message (safe to log, does NOT
 * contain PII — we never include the original filename or user data in $reason).
 */
final class MediaUploadException extends RuntimeException
{
    public function __construct(string $reason)
    {
        parent::__construct("Media upload failed: {$reason}");
    }
}
