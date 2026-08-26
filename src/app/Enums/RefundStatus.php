<?php

declare(strict_types=1);

namespace App\Enums;

enum RefundStatus: string
{
    case Requested = 'requested';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case NeedsReview = 'needs_review';
    case LegacyUnknown = 'legacy_unknown';

    public static function consumingCapacity(): array
    {
        return [self::Requested, self::Processing, self::Succeeded, self::NeedsReview, self::LegacyUnknown];
    }

    public static function openObligation(): array
    {
        return [self::Requested, self::Processing, self::NeedsReview, self::LegacyUnknown];
    }
}
