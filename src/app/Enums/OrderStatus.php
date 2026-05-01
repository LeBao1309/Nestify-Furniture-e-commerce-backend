<?php
namespace App\Enums;
enum OrderStatus: string {
    case PendingPayment = 'pending_payment';
    case Paid           = 'paid';
    case Processing     = 'processing';
    case Shipped        = 'shipped';
    case Delivered      = 'delivered';
    case Cancelled      = 'cancelled';
}
