<?php

namespace App\Service;

use App\Http\Responses\ApiResponse;
use App\Models\Dosen;
use App\Models\KhsDetail;
use App\Models\Krs;
use App\Models\KrsDetail;
use App\Models\Mahasiswa;
use App\Models\Perwalian;
use App\Models\PerwalianKonsultasiKrs;
use App\Models\PerwalianKrsValidasi;
use App\Models\TahunAkademik;
use Illuminate\Http\JsonResponse;

class ServicePerwalian
{
    private function isPembimbing(string $nim, int $kodeDosen): bool
    {
        return Perwalian::where('nim', $nim)
            ->where(function ($q) use ($kodeDosen) {
                $q->where('kode_dosen', $kodeDosen)
                    ->orWhere('kode_dosen_perwakilan', $kodeDosen);
            })
            ->exists();
    }

    private function queryPerwalianByDosenSemester(int $kode_dosen, int $semester): \Illuminate\Support\Collection
    {
        return Perwalian::with(['mahasiswa', 'dosen', 'dosenPerwakilan'])
            ->where(function ($q) use ($kode_dosen) {
                $q->where('kode_dosen', $kode_dosen)
                    ->orWhere('kode_dosen_perwakilan', $kode_dosen);
            })
            ->whereHas('mahasiswa.krs', function ($q) use ($semester) {
                $q->where('semester', $semester);
            })
            ->get();
    }

    private function mapPerwalianCollection(\Illuminate\Support\Collection $records): array
    {
        return $records->map(function ($record, $idx) {
            return [
                'id' => $idx + 1,
                'code' => $record->toCode(),
                'nim' => $record->nim,
                'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                'code_dosen' => $record->dosen?->toCode(),
                'nama_dosen' => optional($record->dosen)->nama_dosen,
                'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
            ];
        })->values()->toArray();
    }

