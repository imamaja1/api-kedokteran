<?php

namespace App\Http\Controllers\Api_Staff;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Dosen;
use App\Models\KuisionerKategori;
use App\Models\KuisionerPertanyaan;
use App\Models\TahunAkademik;
use App\Service\ServiceKuisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KuisionerController extends Controller
{
    public function __construct(
        private readonly ServiceKuisioner $service,
    ) {}

    // ─── PERIODE TAHUN AKADEMIK ──────────────────────────────────────────────

    public function indexPeriode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'in:A,N'],
            'status_kuisioner' => ['nullable', 'in:A,N'],
        ]);

        return $this->service->listPeriode($validated);
    }

    public function togglePeriode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_tahun_akademik' => ['nullable', 'string'],
            'status_kuisioner' => ['nullable', 'in:A,N'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $ta = ! empty($validated['code_tahun_akademik'])
            ? TahunAkademik::findByCode($validated['code_tahun_akademik'])
            : TahunAkademik::active()->orderByDesc('kode_tahun_akademik')->first();

        if (! $ta) {
            return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
        }

        $targetStatus = $validated['status_kuisioner'] ?? null;
        if ($targetStatus === null && array_key_exists('is_active', $validated)) {
            $targetStatus = $validated['is_active'] ? 'A' : 'N';
        }

        return $this->service->togglePeriode($ta, $targetStatus);
    }

    // ─── KATEGORI ─────────────────────────────────────────────────────────────

    public function indexKategori(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'is_active' => ['nullable', 'boolean'],
            'code_tahun_akademik' => ['nullable', 'string'],
        ]);

        if (! empty($validated['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
            if (! $ta) {
                return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
            }
            $validated['kode_tahun_akademik'] = $ta->kode_tahun_akademik;
        }

        return $this->service->listKategori($validated);
    }

    public function storeKategori(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_kategori' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string'],
            'code_tahun_akademik' => ['nullable', 'string'],
            'tipe_target' => ['required', 'in:umum,dosen,matakuliah'],
            'scope_matakuliah' => ['nullable', 'in:none,semua_krs,matakuliah_tertentu'],
            'is_active' => ['nullable', 'boolean'],
            'is_wajib' => ['nullable', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:1'],
            'matakuliah_codes' => ['nullable', 'array'],
            'matakuliah_codes.*' => ['string'],
        ]);

        if (! empty($validated['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
            if (! $ta) {
                return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
            }
            $validated['kode_tahun_akademik'] = $ta->kode_tahun_akademik;
        }

        return $this->service->storeKategori($validated);
    }

    public function updateKategori(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'nama_kategori' => ['sometimes', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string'],
            'code_tahun_akademik' => ['nullable', 'string'],
            'tipe_target' => ['sometimes', 'in:umum,dosen,matakuliah'],
            'scope_matakuliah' => ['sometimes', 'in:none,semua_krs,matakuliah_tertentu'],
            'is_active' => ['sometimes', 'boolean'],
            'is_wajib' => ['sometimes', 'boolean'],
            'urutan' => ['sometimes', 'integer', 'min:1'],
            'matakuliah_codes' => ['nullable', 'array'],
            'matakuliah_codes.*' => ['string'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        if (array_key_exists('code_tahun_akademik', $validated)) {
            if (! empty($validated['code_tahun_akademik'])) {
                $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
                if (! $ta) {
                    return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
                }
                $validated['kode_tahun_akademik'] = $ta->kode_tahun_akademik;
            } else {
                $validated['kode_tahun_akademik'] = null;
            }
        }

        return $this->service->updateKategori($kategori, $validated);
    }

    public function toggleKategori(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        return $this->service->toggleKategori(
            $kategori,
            array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : null
        );
    }

    public function destroyKategori(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        return $this->service->deleteKategori($kategori);
    }

    // ─── PERTANYAAN ───────────────────────────────────────────────────────────

    public function indexPertanyaan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_kategori' => ['required', 'string'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code_kategori']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        return $this->service->listPertanyaan($kategori);
    }

    public function storePertanyaan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_kategori' => ['required', 'string'],
            'pertanyaan' => ['required', 'string'],
            'is_wajib' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'urutan' => ['nullable', 'integer', 'min:1'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code_kategori']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        return $this->service->storePertanyaan($kategori, $validated);
    }

    public function updatePertanyaan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'pertanyaan' => ['sometimes', 'string'],
            'is_wajib' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'urutan' => ['sometimes', 'integer', 'min:1'],
        ]);

        $pertanyaan = KuisionerPertanyaan::findByCode($validated['code']);
        if (! $pertanyaan) {
            return ApiResponse::notFound('Pertanyaan kuisioner tidak ditemukan.');
        }

        return $this->service->updatePertanyaan($pertanyaan, $validated);
    }

    public function togglePertanyaan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $pertanyaan = KuisionerPertanyaan::findByCode($validated['code']);
        if (! $pertanyaan) {
            return ApiResponse::notFound('Pertanyaan kuisioner tidak ditemukan.');
        }

        return $this->service->togglePertanyaan(
            $pertanyaan,
            array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : null
        );
    }

    public function destroyPertanyaan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $pertanyaan = KuisionerPertanyaan::findByCode($validated['code']);
        if (! $pertanyaan) {
            return ApiResponse::notFound('Pertanyaan kuisioner tidak ditemukan.');
        }

        return $this->service->deletePertanyaan($pertanyaan);
    }

    // ─── REKAP HASIL ──────────────────────────────────────────────────────────

    public function rekap(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_tahun_akademik' => ['nullable', 'string'],
            'code_kategori' => ['nullable', 'string'],
            'code_dosen' => ['nullable', 'string'],
        ]);

        $filters = [];

        if (! empty($validated['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
            if (! $ta) {
                return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
            }
            $filters['kode_tahun_akademik'] = $ta->kode_tahun_akademik;
        }

        if (! empty($validated['code_kategori'])) {
            $kat = KuisionerKategori::findByCode($validated['code_kategori']);
            if (! $kat) {
                return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
            }
            $filters['kode_kategori'] = $kat->kode_kategori;
        }

        if (! empty($validated['code_dosen'])) {
            $dosen = Dosen::findByCode($validated['code_dosen']);
            if (! $dosen) {
                return ApiResponse::notFound('Dosen tidak ditemukan.');
            }
            $filters['kode_dosen'] = $dosen->kode_dosen;
        }

        return $this->service->rekap($filters);
    }
}
