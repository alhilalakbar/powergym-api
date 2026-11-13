<?php
namespace App\Http\Requests\Api\V1;
use Illuminate\Foundation\Http\FormRequest;
class StoreProdukRequest extends FormRequest { public function authorize(): bool { return true; } public function rules(): array { return ['id_kategori_produk'=>'required|exists:kategori_produk,id_kategori_produk','kode_produk'=>'prohibited','nama_produk'=>'required|string|max:150','harga'=>'required|numeric|min:0','stok_minimum'=>'required|integer|min:0','status_produk'=>'required|in:aktif,nonaktif']; } }
