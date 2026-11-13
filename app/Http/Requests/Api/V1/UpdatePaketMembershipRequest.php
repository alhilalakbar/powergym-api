<?php
namespace App\Http\Requests\Api\V1;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class UpdatePaketMembershipRequest extends StorePaketMembershipRequest
{ public function rules(): array { return ['kode_paket_membership'=>['prohibited'],'nama_paket_membership'=>['sometimes','required','string','max:100'],'durasi'=>['sometimes','required','integer','min:1'],'harga'=>['sometimes','required','numeric','min:0'],'status_paket'=>['sometimes','required','in:aktif,nonaktif']]; } }
