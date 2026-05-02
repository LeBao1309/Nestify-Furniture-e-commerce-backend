<?php
namespace App\Policies;
use App\Models\Order;
use App\Models\User;
use App\Enums\OrderStatus;

class OrderPolicy
{
    public function view(User $user, Order $order): bool   { return $user->id === $order->user_id; }
    public function cancel(User $user, Order $order): bool { return $user->id === $order->user_id && $order->status === OrderStatus::PendingPayment; }
    public function createPaymentSession(User $user, Order $order): bool { return $user->id === $order->user_id && $order->status === OrderStatus::PendingPayment; }
}
