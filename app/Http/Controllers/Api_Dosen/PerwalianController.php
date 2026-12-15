<?php

namespace App\Http\Controllers\Api_Dosen;

use App\Http\Controllers\Controller;
use App\Models\Krs;
use App\Models\Mahasiswa;
use App\Models\Perwalian;
use App\Models\PerwalianKonsultasiKrs;
use App\Models\TahunAkademik;
use App\Service\ServiceKRS;
use App\Service\ServicePerwalian;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PerwalianController extends Controller
{
    public function __construct(
        private ServicePerwalian $servicePerwalian,
        private ServiceKRS $serviceKRS,
    ) {}

    private function getKodeDosen(): int
    {
        $user = Auth::guard('dosen_web')->user();
        if (! $user) {
            abort(401, 'Unauthorized. Silakan login terlebih dahulu.');
        }
        return $user->kode_dosen;
    }

    public function jumlahPerwalian(Request $request): JsonResponse
    {
        $request->validate([
            'semester' => 'required|integer',
        ]);

        return $this->servicePerwalian->getJumlahPerwalian(
            $this->getKodeDosen(),
            (int) $request->input('semester')
        );
    }

    public function daftarPerwalian(Request $request): JsonResponse
    {
        $request->validate([
            'semester' => 'required|integer',
            'per_page' => 'sometimes|integer|min:1|max:50',
        ]);

        return $this->servicePerwalian->getDaftarPerwalian(
            $this->getKodeDosen(),
            (int) $request->input('semester')
        );
    }

    public function riwayatPerwalian(Request $request): JsonResponse
    {
        $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:50',
        ]);

        return $this->servicePerwalian->getPerwalianByDosen(
            $this->getKodeDosen()
        );
    }

    public function showKrsDetail(Request $request): JsonResponse
    {
        $request->validate([
            'code' => 'required|string',
        ]);

        $krs = Krs::findByCode($request->input('code'));
        if (! $krs) {
            return response()->json(['status' => false, 'message' => 'KRS tidak ditemukan.'], 404);
        }

        $kodeDosen = $this->getKodeDosen();
        $isPembimbing = Perwalian::where('nim', $krs->nim)
            ->where(function ($q) use ($kodeDosen) {
                $q->where('kode_dosen', $kodeDosen)
                    ->orWhere('kode_dosen_perwakilan', $kodeDosen);
            })
            ->exists();

        if (! $isPembimbing) {
            return response()->json([
                'status' => false,
                'message' => 'Anda bukan pembimbing akademik mahasiswa ini.',
            ], 403);
        }

        return $this->serviceKRS->getKRSDetail($krs->kode_krs);
    }

    public function validasiKrs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_mahasiswa' => 'required|string',
            'status_krs' => 'required|string|in:A,N',
            'catatan' => 'nullable|string|max:500',
        ]);

        $mahasiswa = Mahasiswa::findByCode($validated['code_mahasiswa']);
        if (! $mahasiswa) {
            return response()->json(['status' => false, 'message' => 'Mahasiswa tidak ditemukan.'], 404);
        }

        $payload = [
            'nim' => $mahasiswa->nim,
            'kode_dosen_validator' => $this->getKodeDosen(),
            'status_krs' => $validated['status_krs'],
            'catatan' => $validated['catatan'] ?? null,
        ];

        return $this->servicePerwalian->storeValidasiKrs($payload);
    }

    public function revisi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_validasi_krs' => 'required|string',
            'catatan' => 'nullable|string|max:500',
        ]);

        $validasi = \App\Models\PerwalianKrsValidasi::findByCode($validated['code_validasi_krs']);
        if (! $validasi) {
            return response()->json(['status' => false, 'message' => 'Validasi KRS tidak ditemukan.'], 404);
        }

        $payload = [
            'kode_perwalian_krs_validasi' => $validasi->kode_perwalian_krs_validasi,
            'kode_dosen_validator' => $this->getKodeDosen(),
            'catatan' => $validated['catatan'] ?? null,
        ];

        return $this->servicePerwalian->revisiValidasiKrs($payload);
    }

    public function batalPerwalian(Request $request): JsonResponse
    {
        $request->validate([
            'code_perwalian' => 'required|string',
        ]);

        $perwalian = Perwalian::findByCode($request->input('code_perwalian'));
        if (! $perwalian) {
            return response()->json(['status' => false, 'message' => 'Perwalian tidak ditemukan.'], 404);
        }

        return $this->servicePerwalian->batalPerwalian(
            $perwalian->kode_perwalian,
            $this->getKodeDosen()
        );
    }

    public function daftarKonsultasi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_mahasiswa' => 'nullable|string',
            'code_tahun_akademik' => 'nullable|string',
        ]);

        $nim = null;
        if (! empty($validated['code_mahasiswa'])) {
            $mahasiswa = Mahasiswa::findByCode($validated['code_mahasiswa']);
            if (! $mahasiswa) {
                return response()->json(['status' => false, 'message' => 'Mahasiswa tidak ditemukan.'], 404);
            }
            $nim = $mahasiswa->nim;
        }

        $kodeTahunAkademik = null;
        if (! empty($validated['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
            if (! $ta) {
                return response()->json(['status' => false, 'message' => 'Tahun akademik tidak ditemukan.'], 404);
            }
            $kodeTahunAkademik = $ta->kode_tahun_akademik;
        }

        return $this->servicePerwalian->getKonsultasiKrs(
            $this->getKodeDosen(),
            $nim,
            $kodeTahunAkademik
        );
    }

    public function storeKonsultasi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_mahasiswa' => 'required|string',
            'code_tahun_akademik' => 'nullable|string',
            'semester' => 'nullable|integer|min:1|max:14',
            'tanggal_konsultasi' => 'nullable|date',
            'topik' => 'nullable|string|max:255',
            'catatan' => 'required|string|max:2000',
        ]);

        $mahasiswa = Mahasiswa::findByCode($validated['code_mahasiswa']);
        if (! $mahasiswa) {
            return response()->json(['status' => false, 'message' => 'Mahasiswa tidak ditemukan.'], 404);
        }

        $kodeTahunAkademik = null;
        if (! empty($validated['code_tahun_akademik'])) {
            $ta = TahunAkademik::findByCode($validated['code_tahun_akademik']);
            if (! $ta) {
                return response()->json(['status' => false, 'message' => 'Tahun akademik tidak ditemukan.'], 404);
            }
            $kodeTahunAkademik = $ta->kode_tahun_akademik;
        }

        return $this->servicePerwalian->storeKonsultasiKrs([
            'nim' => $mahasiswa->nim,
            'kode_dosen' => $this->getKodeDosen(),
            'kode_tahun_akademik' => $kodeTahunAkademik,
            'semester' => $validated['semester'] ?? null,
            'tanggal_konsultasi' => $validated['tanggal_konsultasi'] ?? null,
            'topik' => $validated['topik'] ?? null,
            'catatan' => $validated['catatan'],
        ]);
    }

    public function updateKonsultasi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_konsultasi' => 'required|string',
            'tanggal_konsultasi' => 'nullable|date',
            'topik' => 'nullable|string|max:255',
            'catatan' => 'nullable|string|max:2000',
        ]);

        $konsultasi = PerwalianKonsultasiKrs::findByCode($validated['code_konsultasi']);
        if (! $konsultasi) {
            return response()->json(['status' => false, 'message' => 'Catatan konsultasi KRS tidak ditemukan.'], 404);
        }

        return $this->servicePerwalian->updateKonsultasiKrs(
            $konsultasi->kode_konsultasi_krs,
            $this->getKodeDosen(),
            $validated
        );
    }

    public function deleteKonsultasi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code_konsultasi' => 'required|string',
        ]);

        $konsultasi = PerwalianKonsultasiKrs::findByCode($validated['code_konsultasi']);
        if (! $konsultasi) {
            return response()->json(['status' => false, 'message' => 'Catatan konsultasi KRS tidak ditemukan.'], 404);
        }

        return $this->servicePerwalian->deleteKonsultasiKrs(
            $konsultasi->kode_konsultasi_krs,
            $this->getKodeDosen()
        );
    }
}
