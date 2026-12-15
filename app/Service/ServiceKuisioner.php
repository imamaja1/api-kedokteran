<?php

namespace App\Service;

use App\Http\Responses\ApiResponse;
use App\Models\Dosen;
use App\Models\KelasGroup;
use App\Models\Krs;
use App\Models\KrsDetail;
use App\Models\KuisionerJawaban;
use App\Models\KuisionerKategori;
use App\Models\KuisionerPengisian;
use App\Models\KuisionerPertanyaan;
use App\Models\Matakuliah;
use App\Models\TahunAkademik;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ServiceKuisioner
{
    // ─────────────────────────────────────────────────────────────────────────
    // STAFF: PERIODE KUISIONER PER TAHUN AKADEMIK
    // ─────────────────────────────────────────────────────────────────────────

    public function listPeriode(array $filters = []): JsonResponse
    {
        $query = TahunAkademik::query()->orderByDesc('kode_tahun_akademik');

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (! empty($filters['status_kuisioner'])) {
            $query->where('status_kuisioner', $filters['status_kuisioner']);
        }

        $data = $query->get()->map(fn (TahunAkademik $ta) => [
            'code' => $ta->toCode(),
            'tahun_akademik' => $ta->tahun_akademik,
            'semester' => $ta->semester,
            'status' => $ta->status,
            'status_kuisioner' => $ta->status_kuisioner,
            'kuisioner_aktif' => $ta->isKuisionerActive(),
        ])->values();

        return ApiResponse::success($data, 'Daftar status kuisioner per tahun akademik berhasil diambil.');
    }

    public function togglePeriode(TahunAkademik $ta, ?string $statusKuisioner = null): JsonResponse
    {
        $next = $statusKuisioner ?? ($ta->status_kuisioner === 'A' ? 'N' : 'A');

        if ($next === 'A' && $ta->status !== 'A') {
            return ApiResponse::error(
                'Tidak dapat mengaktifkan kuisioner karena Tahun Akademik tersebut berstatus Nonaktif (N).',
                422
            );
        }

        $ta->update(['status_kuisioner' => $next]);
        $ta->refresh();

        $statusLabel = $ta->status_kuisioner === 'A' ? 'diaktifkan (A)' : 'dinonaktifkan (N)';

        return ApiResponse::success([
            'code' => $ta->toCode(),
            'tahun_akademik' => $ta->tahun_akademik,
            'semester' => $ta->semester,
            'status' => $ta->status,
            'status_kuisioner' => $ta->status_kuisioner,
            'kuisioner_aktif' => $ta->isKuisionerActive(),
        ], "Status kuisioner tahun akademik berhasil {$statusLabel}.");
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STAFF: KATEGORI
    // ─────────────────────────────────────────────────────────────────────────

    public function listKategori(array $filters = []): JsonResponse
    {
        $query = KuisionerKategori::query()
            ->with([
                'tahunAkademik:kode_tahun_akademik,tahun_akademik,semester,status,status_kuisioner',
                'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
            ])
            ->withCount([
                'pertanyaan',
                'pertanyaan as pertanyaan_aktif_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('urutan')
            ->orderBy('kode_kategori');

        if (isset($filters['is_active'])) {
            $query->where('is_active', (bool) $filters['is_active']);
        }

        if (! empty($filters['kode_tahun_akademik'])) {
            $query->where('kode_tahun_akademik', (int) $filters['kode_tahun_akademik']);
        }

        $data = $query->get()->map(fn (KuisionerKategori $kat) => $this->formatKategori($kat))->values();

        return ApiResponse::success($data, 'Daftar kategori kuisioner berhasil diambil.');
    }

    public function storeKategori(array $data): JsonResponse
    {
        $matakuliahIds = $this->resolveMatakuliahIds($data['matakuliah_codes'] ?? []);
        if ($matakuliahIds === null) {
            return ApiResponse::validation(['matakuliah_codes' => ['Salah satu code matakuliah tidak valid.']]);
        }

        $tipeTarget = $data['tipe_target'];
        $scope = $data['scope_matakuliah'] ?? ($tipeTarget === 'umum' ? 'none' : 'semua_krs');

        if ($validationError = $this->validateKategoriRules($tipeTarget, $scope, $matakuliahIds)) {
            return $validationError;
        }

        $kategori = DB::transaction(function () use ($data, $tipeTarget, $scope, $matakuliahIds) {
            $kategori = KuisionerKategori::create([
                'nama_kategori' => $data['nama_kategori'],
                'deskripsi' => $data['deskripsi'] ?? null,
                'kode_tahun_akademik' => $data['kode_tahun_akademik'] ?? null,
                'tipe_target' => $tipeTarget,
                'scope_matakuliah' => $scope,
                'is_active' => $data['is_active'] ?? true,
                'is_wajib' => $data['is_wajib'] ?? true,
                'urutan' => $data['urutan'] ?? 1,
            ]);

            if ($scope === 'matakuliah_tertentu' && ! empty($matakuliahIds)) {
                $kategori->matakuliah()->sync($matakuliahIds);
            }

            return $kategori;
        });

        $kategori->load([
            'tahunAkademik:kode_tahun_akademik,tahun_akademik,semester,status,status_kuisioner',
            'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
        ])->loadCount(['pertanyaan', 'pertanyaan as pertanyaan_aktif_count' => fn ($q) => $q->where('is_active', true)]);

        return ApiResponse::success($this->formatKategori($kategori), 'Kategori kuisioner berhasil dibuat.', 201);
    }

    public function updateKategori(KuisionerKategori $kategori, array $data): JsonResponse
    {
        $matakuliahIds = $this->resolveMatakuliahIds($data['matakuliah_codes'] ?? []);
        if ($matakuliahIds === null) {
            return ApiResponse::validation(['matakuliah_codes' => ['Salah satu code matakuliah tidak valid.']]);
        }

        $tipeTarget = $data['tipe_target'] ?? $kategori->tipe_target;
        $scope = $data['scope_matakuliah'] ?? match (true) {
            $tipeTarget === 'umum' && array_key_exists('tipe_target', $data) => 'none',
            $tipeTarget !== 'umum' && $kategori->scope_matakuliah === 'none' => 'semua_krs',
            default => $kategori->scope_matakuliah,
        };

        $effectiveMkIds = array_key_exists('matakuliah_codes', $data)
            ? $matakuliahIds
            : $kategori->matakuliah()->pluck('matakuliah.id_matakuliah')->map(fn ($id) => (int) $id)->all();

        if ($validationError = $this->validateKategoriRules($tipeTarget, $scope, $effectiveMkIds)) {
            return $validationError;
        }

        DB::transaction(function () use ($kategori, $data, $tipeTarget, $scope, $matakuliahIds) {
            $kategori->update([
                'nama_kategori' => $data['nama_kategori'] ?? $kategori->nama_kategori,
                'deskripsi' => array_key_exists('deskripsi', $data) ? $data['deskripsi'] : $kategori->deskripsi,
                'kode_tahun_akademik' => array_key_exists('kode_tahun_akademik', $data)
                    ? $data['kode_tahun_akademik']
                    : $kategori->kode_tahun_akademik,
                'tipe_target' => $tipeTarget,
                'scope_matakuliah' => $scope,
                'is_active' => $data['is_active'] ?? $kategori->is_active,
                'is_wajib' => $data['is_wajib'] ?? $kategori->is_wajib,
                'urutan' => $data['urutan'] ?? $kategori->urutan,
            ]);

            if ($scope === 'matakuliah_tertentu') {
                if (array_key_exists('matakuliah_codes', $data)) {
                    $kategori->matakuliah()->sync($matakuliahIds);
                }
            } else {
                $kategori->matakuliah()->detach();
            }
        });

        $kategori->refresh()
            ->load([
                'tahunAkademik:kode_tahun_akademik,tahun_akademik,semester,status,status_kuisioner',
                'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
            ])
            ->loadCount(['pertanyaan', 'pertanyaan as pertanyaan_aktif_count' => fn ($q) => $q->where('is_active', true)]);

        return ApiResponse::success($this->formatKategori($kategori), 'Kategori kuisioner berhasil diperbarui.');
    }

    public function toggleKategori(KuisionerKategori $kategori, ?bool $isActive = null): JsonResponse
    {
        $kategori->update([
            'is_active' => $isActive ?? ! $kategori->is_active,
        ]);

        $kategori->load([
            'tahunAkademik:kode_tahun_akademik,tahun_akademik,semester,status,status_kuisioner',
            'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
        ])->loadCount(['pertanyaan', 'pertanyaan as pertanyaan_aktif_count' => fn ($q) => $q->where('is_active', true)]);

        $statusLabel = $kategori->is_active ? 'diaktifkan (ON)' : 'dinonaktifkan (OFF)';

        return ApiResponse::success($this->formatKategori($kategori), "Kategori kuisioner berhasil {$statusLabel}.");
    }

    public function deleteKategori(KuisionerKategori $kategori): JsonResponse
    {
        if ($kategori->pengisian()->exists()) {
            return ApiResponse::error(
                'Kategori kuisioner sudah memiliki data pengisian mahasiswa dan tidak dapat dihapus. Gunakan toggle OFF untuk menonaktifkannya.',
                422
            );
        }

        $kategori->delete();

        return ApiResponse::success(null, 'Kategori kuisioner berhasil dihapus.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STAFF: PERTANYAAN
    // ─────────────────────────────────────────────────────────────────────────

    public function listPertanyaan(KuisionerKategori $kategori): JsonResponse
    {
        $pertanyaan = $kategori->pertanyaan()->get()->map(fn (KuisionerPertanyaan $p) => $this->formatPertanyaan($p))->values();

        return ApiResponse::success([
            'code_kategori' => $kategori->toCode(),
            'nama_kategori' => $kategori->nama_kategori,
            'skala_min' => 1,
            'skala_max' => 5,
            'pertanyaan' => $pertanyaan,
        ], 'Daftar pertanyaan kuisioner berhasil diambil.');
    }

    public function storePertanyaan(KuisionerKategori $kategori, array $data): JsonResponse
    {
        $pertanyaan = KuisionerPertanyaan::create([
            'kode_kategori' => $kategori->kode_kategori,
            'pertanyaan' => $data['pertanyaan'],
            'is_wajib' => $data['is_wajib'] ?? true,
            'is_active' => $data['is_active'] ?? true,
            'urutan' => $data['urutan'] ?? (($kategori->pertanyaan()->max('urutan') ?? 0) + 1),
        ]);

        return ApiResponse::success($this->formatPertanyaan($pertanyaan), 'Pertanyaan kuisioner berhasil ditambahkan.', 201);
    }

    public function updatePertanyaan(KuisionerPertanyaan $pertanyaan, array $data): JsonResponse
    {
        $pertanyaan->update([
            'pertanyaan' => $data['pertanyaan'] ?? $pertanyaan->pertanyaan,
            'is_wajib' => $data['is_wajib'] ?? $pertanyaan->is_wajib,
            'is_active' => $data['is_active'] ?? $pertanyaan->is_active,
            'urutan' => $data['urutan'] ?? $pertanyaan->urutan,
        ]);

        return ApiResponse::success($this->formatPertanyaan($pertanyaan->refresh()), 'Pertanyaan kuisioner berhasil diperbarui.');
    }

    public function togglePertanyaan(KuisionerPertanyaan $pertanyaan, ?bool $isActive = null): JsonResponse
    {
        $pertanyaan->update([
            'is_active' => $isActive ?? ! $pertanyaan->is_active,
        ]);

        $statusLabel = $pertanyaan->is_active ? 'diaktifkan (ON)' : 'dinonaktifkan (OFF)';

        return ApiResponse::success($this->formatPertanyaan($pertanyaan), "Pertanyaan kuisioner berhasil {$statusLabel}.");
    }

    public function deletePertanyaan(KuisionerPertanyaan $pertanyaan): JsonResponse
    {
        if ($pertanyaan->jawaban()->exists()) {
            return ApiResponse::error(
                'Pertanyaan kuisioner sudah memiliki data jawaban mahasiswa dan tidak dapat dihapus. Gunakan toggle OFF untuk menonaktifkannya.',
                422
            );
        }

        $pertanyaan->delete();

        return ApiResponse::success(null, 'Pertanyaan kuisioner berhasil dihapus.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STAFF: REKAP HASIL
    // ─────────────────────────────────────────────────────────────────────────

    public function rekap(array $filters = []): JsonResponse
    {
        $ta = ! empty($filters['kode_tahun_akademik'])
            ? TahunAkademik::find($filters['kode_tahun_akademik'])
            : TahunAkademik::active()->orderByDesc('kode_tahun_akademik')->first();

        if (! $ta) {
            return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
        }

        $kategoriQuery = KuisionerKategori::query()
            ->with('pertanyaan')
            ->where(function ($q) use ($ta) {
                $q->whereNull('kode_tahun_akademik')
                    ->orWhere('kode_tahun_akademik', $ta->kode_tahun_akademik);
            })
            ->orderBy('urutan')
            ->orderBy('kode_kategori');

        if (! empty($filters['kode_kategori'])) {
            $kategoriQuery->where('kode_kategori', $filters['kode_kategori']);
        } elseif (! empty($filters['kode_dosen'])) {
            $kategoriQuery->where('tipe_target', 'dosen');
        }

        $kategoris = $kategoriQuery->get();
        $kategoriIds = $kategoris->pluck('kode_kategori')->all();

        $pengisianCounts = collect();
        $jawabanStatsByKategori = collect();

        if (! empty($kategoriIds)) {
            $pengisianBase = KuisionerPengisian::query()
                ->whereIn('kode_kategori', $kategoriIds)
                ->where('kode_tahun_akademik', $ta->kode_tahun_akademik);

            if (! empty($filters['kode_dosen'])) {
                $pengisianBase->where('kode_dosen', $filters['kode_dosen']);
            }

            $pengisianCounts = (clone $pengisianBase)
                ->selectRaw('kode_kategori, COUNT(*) as total_pengisian')
                ->groupBy('kode_kategori')
                ->pluck('total_pengisian', 'kode_kategori');

            $jawabanQuery = KuisionerJawaban::query()
                ->join('kuisioner_pengisian', 'kuisioner_jawaban.kode_pengisian', '=', 'kuisioner_pengisian.kode_pengisian')
                ->whereIn('kuisioner_pengisian.kode_kategori', $kategoriIds)
                ->where('kuisioner_pengisian.kode_tahun_akademik', $ta->kode_tahun_akademik);

            if (! empty($filters['kode_dosen'])) {
                $jawabanQuery->where('kuisioner_pengisian.kode_dosen', $filters['kode_dosen']);
            }

            $jawabanStatsByKategori = $jawabanQuery
                ->selectRaw('kuisioner_pengisian.kode_kategori, kuisioner_jawaban.kode_pertanyaan, COUNT(*) as total_jawaban, SUM(kuisioner_jawaban.nilai) as total_nilai, AVG(kuisioner_jawaban.nilai) as rata_rata')
                ->groupBy('kuisioner_pengisian.kode_kategori', 'kuisioner_jawaban.kode_pertanyaan')
                ->get()
                ->groupBy('kode_kategori')
                ->map(fn (Collection $rows) => $rows->keyBy('kode_pertanyaan'));
        }

        $rekap = $kategoris->map(function (KuisionerKategori $kat) use ($pengisianCounts, $jawabanStatsByKategori) {
            $statsByPertanyaan = $jawabanStatsByKategori->get($kat->kode_kategori, collect());
            $totalNilaiKategori = 0;
            $totalJawabanKategori = 0;

            $pertanyaanRekap = $kat->pertanyaan->map(function (KuisionerPertanyaan $p) use ($statsByPertanyaan, &$totalNilaiKategori, &$totalJawabanKategori) {
                $stat = $statsByPertanyaan->get($p->kode_pertanyaan);
                $count = (int) ($stat?->total_jawaban ?? 0);
                $sum = (float) ($stat?->total_nilai ?? 0);

                $totalJawabanKategori += $count;
                $totalNilaiKategori += $sum;

                return [
                    'code' => $p->toCode(),
                    'pertanyaan' => $p->pertanyaan,
                    'total_jawaban' => $count,
                    'rata_rata_nilai' => $stat ? round((float) $stat->rata_rata, 2) : null,
                ];
            })->values();

            return [
                'code_kategori' => $kat->toCode(),
                'nama_kategori' => $kat->nama_kategori,
                'tipe_target' => $kat->tipe_target,
                'is_active' => $kat->is_active,
                'jumlah_pengisian' => (int) ($pengisianCounts->get($kat->kode_kategori) ?? 0),
                'rata_rata_keseluruhan' => $totalJawabanKategori > 0 ? round($totalNilaiKategori / $totalJawabanKategori, 2) : null,
                'pertanyaan' => $pertanyaanRekap,
            ];
        })->values();

        return ApiResponse::success([
            'tahun_akademik' => [
                'code' => $ta->toCode(),
                'tahun_akademik' => $ta->tahun_akademik,
                'semester' => $ta->semester,
                'status' => $ta->status,
                'status_kuisioner' => $ta->status_kuisioner,
                'kuisioner_aktif' => $ta->isKuisionerActive(),
            ],
            'rekap' => $rekap,
        ], 'Rekap kuisioner berhasil diambil.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // MAHASISWA: RESOLUSI KUISIONER & GATE KHS / PETIKAN NILAI
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Evaluasi kuisioner mahasiswa berdasarkan KRS dan status aktif periode Tahun Akademik.
     */
    public function evaluateForMahasiswa(string $nim, ?int $semester = null, ?Krs $explicitKrs = null): array
    {
        $krs = $explicitKrs ?? $this->resolveKrsMahasiswa($nim, $semester);

        if (! $krs) {
            return [
                'has_krs' => false,
                'kuisioner_aktif' => false,
                'krs' => null,
                'boleh_akses_nilai' => true,
                'total_kuisioner' => 0,
                'total_selesai' => 0,
                'total_wajib' => 0,
                'wajib_belum_diisi' => 0,
                'items' => [],
            ];
        }

        $krs->load('tahunAkademik:kode_tahun_akademik,tahun_akademik,semester,status,status_kuisioner');

        // Rule: kuisioner hanya aktif jika TA aktif ('A') dan status_kuisioner aktif ('A')
        if (! $krs->tahunAkademik || ! $krs->tahunAkademik->isKuisionerActive()) {
            return [
                'has_krs' => true,
                'kuisioner_aktif' => false,
                'krs' => $this->formatKrsSummary($krs),
                'boleh_akses_nilai' => true,
                'total_kuisioner' => 0,
                'total_selesai' => 0,
                'total_wajib' => 0,
                'wajib_belum_diisi' => 0,
                'items' => [],
            ];
        }

        $krs->load([
            'krsDetail' => function ($q) {
                $q->select('krs_detail.kode_krs_detail', 'krs_detail.kode_krs', 'krs_detail.id_matakuliah')
                    ->with([
                        'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
                        'kelasMahasiswa.kelas.mengajar.dosen:kode_dosen,nama_dosen',
                    ]);
            },
        ]);

        $kelasIds = $krs->krsDetail
            ->pluck('kelasMahasiswa.kelas_id')
            ->filter()
            ->unique()
            ->values();

        $groupDosensByKelas = $kelasIds->isNotEmpty()
            ? KelasGroup::whereIn('kelas_id', $kelasIds)
                ->whereNotNull('kode_dosen')
                ->whereHas('groupMahasiswa', fn ($q) => $q->where('nim', $nim))
                ->with('dosen:kode_dosen,nama_dosen')
                ->get()
                ->groupBy('kelas_id')
            : collect();

        $kategoris = KuisionerKategori::where('is_active', true)
            ->where(function ($q) use ($krs) {
                $q->whereNull('kode_tahun_akademik')
                    ->orWhere('kode_tahun_akademik', $krs->kode_tahun_akademik);
            })
            ->whereHas('pertanyaan', fn ($q) => $q->where('is_active', true))
            ->with([
                'matakuliah:id_matakuliah,kode_matakuliah,nama_matakuliah',
            ])
            ->withCount([
                'pertanyaan as pertanyaan_aktif_count' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('urutan')
            ->orderBy('kode_kategori')
            ->get();

        $existingPengisian = KuisionerPengisian::where('nim', $nim)
            ->where('kode_tahun_akademik', $krs->kode_tahun_akademik)
            ->get();

        $items = [];
        foreach ($kategoris as $kat) {
            $katTargets = $this->buildTargetsForKategori($kat, $krs->krsDetail, $existingPengisian, $groupDosensByKelas);
            foreach ($katTargets as $target) {
                $items[] = $target;
            }
        }

        $totalKuisioner = count($items);
        $totalSelesai = collect($items)->where('sudah_diisi', true)->count();
        $totalWajib = collect($items)->where('is_wajib', true)->count();
        $wajibBelumDiisi = collect($items)->where('is_wajib', true)->where('sudah_diisi', false)->count();

        return [
            'has_krs' => true,
            'kuisioner_aktif' => true,
            'krs' => $this->formatKrsSummary($krs),
            'boleh_akses_nilai' => $wajibBelumDiisi === 0,
            'total_kuisioner' => $totalKuisioner,
            'total_selesai' => $totalSelesai,
            'total_wajib' => $totalWajib,
            'wajib_belum_diisi' => $wajibBelumDiisi,
            'items' => $items,
        ];
    }

    /**
     * Cek gate akses KHS atau Petikan Nilai untuk mahasiswa.
     * Mengembalikan null jika boleh akses, atau JsonResponse (403) jika diblokir.
     */
    public function checkAksesNilaiResponse(string $nim, ?int $semester = null): ?JsonResponse
    {
        $eval = $this->evaluateForMahasiswa($nim, $semester);

        if ($eval['boleh_akses_nilai']) {
            return null;
        }

        $belumDiisi = collect($eval['items'])
            ->where('is_wajib', true)
            ->where('sudah_diisi', false)
            ->map(fn ($item) => $this->stripInternalTargetKeys($item))
            ->values();

        return ApiResponse::error(
            'Anda wajib mengisi seluruh kuisioner wajib pada semester ini sebelum melihat KHS atau Petikan Nilai.',
            403,
            [
                'code' => 'KUISIONER_BELUM_LENGKAP',
                'wajib_belum_diisi' => $eval['wajib_belum_diisi'],
                'krs' => $eval['krs'],
                'kuisioner_belum_diisi' => $belumDiisi,
            ]
        );
    }

    public function getDaftarUntukMahasiswa(string $nim, ?int $semester = null): JsonResponse
    {
        $eval = $this->evaluateForMahasiswa($nim, $semester);

        // Hanya tampilkan target yang belum diisi pada TA & matakuliah yang diambil (tampil sekali sampai selesai)
        $eval['items'] = collect($eval['items'])
            ->where('sudah_diisi', false)
            ->map(fn ($item) => $this->stripInternalTargetKeys($item))
            ->values()
            ->all();

        $message = match (true) {
            ! $eval['has_krs'] => 'Mahasiswa belum melakukan KRS pada periode ini sehingga tidak ada kuisioner.',
            ! $eval['kuisioner_aktif'] => 'Kuisioner pada tahun akademik ini sedang nonaktif.',
            default => 'Daftar kuisioner mahasiswa berhasil diambil.',
        };

        return ApiResponse::success($eval, $message);
    }

    public function getDetailPertanyaanMahasiswa(
        string $nim,
        KuisionerKategori $kategori,
        ?int $semester = null,
        ?int $krsDetailId = null,
        ?int $dosenId = null
    ): JsonResponse {
        if (! $kategori->is_active) {
            return ApiResponse::notFound('Kategori kuisioner tidak aktif.');
        }

        $eval = $this->evaluateForMahasiswa($nim, $semester);
        if (! $eval['has_krs']) {
            return ApiResponse::error('Mahasiswa belum memiliki KRS pada periode ini.', 422);
        }

        if (! $eval['kuisioner_aktif']) {
            return ApiResponse::error('Kuisioner pada tahun akademik ini sedang nonaktif.', 422);
        }

        $matchingTargets = collect($eval['items'])->filter(function ($item) use ($kategori, $krsDetailId, $dosenId) {
            if ((int) ($item['_raw_kode_kategori'] ?? 0) !== (int) $kategori->kode_kategori) {
                return false;
            }
            if ($krsDetailId !== null && ($item['_raw_kode_krs_detail'] ?? null) !== $krsDetailId) {
                return false;
            }
            if ($dosenId !== null && ($item['_raw_kode_dosen'] ?? null) !== $dosenId) {
                return false;
            }

            return true;
        });

        if ($matchingTargets->isEmpty()) {
            return ApiResponse::error('Kategori kuisioner tidak berlaku untuk KRS atau matakuliah yang Anda ambil.', 422);
        }

        if ($matchingTargets->every(fn ($item) => (bool) ($item['sudah_diisi'] ?? false))) {
            return ApiResponse::error('Kuisioner ini sudah Anda isi pada tahun akademik ini.', 422);
        }

        $pertanyaan = $kategori->pertanyaan()
            ->where('is_active', true)
            ->get()
            ->map(fn (KuisionerPertanyaan $p) => $this->formatPertanyaan($p))
            ->values();

        if ($pertanyaan->isEmpty()) {
            return ApiResponse::notFound('Belum ada pertanyaan aktif pada kategori ini.');
        }

        return ApiResponse::success([
            'code_kategori' => $kategori->toCode(),
            'nama_kategori' => $kategori->nama_kategori,
            'deskripsi' => $kategori->deskripsi,
            'tipe_target' => $kategori->tipe_target,
            'is_wajib' => $kategori->is_wajib,
            'skala_min' => 1,
            'skala_max' => 5,
            'pertanyaan' => $pertanyaan,
        ], 'Detail pertanyaan kuisioner berhasil diambil.');
    }

    public function submitMahasiswa(string $nim, array $data): JsonResponse
    {
        $kategori = KuisionerKategori::findByCode($data['code_kategori']);
        if (! $kategori || ! $kategori->is_active) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan atau sedang nonaktif.');
        }

        $semester = isset($data['semester']) ? (int) $data['semester'] : null;
        $krs = ! empty($data['code_krs'])
            ? Krs::where('nim', $nim)->where('kode_krs', Krs::findByCode($data['code_krs'])?->kode_krs)->first()
            : $this->resolveKrsMahasiswa($nim, $semester);

        if (! $krs) {
            return ApiResponse::error('Mahasiswa belum memiliki KRS pada periode ini sehingga tidak dapat mengisi kuisioner.', 422);
        }

        $krsDetailId = null;
        $dosenId = null;

        if (! empty($data['code_krs_detail'])) {
            $krsDetail = KrsDetail::findByCode($data['code_krs_detail']);
            if (! $krsDetail || (int) $krsDetail->kode_krs !== (int) $krs->kode_krs) {
                return ApiResponse::validation(['code_krs_detail' => ['Detail KRS tidak valid untuk mahasiswa ini.']]);
            }
            $krsDetailId = (int) $krsDetail->kode_krs_detail;
        }

        if (! empty($data['code_dosen'])) {
            $dosen = Dosen::findByCode($data['code_dosen']);
            if (! $dosen) {
                return ApiResponse::validation(['code_dosen' => ['Data dosen tidak valid.']]);
            }
            $dosenId = (int) $dosen->kode_dosen;
        }

        $eval = $this->evaluateForMahasiswa($nim, (int) $krs->semester, $krs);
        if (! $eval['kuisioner_aktif']) {
            return ApiResponse::error('Kuisioner pada tahun akademik ini sedang nonaktif.', 422);
        }

        $matchedTarget = collect($eval['items'])->first(function ($item) use ($kategori, $krsDetailId, $dosenId) {
            return (int) ($item['_raw_kode_kategori'] ?? 0) === (int) $kategori->kode_kategori
                && ($item['_raw_kode_krs_detail'] ?? null) === $krsDetailId
                && ($item['_raw_kode_dosen'] ?? null) === $dosenId;
        });

        if (! $matchedTarget) {
            return ApiResponse::error('Target kuisioner tidak berlaku untuk KRS atau matakuliah yang Anda ambil.', 422);
        }

        if ($matchedTarget['sudah_diisi']) {
            return ApiResponse::error('Kuisioner untuk target ini sudah pernah Anda isi.', 422);
        }

        $activePertanyaan = $kategori->pertanyaan()->where('is_active', true)->get();
        if ($activePertanyaan->isEmpty()) {
            return ApiResponse::error('Kategori kuisioner ini belum memiliki pertanyaan aktif.', 422);
        }

        $pertanyaanByCode = $activePertanyaan->keyBy(fn (KuisionerPertanyaan $p) => $p->toCode());
        $jawabanMap = [];

        foreach ($data['jawaban'] as $row) {
            $p = $pertanyaanByCode->get($row['code_pertanyaan'])
                ?? $activePertanyaan->firstWhere('kode_pertanyaan', KuisionerPertanyaan::findByCode($row['code_pertanyaan'])?->kode_pertanyaan);

            if (! $p) {
                return ApiResponse::validation([
                    'jawaban' => ['Terdapat pertanyaan yang tidak termasuk dalam kategori kuisioner ini.'],
                ]);
            }

            $jawabanMap[$p->kode_pertanyaan] = (int) $row['nilai'];
        }

        foreach ($activePertanyaan as $p) {
            if ($p->is_wajib && ! array_key_exists($p->kode_pertanyaan, $jawabanMap)) {
                return ApiResponse::validation([
                    'jawaban' => ['Seluruh pertanyaan wajib harus diisi dengan nilai 1 sampai 5.'],
                ]);
            }
        }

        $targetKey = (string) $matchedTarget['_target_key'];

        try {
            $pengisian = DB::transaction(function () use ($kategori, $nim, $krs, $krsDetailId, $dosenId, $targetKey, $data, $jawabanMap) {
                $pengisian = KuisionerPengisian::create([
                    'kode_kategori' => $kategori->kode_kategori,
                    'nim' => $nim,
                    'kode_tahun_akademik' => $krs->kode_tahun_akademik,
                    'kode_krs_detail' => $krsDetailId,
                    'kode_dosen' => $dosenId,
                    'target_key' => $targetKey,
                    'komentar' => $data['komentar'] ?? null,
                    'submitted_at' => now(),
                ]);

                foreach ($jawabanMap as $kodePertanyaan => $nilai) {
                    KuisionerJawaban::create([
                        'kode_pengisian' => $pengisian->kode_pengisian,
                        'kode_pertanyaan' => $kodePertanyaan,
                        'nilai' => $nilai,
                    ]);
                }

                return $pengisian;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiResponse::error('Kuisioner untuk target ini sudah pernah Anda isi.', 422);
        }

        return ApiResponse::success([
            'code_pengisian' => $pengisian->toCode(),
            'code_kategori' => $kategori->toCode(),
            'nama_kategori' => $kategori->nama_kategori,
            'jumlah_jawaban' => count($jawabanMap),
            'submitted_at' => $pengisian->submitted_at,
        ], 'Jawaban kuisioner berhasil disimpan.', 201);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INTERNAL HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function validateKategoriRules(string $tipeTarget, string $scope, array $matakuliahIds): ?JsonResponse
    {
        if ($tipeTarget === 'umum' && $scope !== 'none') {
            return ApiResponse::validation([
                'scope_matakuliah' => ['Kategori bertipe umum harus menggunakan scope_matakuliah none.'],
            ]);
        }

        if (in_array($tipeTarget, ['dosen', 'matakuliah'], true) && $scope === 'none') {
            return ApiResponse::validation([
                'scope_matakuliah' => ['Kategori bertipe dosen atau matakuliah tidak boleh menggunakan scope_matakuliah none.'],
            ]);
        }

        if ($scope === 'matakuliah_tertentu' && empty($matakuliahIds)) {
            return ApiResponse::validation([
                'matakuliah_codes' => ['Minimal satu matakuliah wajib dipilih untuk scope matakuliah_tertentu.'],
            ]);
        }

        return null;
    }

    private function resolveKrsMahasiswa(string $nim, ?int $semester = null): ?Krs
    {
        if ($semester !== null) {
            return Krs::where('nim', $nim)
                ->where('semester', $semester)
                ->orderByDesc('kode_tahun_akademik')
                ->first();
        }

        $activeTaIds = TahunAkademik::active()
            ->orderByDesc('kode_tahun_akademik')
            ->pluck('kode_tahun_akademik');

        if ($activeTaIds->isNotEmpty()) {
            $krsActiveTa = Krs::where('nim', $nim)
                ->whereIn('kode_tahun_akademik', $activeTaIds)
                ->orderByDesc('kode_tahun_akademik')
                ->first();

            if ($krsActiveTa) {
                return $krsActiveTa;
            }
        }

        return Krs::where('nim', $nim)
            ->orderBy('semester', 'desc')
            ->orderByDesc('kode_tahun_akademik')
            ->first();
    }

    private function buildTargetsForKategori(
        KuisionerKategori $kat,
        Collection $krsDetails,
        Collection $existingPengisian,
        Collection $groupDosensByKelas
    ): array {
        $pertanyaanCount = (int) ($kat->pertanyaan_aktif_count ?? $kat->pertanyaan->count());

        if ($kat->tipe_target === 'umum') {
            $targetKey = 'umum';
            $done = $this->findMatchingPengisian($existingPengisian, $kat->kode_kategori, $targetKey, null, null);

            return [[
                'code_kategori' => $kat->toCode(),
                'nama_kategori' => $kat->nama_kategori,
                'deskripsi' => $kat->deskripsi,
                'tipe_target' => $kat->tipe_target,
                'is_wajib' => $kat->is_wajib,
                'jumlah_pertanyaan' => $pertanyaanCount,
                'code_krs_detail' => null,
                'code_matakuliah' => null,
                'nama_matakuliah' => null,
                'code_dosen' => null,
                'nama_dosen' => null,
                'sudah_diisi' => (bool) $done,
                'submitted_at' => $done?->submitted_at,
                '_raw_kode_kategori' => (int) $kat->kode_kategori,
                '_raw_kode_krs_detail' => null,
                '_raw_kode_dosen' => null,
                '_target_key' => $targetKey,
            ]];
        }

        $requiredMkIds = $kat->matakuliah->pluck('id_matakuliah')->map(fn ($id) => (int) $id)->all();

        $matchingDetails = $krsDetails->filter(function (KrsDetail $detail) use ($kat, $requiredMkIds) {
            if ($kat->scope_matakuliah === 'matakuliah_tertentu') {
                return in_array((int) $detail->id_matakuliah, $requiredMkIds, true);
            }

            return true;
        });

        if ($matchingDetails->isEmpty()) {
            return [];
        }

        $targets = [];

        foreach ($matchingDetails as $detail) {
            if ($kat->tipe_target === 'matakuliah') {
                $targetKey = "mk:{$detail->kode_krs_detail}";
                $done = $this->findMatchingPengisian(
                    $existingPengisian,
                    $kat->kode_kategori,
                    $targetKey,
                    (int) $detail->kode_krs_detail,
                    null
                );

                $targets[] = [
                    'code_kategori' => $kat->toCode(),
                    'nama_kategori' => $kat->nama_kategori,
                    'deskripsi' => $kat->deskripsi,
                    'tipe_target' => $kat->tipe_target,
                    'is_wajib' => $kat->is_wajib,
                    'jumlah_pertanyaan' => $pertanyaanCount,
                    'code_krs_detail' => $detail->toCode(),
                    'code_matakuliah' => $detail->matakuliah?->toCode(),
                    'nama_matakuliah' => $detail->matakuliah?->nama_matakuliah,
                    'code_dosen' => null,
                    'nama_dosen' => null,
                    'sudah_diisi' => (bool) $done,
                    'submitted_at' => $done?->submitted_at,
                    '_raw_kode_kategori' => (int) $kat->kode_kategori,
                    '_raw_kode_krs_detail' => (int) $detail->kode_krs_detail,
                    '_raw_kode_dosen' => null,
                    '_target_key' => $targetKey,
                ];

                continue;
            }

            // tipe_target === 'dosen': gabungkan dosen pengajar kelas (mengajar) + dosen kelompok (kelas_groups)
            $kelasId = $detail->kelasMahasiswa?->kelas_id;
            $mengajarDosens = $detail->kelasMahasiswa?->kelas?->mengajar?->pluck('dosen') ?? collect();
            $groupDosens = $kelasId
                ? ($groupDosensByKelas->get($kelasId)?->pluck('dosen') ?? collect())
                : collect();

            $dosens = $mengajarDosens
                ->concat($groupDosens)
                ->filter()
                ->unique('kode_dosen');

            foreach ($dosens as $dosen) {
                $targetKey = "dosen:{$detail->kode_krs_detail}:{$dosen->kode_dosen}";
                $done = $this->findMatchingPengisian(
                    $existingPengisian,
                    $kat->kode_kategori,
                    $targetKey,
                    (int) $detail->kode_krs_detail,
                    (int) $dosen->kode_dosen
                );

                $targets[] = [
                    'code_kategori' => $kat->toCode(),
                    'nama_kategori' => $kat->nama_kategori,
                    'deskripsi' => $kat->deskripsi,
                    'tipe_target' => $kat->tipe_target,
                    'is_wajib' => $kat->is_wajib,
                    'jumlah_pertanyaan' => $pertanyaanCount,
                    'code_krs_detail' => $detail->toCode(),
                    'code_matakuliah' => $detail->matakuliah?->toCode(),
                    'nama_matakuliah' => $detail->matakuliah?->nama_matakuliah,
                    'code_dosen' => $dosen->toCode(),
                    'nama_dosen' => $dosen->nama_dosen,
                    'sudah_diisi' => (bool) $done,
                    'submitted_at' => $done?->submitted_at,
                    '_raw_kode_kategori' => (int) $kat->kode_kategori,
                    '_raw_kode_krs_detail' => (int) $detail->kode_krs_detail,
                    '_raw_kode_dosen' => (int) $dosen->kode_dosen,
                    '_target_key' => $targetKey,
                ];
            }
        }

        return $targets;
    }

    private function findMatchingPengisian(
        Collection $existingPengisian,
        int $kodeKategori,
        string $targetKey,
        ?int $kodeKrsDetail,
        ?int $kodeDosen
    ): ?KuisionerPengisian {
        return $existingPengisian->first(function (KuisionerPengisian $p) use ($kodeKategori, $targetKey, $kodeKrsDetail, $kodeDosen) {
            if ((int) $p->kode_kategori !== $kodeKategori) {
                return false;
            }

            if ($p->target_key === $targetKey) {
                return true;
            }

            return ($p->kode_krs_detail !== null ? (int) $p->kode_krs_detail : null) === $kodeKrsDetail
                && ($p->kode_dosen !== null ? (int) $p->kode_dosen : null) === $kodeDosen;
        });
    }

    private function formatKrsSummary(Krs $krs): array
    {
        return [
            'code_krs' => $krs->toCode(),
            'semester' => (int) $krs->semester,
            'kode_tahun_akademik' => $krs->kode_tahun_akademik,
            'tahun_akademik' => $krs->tahunAkademik?->tahun_akademik,
            'semester_ta' => $krs->tahunAkademik?->semester,
            'status_ta' => $krs->tahunAkademik?->status,
            'status_kuisioner' => $krs->tahunAkademik?->status_kuisioner,
        ];
    }

    private function stripInternalTargetKeys(array $item): array
    {
        return collect($item)
            ->except(['_raw_kode_kategori', '_raw_kode_krs_detail', '_raw_kode_dosen', '_target_key'])
            ->all();
    }

    private function resolveMatakuliahIds(array $codes): ?array
    {
        $ids = [];
        foreach ($codes as $code) {
            $mk = Matakuliah::findByCode((string) $code);
            if (! $mk) {
                return null;
            }
            $ids[] = $mk->id_matakuliah;
        }

        return array_values(array_unique($ids));
    }

    private function formatKategori(KuisionerKategori $kat): array
    {
        return [
            'code' => $kat->toCode(),
            'nama_kategori' => $kat->nama_kategori,
            'deskripsi' => $kat->deskripsi,
            'code_tahun_akademik' => $kat->tahunAkademik?->toCode(),
            'tahun_akademik' => $kat->tahunAkademik ? [
                'tahun_akademik' => $kat->tahunAkademik->tahun_akademik,
                'semester' => $kat->tahunAkademik->semester,
                'status' => $kat->tahunAkademik->status,
                'status_kuisioner' => $kat->tahunAkademik->status_kuisioner,
                'kuisioner_aktif' => $kat->tahunAkademik->isKuisionerActive(),
            ] : null,
            'tipe_target' => $kat->tipe_target,
            'scope_matakuliah' => $kat->scope_matakuliah,
            'is_active' => $kat->is_active,
            'is_wajib' => $kat->is_wajib,
            'urutan' => $kat->urutan,
            'jumlah_pertanyaan' => $kat->pertanyaan_count ?? 0,
            'jumlah_pertanyaan_aktif' => $kat->pertanyaan_aktif_count ?? 0,
            'matakuliah' => $kat->relationLoaded('matakuliah')
                ? $kat->matakuliah->map(fn (Matakuliah $mk) => [
                    'code' => $mk->toCode(),
                    'kode_matakuliah' => $mk->kode_matakuliah,
                    'nama_matakuliah' => $mk->nama_matakuliah,
                ])->values()
                : [],
        ];
    }

    private function formatPertanyaan(KuisionerPertanyaan $p): array
    {
        return [
            'code' => $p->toCode(),
            'pertanyaan' => $p->pertanyaan,
            'is_wajib' => $p->is_wajib,
            'is_active' => $p->is_active,
            'urutan' => $p->urutan,
            'skala_min' => 1,
            'skala_max' => 5,
        ];
    }
}
