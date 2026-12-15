<?php

namespace App\Models;

use App\Models\Traits\HasCode;
use Illuminate\Database\Eloquent\Model;

class KuisionerKategori extends Model
{
    use HasCode;

    protected $table = 'kuisioner_kategori';

    protected $primaryKey = 'kode_kategori';

    protected $fillable = [
        'nama_kategori',
        'deskripsi',
        'kode_tahun_akademik',
        'tipe_target',
        'scope_matakuliah',
        'is_active',
        'is_wajib',
        'urutan',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_wajib' => 'boolean',
        'urutan' => 'integer',
    ];

    public function tahunAkademik()
    {
        return $this->belongsTo(TahunAkademik::class, 'kode_tahun_akademik', 'kode_tahun_akademik');
    }

    public function pertanyaan()
    {
        return $this->hasMany(KuisionerPertanyaan::class, 'kode_kategori', 'kode_kategori')
            ->orderBy('urutan')
            ->orderBy('kode_pertanyaan');
    }

    public function matakuliah()
    {
        return $this->belongsToMany(
            Matakuliah::class,
            'kuisioner_kategori_matakuliah',
            'kode_kategori',
            'id_matakuliah',
            'kode_kategori',
            'id_matakuliah'
        )->withTimestamps();
    }

    public function pengisian()
    {
        return $this->hasMany(KuisionerPengisian::class, 'kode_kategori', 'kode_kategori');
    }
}