    public function getPerwalianByMahasiswa(string $nim)
    {
        $mahasiswa = Mahasiswa::with('programStudi')
            ->select('nim', 'nama_mahasiswa', 'program_studi_kode')
            ->where('nim', $nim)
            ->first();

        if (! $mahasiswa) {
            return ApiResponse::notFound('Mahasiswa tidak ditemukan');
        }

        $perwalianRecords = Perwalian::with(['mahasiswa', 'dosen', 'dosenPerwakilan'])
            ->where('nim', $nim)
            ->get();

        $validasiRecords = PerwalianKrsValidasi::with(['mahasiswa', 'dosenValidator'])
            ->where('nim', $nim)
            ->get();

        $data = [
            'mahasiswa' => [
                'code' => $mahasiswa->toCode(),
                'nim' => $mahasiswa->nim,
                'nama_mahasiswa' => $mahasiswa->nama_mahasiswa,
                'nama_program_studi' => optional($mahasiswa->programStudi)->nama_program_studi,
            ],
            'perwalian' => $perwalianRecords->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen' => $record->dosen?->toCode(),
                    'nama_dosen' => optional($record->dosen)->nama_dosen,
                    'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                    'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
                ];
            })->values()->toArray(),
            'krs_validasi' => $validasiRecords->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen_validator' => $record->dosenValidator?->toCode(),
                    'nama_dosen_validator' => optional($record->dosenValidator)->nama_dosen,
                    'status_krs' => $record->status_krs,
                    'catatan' => $record->catatan,
                ];
            })->values()->toArray(),
        ];

        return ApiResponse::success($data, 'Perwalian mahasiswa retrieved successfully.');
    }

    public function getPerwalianByDosen(int $kode_dosen)
    {
        $dosen = Dosen::find($kode_dosen);

        if (! $dosen) {
            return ApiResponse::notFound('Dosen tidak ditemukan');
        }

        $records = Perwalian::with(['mahasiswa', 'dosen', 'dosenPerwakilan'])
            ->where(function ($q) use ($kode_dosen) {
                $q->where('kode_dosen', $kode_dosen)
                    ->orWhere('kode_dosen_perwakilan', $kode_dosen);
            })
            ->get();

        $data = [
            'dosen' => [
                'code' => $dosen->toCode(),
                'nama_dosen' => $dosen->nama_dosen,
            ],
            'perwalian' => $records->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen' => $record->dosen?->toCode(),
                    'nama_dosen' => optional($record->dosen)->nama_dosen,
                    'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                    'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
                ];
            })->values()->toArray(),
        ];

        return ApiResponse::success($data, 'Perwalian dosen retrieved successfully.');
    }

    public function storePerwalian(array $payload)
    {
        $mahasiswa = Mahasiswa::find($payload['nim']);
        if (! $mahasiswa) {
            return ApiResponse::notFound('Mahasiswa tidak ditemukan');
        }

        $dosen = Dosen::find($payload['kode_dosen']);
        if (! $dosen) {
            return ApiResponse::notFound('Dosen tidak ditemukan');
        }

        $dosenPerwakilan = null;
        if (isset($payload['kode_dosen_perwakilan'])) {
            if ($payload['kode_dosen'] === $payload['kode_dosen_perwakilan']) {
                return ApiResponse::error('Dosen perwakilan tidak boleh sama dengan dosen wali utama.', 422);
            }

            $dosenPerwakilan = Dosen::find($payload['kode_dosen_perwakilan']);
            if (! $dosenPerwakilan) {
                return ApiResponse::notFound('Dosen perwakilan tidak ditemukan');
            }
        }

        $existing = Perwalian::where('nim', $payload['nim'])->first();
        if ($existing) {
            return ApiResponse::error('Mahasiswa sudah memiliki dosen pembimbing akademik.', 422);
        }

        $perwalian = Perwalian::create($payload);

        return ApiResponse::success([
            'code' => $perwalian->toCode(),
            'nim' => $perwalian->nim,
            'nama_mahasiswa' => $mahasiswa->nama_mahasiswa,
            'code_dosen' => $dosen->toCode(),
            'nama_dosen' => $dosen->nama_dosen,
            'code_dosen_perwakilan' => $dosenPerwakilan?->toCode(),
            'nama_dosen_perwakilan' => $dosenPerwakilan?->nama_dosen,
        ], 'Perwalian berhasil ditambahkan.', 201);
    }

    public function storeBatchPerwalian(int $kodeDosen, ?int $kodeDosenPerwakilan, array $nims): JsonResponse
    {
        $dosen = Dosen::find($kodeDosen);
        if (! $dosen) {
            return ApiResponse::notFound('Dosen tidak ditemukan');
        }

        $dosenPerwakilan = null;
        if ($kodeDosenPerwakilan !== null) {
            if ($kodeDosen === $kodeDosenPerwakilan) {
                return ApiResponse::error('Dosen perwakilan tidak boleh sama dengan dosen wali utama.', 422);
            }

            $dosenPerwakilan = Dosen::find($kodeDosenPerwakilan);
            if (! $dosenPerwakilan) {
                return ApiResponse::notFound('Dosen perwakilan tidak ditemukan');
            }
        }

        $created = [];
        $skipped = [];

        \Illuminate\Support\Facades\DB::beginTransaction();
        try {
            foreach ($nims as $nim) {
                $mahasiswa = Mahasiswa::find($nim);
                if (! $mahasiswa) {
                    $skipped[] = [
                        'nim' => $nim,
                        'alasan' => 'Mahasiswa tidak ditemukan',
                    ];
                    continue;
                }

                $existing = Perwalian::where('nim', $nim)->first();
                if ($existing) {
                    $skipped[] = [
                        'nim' => $nim,
                        'alasan' => 'Sudah memiliki dosen pembimbing akademik',
                    ];
                    continue;
                }

                $perwalian = Perwalian::create([
                    'nim' => $nim,
                    'kode_dosen' => $kodeDosen,
                    'kode_dosen_perwakilan' => $kodeDosenPerwakilan,
                ]);

                $created[] = [
                    'code' => $perwalian->toCode(),
                    'nim' => $perwalian->nim,
                    'nama_mahasiswa' => $mahasiswa->nama_mahasiswa,
                ];
            }

            \Illuminate\Support\Facades\DB::commit();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return ApiResponse::serverError('Gagal memproses penugasan massal perwalian.');
        }

        return ApiResponse::success([
            'dosen' => [
                'code' => $dosen->toCode(),
                'nama_dosen' => $dosen->nama_dosen,
            ],
            'dosen_perwakilan' => $dosenPerwakilan ? [
                'code' => $dosenPerwakilan->toCode(),
                'nama_dosen' => $dosenPerwakilan->nama_dosen,
            ] : null,
            'total_diproses' => count($nims),
            'total_berhasil' => count($created),
            'total_dilewati' => count($skipped),
            'berhasil' => $created,
            'dilewati' => $skipped,
        ], 'Batch perwalian selesai diproses.', 201);
    }

    public function updatePerwalian(int $kode_perwalian, array $payload)
    {
        $perwalian = Perwalian::find($kode_perwalian);
        if (! $perwalian) {
            return ApiResponse::notFound('Perwalian tidak ditemukan');
        }

        if (isset($payload['nim'])) {
            $mahasiswa = Mahasiswa::find($payload['nim']);
            if (! $mahasiswa) {
                return ApiResponse::notFound('Mahasiswa tidak ditemukan');
            }

            $existing = Perwalian::where('nim', $payload['nim'])
                ->where('kode_perwalian', '!=', $kode_perwalian)
                ->first();
            if ($existing) {
                return ApiResponse::error('Mahasiswa sudah memiliki dosen pembimbing akademik di data lain.', 422);
            }
        }

        if (isset($payload['kode_dosen'])) {
            $dosen = Dosen::find($payload['kode_dosen']);
            if (! $dosen) {
                return ApiResponse::notFound('Dosen tidak ditemukan');
            }
        }

        if (array_key_exists('kode_dosen_perwakilan', $payload)) {
            if ($payload['kode_dosen_perwakilan'] !== null) {
                $targetKodeDosen = $payload['kode_dosen'] ?? $perwalian->kode_dosen;
                if ($targetKodeDosen === $payload['kode_dosen_perwakilan']) {
                    return ApiResponse::error('Dosen perwakilan tidak boleh sama dengan dosen wali utama.', 422);
                }

                $dosenPerwakilan = Dosen::find($payload['kode_dosen_perwakilan']);
                if (! $dosenPerwakilan) {
                    return ApiResponse::notFound('Dosen perwakilan tidak ditemukan');
                }
            }
        }

        $perwalian->update($payload);
        $perwalian->refresh();

        return ApiResponse::success([
            'code' => $perwalian->toCode(),
            'nim' => $perwalian->nim,
            'nama_mahasiswa' => optional($perwalian->mahasiswa)->nama_mahasiswa,
            'code_dosen' => $perwalian->dosen?->toCode(),
            'nama_dosen' => optional($perwalian->dosen)->nama_dosen,
            'code_dosen_perwakilan' => $perwalian->dosenPerwakilan?->toCode(),
            'nama_dosen_perwakilan' => optional($perwalian->dosenPerwakilan)->nama_dosen,
        ], 'Perwalian berhasil diperbarui.');
    }

    public function deletePerwalian(int $kode_perwalian): JsonResponse
    {
        $perwalian = Perwalian::find($kode_perwalian);

        if (! $perwalian) {
            return ApiResponse::notFound('Perwalian tidak ditemukan');
        }

        $code = $perwalian->toCode();
        $nim = $perwalian->nim;

        $perwalian->delete();

        return ApiResponse::success([
            'code' => $code,
            'nim' => $nim,
        ], 'Perwalian berhasil dihapus.');
    }

    public function getAllPerwalian(?string $nim = null, ?int $kode_dosen = null, ?string $kode_program_studi = null, int $perPage = 20)
    {
        $query = Perwalian::with(['mahasiswa.programStudi', 'dosen', 'dosenPerwakilan'])
            ->when($nim, function ($q, $nim) {
                return $q->where('nim', $nim);
            })
            ->when($kode_dosen, function ($q, $kode) {
                return $q->where(function ($sub) use ($kode) {
                    $sub->where('kode_dosen', $kode)
                        ->orWhere('kode_dosen_perwakilan', $kode);
                });
            })
            ->when($kode_program_studi, function ($q, $prodi) {
                return $q->whereHas('mahasiswa', function ($m) use ($prodi) {
                    $m->where('program_studi_kode', $prodi);
                });
            });

        $paginator = $query->paginate($perPage);

        $paginator->getCollection()->transform(function ($item, $index) {
            return [
                'id' => $index + 1,
                'code' => $item->toCode(),
                'nim' => $item->nim,
                'nama_mahasiswa' => optional($item->mahasiswa)->nama_mahasiswa,
                'nama_program_studi' => optional(optional($item->mahasiswa)->programStudi)->nama_program_studi,
                'code_dosen' => $item->dosen?->toCode(),
                'nama_dosen' => optional($item->dosen)->nama_dosen,
                'code_dosen_perwakilan' => $item->dosenPerwakilan?->toCode(),
                'nama_dosen_perwakilan' => optional($item->dosenPerwakilan)->nama_dosen,
            ];
        });

        return ApiResponse::paginated($paginator, 'Daftar perwalian');
    }

    public function getPerwalianByDosenName(string $nama_dosen)
    {
        $dosenList = Dosen::where('nama_dosen', 'LIKE', "%{$nama_dosen}%")
            ->select('kode_dosen', 'nama_dosen')
            ->get();

        if ($dosenList->isEmpty()) {
            return ApiResponse::notFound('Dosen tidak ditemukan');
        }

        $kodeDosen = $dosenList->pluck('kode_dosen')->toArray();

        $records = Perwalian::with(['mahasiswa', 'dosen', 'dosenPerwakilan'])
            ->where(function ($q) use ($kodeDosen) {
                $q->whereIn('kode_dosen', $kodeDosen)
                    ->orWhereIn('kode_dosen_perwakilan', $kodeDosen);
            })
            ->get();

        $data = [
            'dosen_found' => $dosenList->map(function ($dosen) {
                return [
                    'code' => $dosen->toCode(),
                    'nama_dosen' => $dosen->nama_dosen,
                ];
            })->values()->toArray(),
            'perwalian' => $records->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen' => $record->dosen?->toCode(),
                    'nama_dosen' => optional($record->dosen)->nama_dosen,
                    'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                    'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
                ];
            })->values()->toArray(),
        ];

        return ApiResponse::success($data, 'Perwalian dosen by nama retrieved successfully.');
    }

    public function getPerwalianByMahasiswaName(string $nama_mahasiswa)
    {
        $mahasiswaList = Mahasiswa::with('programStudi')
            ->where('nama_mahasiswa', 'LIKE', "%{$nama_mahasiswa}%")
            ->select('nim', 'nama_mahasiswa', 'program_studi_kode')
            ->get();

        if ($mahasiswaList->isEmpty()) {
            return ApiResponse::notFound('Mahasiswa tidak ditemukan');
        }

        $nimList = $mahasiswaList->pluck('nim')->toArray();

        $perwalianRecords = Perwalian::with(['mahasiswa', 'dosen', 'dosenPerwakilan'])
            ->whereIn('nim', $nimList)
            ->get();

        $validasiRecords = PerwalianKrsValidasi::with(['mahasiswa', 'dosenValidator'])
            ->whereIn('nim', $nimList)
            ->get();

        $data = [
            'mahasiswa_found' => $mahasiswaList->map(function ($mhs) {
                return [
                    'code' => $mhs->toCode(),
                    'nim' => $mhs->nim,
                    'nama_mahasiswa' => $mhs->nama_mahasiswa,
                    'nama_program_studi' => optional($mhs->programStudi)->nama_program_studi,
                ];
            })->values()->toArray(),
            'perwalian' => $perwalianRecords->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen' => $record->dosen?->toCode(),
                    'nama_dosen' => optional($record->dosen)->nama_dosen,
                    'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                    'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
                ];
            })->values()->toArray(),
            'krs_validasi' => $validasiRecords->map(function ($record, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $record->toCode(),
                    'nim' => $record->nim,
                    'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                    'code_dosen_validator' => $record->dosenValidator?->toCode(),
                    'nama_dosen_validator' => optional($record->dosenValidator)->nama_dosen,
                    'status_krs' => $record->status_krs,
                    'catatan' => $record->catatan,
                ];
            })->values()->toArray(),
        ];

        return ApiResponse::success($data, 'Perwalian mahasiswa by nama retrieved successfully.');
    }

    public function getJumlahPerwalian(int $kode_dosen, int $semester): JsonResponse
    {
        $perwalian = $this->queryPerwalianByDosenSemester($kode_dosen, $semester);

        $data = [
            'code_dosen' => optional(Dosen::find($kode_dosen))->toCode(),
            'semester' => $semester,
            'jumlah' => $perwalian->count(),
            'perwalian' => $this->mapPerwalianCollection($perwalian),
        ];

        return ApiResponse::success($data, 'Jumlah perwalian retrieved successfully.');
    }

    public function getDaftarPerwalian(int $kode_dosen, int $semester): JsonResponse
    {
        $perwalian = $this->queryPerwalianByDosenSemester($kode_dosen, $semester);
        $activeTA = TahunAkademik::active()->first();
        $nims = $perwalian->pluck('nim')->unique()->values();

        $krsByNim = Krs::whereIn('nim', $nims)
            ->where('semester', $semester)
            ->when($activeTA, fn ($q) => $q->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik))
            ->get()
            ->keyBy('nim');

        $validasiByNim = PerwalianKrsValidasi::whereIn('nim', $nims)
            ->orderByDesc('kode_perwalian_krs_validasi')
            ->get()
            ->unique('nim')
            ->keyBy('nim');

        $konsultasiCountByNim = $activeTA
            ? PerwalianKonsultasiKrs::whereIn('nim', $nims)
                ->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik)
                ->selectRaw('nim, COUNT(*) as total')
                ->groupBy('nim')
                ->pluck('total', 'nim')
            : collect();

        $items = $perwalian->map(function ($record, $idx) use ($krsByNim, $validasiByNim, $konsultasiCountByNim) {
            $krs = $krsByNim->get($record->nim);
            $validasi = $validasiByNim->get($record->nim);
            $jumlahKonsultasi = (int) ($konsultasiCountByNim->get($record->nim) ?? 0);

            return [
                'id' => $idx + 1,
                'code' => $record->toCode(),
                'nim' => $record->nim,
                'nama_mahasiswa' => optional($record->mahasiswa)->nama_mahasiswa,
                'code_dosen' => $record->dosen?->toCode(),
                'nama_dosen' => optional($record->dosen)->nama_dosen,
                'code_dosen_perwakilan' => $record->dosenPerwakilan?->toCode(),
                'nama_dosen_perwakilan' => optional($record->dosenPerwakilan)->nama_dosen,
                'code_krs' => $krs?->toCode(),
                'code_validasi_krs' => $validasi?->toCode(),
                'status_krs' => $validasi?->status_krs ?? 'N',
                'jumlah_konsultasi' => $jumlahKonsultasi,
                'bisa_validasi_krs' => $jumlahKonsultasi >= 1,
            ];
        })->values()->toArray();

        $data = [
            'code_dosen' => optional(Dosen::find($kode_dosen))->toCode(),
            'semester' => $semester,
            'perwalian' => $items,
        ];

        return ApiResponse::success($data, 'Daftar perwalian retrieved successfully.');
    }

    public function storeValidasiKrs(array $payload): JsonResponse
    {
        $mahasiswa = Mahasiswa::find($payload['nim']);
        if (! $mahasiswa) {
            return ApiResponse::notFound('Mahasiswa tidak ditemukan');
        }

        if (! $this->isPembimbing($payload['nim'], (int) $payload['kode_dosen_validator'])) {
            return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
        }

        $activeTA = TahunAkademik::active()->first();

        // Syarat wajib: minimal 1 konsultasi KRS pada tahun akademik aktif sebelum validasi 'A' diaktifkan
        if ($payload['status_krs'] === 'A') {
            if (! $activeTA) {
                return ApiResponse::error('Tahun akademik aktif tidak ditemukan.', 422);
            }

            $hasKonsultasi = PerwalianKonsultasiKrs::where('nim', $payload['nim'])
                ->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik)
                ->exists();

            if (! $hasKonsultasi) {
                return ApiResponse::error(
                    'Mahasiswa belum memiliki catatan konsultasi KRS pada semester ini. Minimal 1 kali konsultasi diperlukan sebelum validasi KRS.',
                    422
                );
            }
        }

        $existing = PerwalianKrsValidasi::where('nim', $payload['nim'])
            ->latest('kode_perwalian_krs_validasi')
            ->first();

        if ($existing && $existing->status_krs === 'A' && $payload['status_krs'] === 'A') {
            return ApiResponse::error('KRS mahasiswa ini sudah divalidasi.', 409);
        }

        $catatan = $payload['catatan'] ?? null;

        if ($existing) {
            $existing->update([
                'kode_dosen_validator' => $payload['kode_dosen_validator'],
                'status_krs' => $payload['status_krs'],
                'catatan' => $catatan,
            ]);
            $validasi = $existing->refresh();
        } else {
            $validasi = PerwalianKrsValidasi::create([
                'nim' => $payload['nim'],
                'kode_dosen_validator' => $payload['kode_dosen_validator'],
                'status_krs' => $payload['status_krs'],
                'catatan' => $catatan,
            ]);
        }

        // Jika status A, buat KhsDetail untuk setiap krs_detail yang belum memiliki KhsDetail
        if ($payload['status_krs'] === 'A' && $activeTA) {
            $krs = Krs::where('nim', $payload['nim'])
                ->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik)
                ->first();

            if ($krs) {
                $krsDetails = KrsDetail::where('kode_krs', $krs->kode_krs)->get();
                $existingDetailIds = KhsDetail::whereIn('kode_krs_detail', $krsDetails->pluck('kode_krs_detail'))
                    ->pluck('kode_krs_detail')
                    ->flip();

                $insertData = [];
                foreach ($krsDetails as $detail) {
                    if ($existingDetailIds->has($detail->kode_krs_detail)) {
                        continue;
                    }
                    $insertData[] = [
                        'kode_krs_detail' => $detail->kode_krs_detail,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                if (! empty($insertData)) {
                    KhsDetail::insert($insertData);
                }
            }
        }

        return ApiResponse::success([
            'code_perwalian_krs_validasi' => $validasi->toCode(),
            'nim' => $validasi->nim,
            'code_dosen_validator' => $validasi->dosenValidator?->toCode(),
            'status_krs' => $validasi->status_krs,
            'catatan' => $validasi->catatan,
        ], 'Validasi KRS berhasil disimpan.', 201);
    }

    public function getKonsultasiKrs(int $kodeDosen, ?string $nim = null, ?int $kodeTahunAkademik = null): JsonResponse
    {
        if ($nim !== null && ! $this->isPembimbing($nim, $kodeDosen)) {
            return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
        }

        $targetTaId = $kodeTahunAkademik ?? TahunAkademik::active()->value('kode_tahun_akademik');

        $query = PerwalianKonsultasiKrs::with(['mahasiswa', 'dosen', 'tahunAkademik'])
            ->whereHas('mahasiswa', function ($q) use ($kodeDosen) {
                $q->whereIn('nim', function ($sub) use ($kodeDosen) {
                    $sub->select('nim')
                        ->from('perwalian')
                        ->where('kode_dosen', $kodeDosen)
                        ->orWhere('kode_dosen_perwakilan', $kodeDosen);
                });
            })
            ->when($nim, fn ($q) => $q->where('nim', $nim))
            ->when($targetTaId, fn ($q) => $q->where('kode_tahun_akademik', $targetTaId))
            ->orderByDesc('tanggal_konsultasi')
            ->orderByDesc('kode_konsultasi_krs');

        $records = $query->get();

        $data = [
            'jumlah_konsultasi' => $records->count(),
            'bisa_validasi_krs' => $records->isNotEmpty(),
            'konsultasi' => $records->map(function ($item, $idx) {
                return [
                    'id' => $idx + 1,
                    'code' => $item->toCode(),
                    'nim' => $item->nim,
                    'nama_mahasiswa' => optional($item->mahasiswa)->nama_mahasiswa,
                    'code_dosen' => $item->dosen?->toCode(),
                    'nama_dosen' => optional($item->dosen)->nama_dosen,
                    'code_tahun_akademik' => $item->tahunAkademik?->toCode(),
                    'tahun_akademik' => optional($item->tahunAkademik)->tahun_akademik,
                    'semester' => $item->semester,
                    'tanggal_konsultasi' => $item->tanggal_konsultasi?->format('Y-m-d'),
                    'topik' => $item->topik,
                    'catatan' => $item->catatan,
                ];
            })->values()->toArray(),
        ];

        return ApiResponse::success($data, 'Daftar konsultasi KRS berhasil diambil.');
    }

    public function storeKonsultasiKrs(array $payload): JsonResponse
    {
        $mahasiswa = Mahasiswa::find($payload['nim']);
        if (! $mahasiswa) {
            return ApiResponse::notFound('Mahasiswa tidak ditemukan');
        }

        if (! $this->isPembimbing($payload['nim'], (int) $payload['kode_dosen'])) {
            return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
        }

        $ta = isset($payload['kode_tahun_akademik'])
            ? TahunAkademik::find($payload['kode_tahun_akademik'])
            : TahunAkademik::active()->first();

        if (! $ta) {
            return ApiResponse::error('Tahun akademik aktif tidak ditemukan.', 422);
        }

        $semester = $payload['semester']
            ?? (int) (Krs::where('nim', $payload['nim'])
                ->where('kode_tahun_akademik', $ta->kode_tahun_akademik)
                ->value('semester') ?? (new ServiceSemester)->hitung($payload['nim'], $ta));

        $konsultasi = PerwalianKonsultasiKrs::create([
            'nim' => $payload['nim'],
            'kode_dosen' => $payload['kode_dosen'],
            'kode_tahun_akademik' => $ta->kode_tahun_akademik,
            'semester' => $semester,
            'tanggal_konsultasi' => $payload['tanggal_konsultasi'] ?? now()->toDateString(),
            'topik' => $payload['topik'] ?? null,
            'catatan' => $payload['catatan'],
        ]);

        $konsultasi->load(['mahasiswa', 'dosen', 'tahunAkademik']);

        return ApiResponse::success([
            'code' => $konsultasi->toCode(),
            'nim' => $konsultasi->nim,
            'nama_mahasiswa' => optional($konsultasi->mahasiswa)->nama_mahasiswa,
            'code_dosen' => $konsultasi->dosen?->toCode(),
            'nama_dosen' => optional($konsultasi->dosen)->nama_dosen,
            'code_tahun_akademik' => $konsultasi->tahunAkademik?->toCode(),
            'semester' => $konsultasi->semester,
            'tanggal_konsultasi' => $konsultasi->tanggal_konsultasi?->format('Y-m-d'),
            'topik' => $konsultasi->topik,
            'catatan' => $konsultasi->catatan,
            'bisa_validasi_krs' => true,
        ], 'Konsultasi KRS berhasil dicatat.', 201);
    }

    public function updateKonsultasiKrs(int $kodeKonsultasi, int $kodeDosen, array $payload): JsonResponse
    {
        $konsultasi = PerwalianKonsultasiKrs::find($kodeKonsultasi);
        if (! $konsultasi) {
            return ApiResponse::notFound('Catatan konsultasi KRS tidak ditemukan.');
        }

        if (! $this->isPembimbing($konsultasi->nim, $kodeDosen)) {
            return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
        }

        $konsultasi->update(array_filter([
            'tanggal_konsultasi' => $payload['tanggal_konsultasi'] ?? null,
            'topik' => array_key_exists('topik', $payload) ? $payload['topik'] : null,
            'catatan' => $payload['catatan'] ?? null,
        ], fn ($v) => $v !== null));

        $konsultasi->refresh()->load(['mahasiswa', 'dosen', 'tahunAkademik']);

        return ApiResponse::success([
            'code' => $konsultasi->toCode(),
            'nim' => $konsultasi->nim,
            'semester' => $konsultasi->semester,
            'tanggal_konsultasi' => $konsultasi->tanggal_konsultasi?->format('Y-m-d'),
            'topik' => $konsultasi->topik,
            'catatan' => $konsultasi->catatan,
        ], 'Catatan konsultasi KRS berhasil diperbarui.');
    }

    public function deleteKonsultasiKrs(int $kodeKonsultasi, int $kodeDosen): JsonResponse
    {
        $konsultasi = PerwalianKonsultasiKrs::find($kodeKonsultasi);
        if (! $konsultasi) {
            return ApiResponse::notFound('Catatan konsultasi KRS tidak ditemukan.');
        }

        if (! $this->isPembimbing($konsultasi->nim, $kodeDosen)) {
            return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
        }

        $totalKonsultasi = PerwalianKonsultasiKrs::where('nim', $konsultasi->nim)
            ->where('kode_tahun_akademik', $konsultasi->kode_tahun_akademik)
            ->count();

        $validasiAktif = PerwalianKrsValidasi::where('nim', $konsultasi->nim)
            ->where('status_krs', 'A')
            ->exists();

        if ($validasiAktif && $totalKonsultasi <= 1) {
            return ApiResponse::error(
                'Tidak dapat menghapus satu-satunya catatan konsultasi karena KRS mahasiswa sudah divalidasi.',
                422
            );
        }

        $code = $konsultasi->toCode();
        $konsultasi->delete();

        return ApiResponse::success([
            'code' => $code,
        ], 'Catatan konsultasi KRS berhasil dihapus.');
    }

    public function revisiValidasiKrs(array $payload): JsonResponse
    {
        $validasi = PerwalianKrsValidasi::find($payload['kode_perwalian_krs_validasi']);
        if (! $validasi) {
            return ApiResponse::notFound('Validasi KRS tidak ditemukan');
        }

        if (isset($payload['kode_dosen_validator'])) {
            $kodeDosen = (int) $payload['kode_dosen_validator'];
            $isPembimbing = Perwalian::where('nim', $validasi->nim)
                ->where(function ($q) use ($kodeDosen) {
                    $q->where('kode_dosen', $kodeDosen)
                        ->orWhere('kode_dosen_perwakilan', $kodeDosen);
                })
                ->exists();

            if (! $isPembimbing) {
                return ApiResponse::error('Anda bukan pembimbing mahasiswa ini.', 403);
            }
        }

        if ($validasi->status_krs !== 'A') {
            return ApiResponse::error('Validasi KRS bukan status A, tidak bisa direvisi.', 422);
        }

        // Cek apakah sudah ada nilai
        $activeTA = TahunAkademik::active()->first();
        if ($activeTA) {
            $krs = Krs::where('nim', $validasi->nim)
                ->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik)
                ->first();

            if ($krs) {
                $krsDetails = KrsDetail::where('kode_krs', $krs->kode_krs)->get();
                foreach ($krsDetails as $detail) {
                    $khsDetail = KhsDetail::where('kode_krs_detail', $detail->kode_krs_detail)
                        ->whereNotNull('nilai_akhir')
                        ->first();

                    if ($khsDetail) {
                        return ApiResponse::error('KRS sudah memiliki nilai, tidak bisa direvisi.', 422);
                    }
                }
            }
        }

        \Illuminate\Support\Facades\DB::beginTransaction();

        try {
            // Hapus KhsDetail terkait
            $activeTA = TahunAkademik::active()->first();
            if ($activeTA) {
                $krs = Krs::where('nim', $validasi->nim)
                    ->where('kode_tahun_akademik', $activeTA->kode_tahun_akademik)
                    ->first();

                if ($krs) {
                    $krsDetails = KrsDetail::where('kode_krs', $krs->kode_krs)->get();
                    foreach ($krsDetails as $detail) {
                        KhsDetail::where('kode_krs_detail', $detail->kode_krs_detail)->delete();
                    }
                }
            }

            // Update status validasi
            $validasi->update([
                'status_krs' => 'N',
                'catatan' => $payload['catatan'] ?? $validasi->catatan,
            ]);

            \Illuminate\Support\Facades\DB::commit();

            return ApiResponse::success([
                'code_perwalian_krs_validasi' => $validasi->toCode(),
                'nim' => $validasi->nim,
                'status_krs' => 'N',
                'catatan' => $validasi->catatan,
            ], 'Revisi KRS berhasil. Mahasiswa dapat mengubah KRS kembali.');

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return ApiResponse::serverError('Gagal merevisi KRS.');
        }
    }

    public function batalPerwalian(int $kode_perwalian, int $kode_dosen): JsonResponse
    {
        $perwalian = Perwalian::find($kode_perwalian);

        if (! $perwalian) {
            return ApiResponse::notFound('Perwalian tidak ditemukan');
        }

        if ($perwalian->kode_dosen != $kode_dosen && $perwalian->kode_dosen_perwakilan != $kode_dosen) {
            return ApiResponse::error('Anda tidak memiliki akses untuk membatalkan perwalian ini.', 403);
        }

        $perwalian->delete();

        return ApiResponse::success([
            'code_perwalian' => $perwalian->toCode(),
            'nim' => $perwalian->nim,
            'status' => 'dibatalkan',
        ], 'Perwalian berhasil dibatalkan.');
    }
}
