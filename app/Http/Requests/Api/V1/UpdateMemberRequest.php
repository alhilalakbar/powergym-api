<?php
namespace App\Http\Requests\Api\V1;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
class UpdateMemberRequest extends StoreMemberRequest
 { public function rules(): array { return ['kode_member'=>['prohibited'],'nama_member'=>['sometimes','required','string','max:100'],'tanggal_daftar'=>['prohibited'],'status_member'=>['prohibited']]; } }
