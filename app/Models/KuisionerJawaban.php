<?php

namespace App\Models;

use App\Models\Traits\HasCode;
use Illuminate\Database\Eloquent\Model;

class KuisionerJawaban extends Model
{
    use HasCode;

    protected $table = 'kuisioner_jawaban';

    protected $primaryKey = 'kode_jawaban';

    protected $fillable = [
        'kode_pengisian',
        'kode_pertanyaan',
        'nilai',
    ];

    protected $casts = [
        'nilai' => 'integer',
    ];

    public function pengisian()
    {
        return $this->belongsTo(KuisionerPengisian::class, 'kode_pengisian', 'kode_pengisian');
    }

    public function pertanyaan()
    {
        return $this->belongsTo(KuisionerPertanyaan::class, 'kode_pertanyaan', 'kode_pertanyaan');
    }
}
