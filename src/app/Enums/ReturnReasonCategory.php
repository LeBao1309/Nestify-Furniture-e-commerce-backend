<?php

declare(strict_types=1);

namespace App\Enums;

enum ReturnReasonCategory: string
{
    case Damaged = 'damaged';
    case WrongItem = 'wrong_item';
    case NotAsDescribed = 'not_as_described';
    case ChangedMind = 'changed_mind';
    case Other = 'other';
}
