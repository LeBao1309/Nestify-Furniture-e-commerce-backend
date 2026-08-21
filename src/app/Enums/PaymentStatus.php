<?php
namespace App\Enums;
enum PaymentStatus: string {
    case Pending            = 'pending';
    case Paid               = 'paid';
    case Failed             = 'failed';
    case Refunded           = 'refunded';
    case PartiallyRefunded  = 'partially_refunded';
    case Waived             = 'waived';
}
