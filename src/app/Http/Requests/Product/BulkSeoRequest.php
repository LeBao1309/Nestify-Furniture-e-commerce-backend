<?php

namespace App\Http\Requests\Product;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a bulk SEO generation request: either scan for products missing SEO
 * ('missing') or generate for an explicit id list ('selected').
 */
class BulkSeoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // route is gated by check.permission:manage_products
    }

    public function rules(): array
    {
        return [
            'scope' => ['required', 'in:missing,selected'],
            'product_ids' => ['required_if:scope,selected', 'array', 'max:200'],
            'product_ids.*' => ['integer', 'exists:products,id'],
        ];
    }
}
