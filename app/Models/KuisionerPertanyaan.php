<?php

namespace App\Models;

use App\Models\Traits\HasCode;
use Illuminate\Database\Eloquent\Model;

class KuisionerPertanyaan extends Model
{
    use HasCode;

    protected $table = 'kuisioner_pertanyaan';

    protected $primaryKey = 'kode_pertanyaan';

    protected $fillable = [
        'kode_kategori',
        'pertanyaan',
        'is_wajib',
        'is_active',
        'urutan',
    ];

    protected $casts = [
        'is_wajib' => 'boolean',
        'is_active' => 'boolean',
        'urutan' => 'integer',
    ];

    public function kategori()
    {
        return $this->belongsTo(KuisionerKategori::class, 'kode_kategori', 'kode_kategori');
    }

    public function jawaban()
    {
        return $this->hasMany(KuisionerJawaban::class, 'kode_pertanyaan', 'kode_pertanyaan');
    }
}
