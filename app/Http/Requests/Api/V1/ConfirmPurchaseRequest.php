<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmPurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->nama_role === 'Admin';
    }

    public function rules(): array
    {
        return [];
    }
}
