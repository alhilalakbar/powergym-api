<?php
namespace App\Http\Requests\Api\V1;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class UpdateProdukRequest extends FormRequest { public function authorize(): bool { return true; } public function rules(): array { return ['id_kategori_produk'=>'sometimes|exists:kategori_produk,id_kategori_produk','kode_produk'=>'prohibited','nama_produk'=>'sometimes|string|max:150','harga'=>'sometimes|numeric|min:0','stok_minimum'=>'sometimes|integer|min:0','status_produk'=>'sometimes|in:aktif,nonaktif']; } }
