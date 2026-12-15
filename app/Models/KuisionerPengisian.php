<?php

namespace App\Models;

use App\Models\Traits\HasCode;
use Illuminate\Database\Eloquent\Model;

class KuisionerPengisian extends Model
{
    use HasCode;

    protected $table = 'kuisioner_pengisian';

    protected $primaryKey = 'kode_pengisian';

    protected $fillable = [
        'kode_kategori',
        'nim',
        'kode_tahun_akademik',
        'kode_krs_detail',
        'kode_dosen',
        'target_key',
        'komentar',
        'submitted_at',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function kategori()
    {
        return $this->belongsTo(KuisionerKategori::class, 'kode_kategori', 'kode_kategori');
    }

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'nim', 'nim');
    }

    public function tahunAkademik()
    {
        return $this->belongsTo(TahunAkademik::class, 'kode_tahun_akademik', 'kode_tahun_akademik');
    }

    public function krsDetail()
    {
        return $this->belongsTo(KrsDetail::class, 'kode_krs_detail', 'kode_krs_detail');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'kode_dosen', 'kode_dosen');
    }

    public function jawaban()
    {
        return $this->hasMany(KuisionerJawaban::class, 'kode_pengisian', 'kode_pengisian');
    }
}
