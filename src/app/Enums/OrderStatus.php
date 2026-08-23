<?php
namespace App\Enums;
enum OrderStatus: string {
    case PendingConfirmation = 'pending_confirmation';
    // Legacy read compatibility during the additive migration window.
    case PendingPayment = 'pending_payment';
    case Paid           = 'paid';
    case Processing     = 'processing';
    case Shipped        = 'shipped';
    case Delivered      = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case ReturnedToStore = 'returned_to_store';
    case Cancelled      = 'cancelled';
}
