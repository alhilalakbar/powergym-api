<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KategoriProduk extends Model
{
    protected $table = 'kategori_produk';

    protected $primaryKey = 'id_kategori_produk';

    public $timestamps = false;

    protected $fillable = ['nama_kategori', 'status_kategori'];

    public function produk()
    {
        return $this->hasMany(Produk::class, 'id_kategori_produk', 'id_kategori_produk');
    }
}
