<?php
namespace App\Enums;
enum EventType: string {
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
}
