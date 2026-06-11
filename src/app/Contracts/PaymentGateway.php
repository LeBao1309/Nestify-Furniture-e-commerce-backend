<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function slug(): string;

    /** @return array{payment_url: string, transaction_id: string} */
    public function createSession(Order $order, string $returnUrl): array;

    public function verifyCallback(Request $request): bool;

    /** @return array{transaction_id: string, order_id: int, status: string, amount: string} */
    public function extractTransactionData(Request $request): array;

    public function refund(Payment $payment, string $reason): bool;
}
