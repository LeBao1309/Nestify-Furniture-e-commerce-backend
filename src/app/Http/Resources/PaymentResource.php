<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'gateway'    => $this->gateway,
            'status'     => $this->status->value,
            'amount'     => $this->amount,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
