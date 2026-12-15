<?php

namespace App\Models;

use App\Models\Traits\HasCode;
use Illuminate\Database\Eloquent\Model;

class PerwalianKonsultasiKrs extends Model
{
    use HasCode;

    protected $table = 'perwalian_konsultasi_krs';

    protected $primaryKey = 'kode_konsultasi_krs';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'nim',
        'kode_dosen',
        'kode_tahun_akademik',
        'semester',
        'tanggal_konsultasi',
        'topik',
        'catatan',
    ];

    protected $casts = [
        'tanggal_konsultasi' => 'date',
        'semester' => 'integer',
    ];

    public function mahasiswa()
    {
        return $this->belongsTo(Mahasiswa::class, 'nim', 'nim');
    }

    public function dosen()
    {
        return $this->belongsTo(Dosen::class, 'kode_dosen', 'kode_dosen');
    }

    public function tahunAkademik()
    {
        return $this->belongsTo(TahunAkademik::class, 'kode_tahun_akademik', 'kode_tahun_akademik');
    }
}
