<?php

namespace App\Http\Controllers\Api_Mahasiswa;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Dosen;
use App\Models\KrsDetail;
use App\Models\KuisionerKategori;
use App\Service\ServiceKuisioner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class KuisionerController extends Controller
{
    public function __construct(
        private readonly ServiceKuisioner $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'semester' => ['nullable', 'integer', 'min:1', 'max:14'],
        ]);

        $nim = Auth::guard('mahasiswa_web')->user()->nim;
        $semester = isset($validated['semester']) ? (int) $validated['semester'] : null;

        return $this->service->getDaftarUntukMahasiswa($nim, $semester);
    }

    public function detail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_kategori' => ['required', 'string'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:14'],
            'code_krs_detail' => ['nullable', 'string'],
            'code_dosen' => ['nullable', 'string'],
        ]);

        $kategori = KuisionerKategori::findByCode($validated['code_kategori']);
        if (! $kategori) {
            return ApiResponse::notFound('Kategori kuisioner tidak ditemukan.');
        }

        $krsDetailId = null;
        if (! empty($validated['code_krs_detail'])) {
            $krsDetail = KrsDetail::findByCode($validated['code_krs_detail']);
            if (! $krsDetail) {
                return ApiResponse::validation(['code_krs_detail' => ['Detail KRS tidak valid.']]);
            }
            $krsDetailId = (int) $krsDetail->kode_krs_detail;
        }

        $dosenId = null;
        if (! empty($validated['code_dosen'])) {
            $dosen = Dosen::findByCode($validated['code_dosen']);
            if (! $dosen) {
                return ApiResponse::validation(['code_dosen' => ['Data dosen tidak valid.']]);
            }
            $dosenId = (int) $dosen->kode_dosen;
        }

        $nim = Auth::guard('mahasiswa_web')->user()->nim;
        $semester = isset($validated['semester']) ? (int) $validated['semester'] : null;

        return $this->service->getDetailPertanyaanMahasiswa($nim, $kategori, $semester, $krsDetailId, $dosenId);
    }

    public function submit(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_kategori' => ['required', 'string'],
            'code_krs' => ['nullable', 'string'],
            'semester' => ['nullable', 'integer', 'min:1', 'max:14'],
            'code_krs_detail' => ['nullable', 'string'],
            'code_dosen' => ['nullable', 'string'],
            'komentar' => ['nullable', 'string', 'max:1000'],
            'jawaban' => ['required', 'array', 'min:1'],
            'jawaban.*.code_pertanyaan' => ['required', 'string'],
            'jawaban.*.nilai' => ['required', 'integer', 'min:1', 'max:5'],
        ]);

        $nim = Auth::guard('mahasiswa_web')->user()->nim;

        return $this->service->submitMahasiswa($nim, $validated);
    }
}
