<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role?->nama_role === 'Admin';
    }

    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key');
        if ($key !== null) {
            $this->headers->set('Idempotency-Key', trim($key));
        }
    }

    public function rules(): array
    {
        return ['id_permintaan' => 'required|integer|exists:permintaan_pembelian,id_permintaan', 'id_supplier_produk' => 'required|integer|exists:supplier_produk,id_supplier_produk', 'metode_pembayaran' => 'required|in:tunai,transfer', 'details' => 'required|array|min:1', 'details.*.id_produk' => 'required|integer|exists:produk,id_produk', 'details.*.jumlah' => 'required|integer|min:1', 'details.*.harga_beli_satuan' => 'required|numeric|min:0'];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $key = $this->header('Idempotency-Key');
            if ($key !== null && trim($key) === '') {
                $validator->errors()->add('Idempotency-Key', 'Header Idempotency-Key tidak boleh kosong.');
            } elseif ($key !== null && strlen($key) > 120) {
                $validator->errors()->add('Idempotency-Key', 'Header Idempotency-Key maksimal 120 karakter.');
            }
        });
    }
}
