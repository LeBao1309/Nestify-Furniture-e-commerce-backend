<?php

namespace App\Enums;

enum ReturnRequestStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case InTransit = 'in_transit';
    case Received = 'received';
    case RefundPending = 'refund_pending';
    case Completed = 'completed';
}
