<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\Order;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function slug(): string;

    /** @return array{payment_url: string, order_code: int, payment_link_id: string} */
    public function createSession(Order $order, string $returnUrl): array;

    /** Recover a previously-created provider link after an unknown create outcome. */
    public function recoverSession(Order $order): ?array;

    public function verifyCallback(Request $request): bool;

    /** @return array{transaction_reference: string, order_code: int, payment_link_id: ?string, order_id: int, status: string, amount: string} */
    public function extractTransactionData(Request $request): array;

    /**
     * Query the gateway for the authoritative status of an order's payment, used to
     * reconcile when the async callback is delayed or never arrives. Returns null
     * when the gateway is unreachable (caller should treat as "still unknown").
     *
     * @return array{transaction_reference: string, order_code: int, payment_link_id: ?string, order_id: int, status: string, amount: string}|null
     */
    public function fetchTransactionStatus(Order $order): ?array;
}
