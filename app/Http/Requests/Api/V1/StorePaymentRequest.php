<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['id_membership' => ['required', 'integer', 'exists:membership,id_membership'], 'metode_pembayaran' => ['required', 'in:qris,tunai']];
    }
}
