<?php
namespace App\Http\Requests\Api\V1;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class UpdateKategoriProdukRequest extends StoreKategoriProdukRequest
{ public function rules(): array { return ['nama_kategori'=>['sometimes','required','string','max:100',Rule::unique('kategori_produk','nama_kategori')->ignore($this->route('kategori')?->id_kategori_produk,'id_kategori_produk')],'status_kategori'=>['sometimes','in:aktif,nonaktif']]; } }
