<?php

namespace App\Http\Controllers\Api_Staff;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\TahunAkademik;
use App\Service\ServicePembayaran;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PembayaranController extends Controller
{
    public function __construct(
        private readonly ServicePembayaran $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validasi = $request->validate([
            'nim' => ['nullable', 'string', 'max:11'],
            'code_tahun_akademik' => ['nullable', 'string'],
            'status' => ['nullable', 'in:lunas,belum'],
        ]);

        if (! empty($validasi['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validasi['code_tahun_akademik']);
            if (! $ta) {
                return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
            }
            $validasi['kode_tahun_akademik'] = $ta->kode_tahun_akademik;
        }

        return $this->service->index($validasi);
    }

    public function show(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string'],
        ]);

        return $this->service->show($request->query('code'));
    }

    public function store(Request $request): JsonResponse
    {
        $validasi = $request->validate([
            'nim' => ['required', 'string', 'max:11'],
            'code_tahun_akademik' => ['required', 'string'],
            'status' => ['nullable', 'in:lunas,belum'],
            'status_mahasiswa' => ['nullable', 'in:aktif,cuti'],
            'tanggal_bayar' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $ta = TahunAkademik::findByCode($validasi['code_tahun_akademik']);
        if (! $ta) {
            return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
        }
        $validasi['kode_tahun_akademik'] = $ta->kode_tahun_akademik;

        return $this->service->store($validasi);
    }

    public function update(Request $request): JsonResponse
    {
        $validasi = $request->validate([
            'code' => ['required', 'string'],
            'status' => ['nullable', 'in:lunas,belum'],
            'status_mahasiswa' => ['nullable', 'in:aktif,cuti'],
            'tanggal_bayar' => ['nullable', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->service->update($validasi);
    }

    public function getSksLimit(Request $request): JsonResponse
    {
        $validasi = $request->validate([
            'nim' => ['required', 'string', 'max:11'],
            'code_tahun_akademik' => ['required', 'string'],
        ]);

        $ta = TahunAkademik::findByCode($validasi['code_tahun_akademik']);
        if (! $ta) {
            return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
        }
        $validasi['kode_tahun_akademik'] = $ta->kode_tahun_akademik;

        return $this->service->getSksLimit($validasi);
    }

    public function setSksOverride(Request $request): JsonResponse
    {
        $validasi = $request->validate([
            'nim' => ['required', 'string', 'max:11'],
            'code_tahun_akademik' => ['required', 'string'],
            'sks_override' => ['required', 'integer', 'min:25', 'max:32'],
            'sks_override_reason' => ['required', 'string', 'max:255'],
        ]);

        $ta = TahunAkademik::findByCode($validasi['code_tahun_akademik']);
        if (! $ta) {
            return ApiResponse::notFound('Tahun akademik tidak ditemukan.');
        }
        $validasi['kode_tahun_akademik'] = $ta->kode_tahun_akademik;

        $staffId = (Auth::guard('staff_web')->user() ?? $request->user())?->id;

        return $this->service->setSksOverride($validasi, $staffId);
    }
}
