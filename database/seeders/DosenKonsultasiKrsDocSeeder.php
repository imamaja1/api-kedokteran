<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointParameter;
use Illuminate\Database\Seeder;

class DosenKonsultasiKrsDocSeeder extends Seeder
{
    public function run(): void
    {
        $sectionId = 24; // Dosen - Perwalian
        $headers = "Cookie: laravel-session\r\nContent-Type: application/json";

        // 1. Update endpoint 131 (Daftar Perwalian by Semester)
        $daftarEndpoint = ApiEndpoint::where('api_section_id', $sectionId)
            ->where('method', 'GET')
            ->where('url', '/api/dosen/perwalian/daftar')
            ->first();

        if ($daftarEndpoint) {
            $daftarEndpoint->update([
                'description' => 'Menampilkan daftar mahasiswa bimbingan perwalian per semester beserta status KRS, jumlah konsultasi KRS pada tahun akademik aktif, dan flag kesiapan validasi (bisa_validasi_krs).',
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar perwalian retrieved successfully.',
                    'data' => [
                        'code_dosen' => '<encrypted kode_dosen>',
                        'semester' => 1,
                        'perwalian' => [
                            [
                                'id' => 1,
                                'code' => '<encrypted kode_perwalian>',
                                'nim' => '25XXXXXXXXX',
                                'nama_mahasiswa' => 'Nama Mahasiswa',
                                'code_dosen' => '<encrypted kode_dosen>',
                                'nama_dosen' => 'Nama Dosen PA',
                                'code_dosen_perwakilan' => null,
                                'nama_dosen_perwakilan' => null,
                                'code_krs' => '<encrypted kode_krs>',
                                'code_validasi_krs' => '<encrypted kode_perwalian_krs_validasi>',
                                'status_krs' => 'N',
                                'jumlah_konsultasi' => 1,
                                'bisa_validasi_krs' => true,
                            ],
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            ]);
        }

        // 2. Update endpoint 134 (Validasi KRS (Dosen))
        $validasiEndpoint = ApiEndpoint::where('api_section_id', $sectionId)
            ->where('method', 'POST')
            ->where('url', '/api/dosen/perwalian/validasi')
            ->first();

        if ($validasiEndpoint) {
            $validasiEndpoint->update([
                'description' => 'Dosen memvalidasi KRS mahasiswa bimbingan (status A atau N). Untuk mengaktifkan validasi (status_krs = A), mahasiswa wajib memiliki minimal 1 catatan konsultasi KRS pada tahun akademik aktif (jika belum ada, mengembalikan 422).',
            ]);
        }

        // 3. Upsert 4 endpoint Konsultasi KRS
        $konsultasiEndpoints = [
            [
                'title' => 'Daftar Konsultasi KRS (Dosen)',
                'description' => 'Menampilkan daftar catatan konsultasi KRS mahasiswa bimbingan dosen pada tahun akademik aktif (atau tahun akademik tertentu), beserta jumlah_konsultasi dan flag bisa_validasi_krs.',
                'method' => 'GET',
                'url' => '/api/dosen/perwalian/konsultasi',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 8,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar konsultasi KRS berhasil diambil.',
                    'data' => [
                        'jumlah_konsultasi' => 1,
                        'bisa_validasi_krs' => true,
                        'konsultasi' => [
                            [
                                'id' => 1,
                                'code' => '<encrypted kode_konsultasi_krs>',
                                'nim' => '25XXXXXXXXX',
                                'nama_mahasiswa' => 'Nama Mahasiswa',
                                'code_dosen' => '<encrypted kode_dosen>',
                                'nama_dosen' => 'Nama Dosen PA',
                                'code_tahun_akademik' => '<encrypted kode_tahun_akademik>',
                                'tahun_akademik' => '2026/2027',
                                'semester' => 1,
                                'tanggal_konsultasi' => '2026-12-04',
                                'topik' => 'Pemilihan Mata Kuliah Semester 1',
                                'catatan' => 'Mahasiswa disetujui mengambil 20 SKS.',
                            ],
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    [
                        'name' => 'code_mahasiswa',
                        'type' => 'string',
                        'location' => 'query',
                        'is_required' => false,
                        'source_type' => 'endpoint',
                        'source_endpoint_id' => $daftarEndpoint?->id,
                        'source_field' => 'perwalian[].code',
                        'source_note' => 'Opsional. Encrypted code mahasiswa untuk filter per mahasiswa.',
                        'example' => '<encrypted NIM>',
                        'sort_order' => 1,
                    ],
                    [
                        'name' => 'code_tahun_akademik',
                        'type' => 'string',
                        'location' => 'query',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Opsional. Default menggunakan tahun akademik aktif.',
                        'example' => '<encrypted kode_tahun_akademik>',
                        'sort_order' => 2,
                    ],
                ],
            ],
            [
                'title' => 'Tambah Konsultasi KRS (Dosen)',
                'description' => 'Mencatat sesi konsultasi KRS mahasiswa bimbingan pada semester berjalan. Minimal 1 kali konsultasi diperlukan agar validasi KRS (status_krs = A) dapat diaktifkan.',
                'method' => 'POST',
                'url' => '/api/dosen/perwalian/konsultasi',
                'headers' => $headers,
                'body' => json_encode([
                    'code_mahasiswa' => '<encrypted NIM>',
                    'tanggal_konsultasi' => '2026-12-04',
                    'topik' => 'Pemilihan Mata Kuliah Semester 1',
                    'catatan' => 'Mahasiswa disetujui mengambil 20 SKS.',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 9,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Konsultasi KRS berhasil dicatat.',
                    'data' => [
                        'code' => '<encrypted kode_konsultasi_krs>',
                        'nim' => '25XXXXXXXXX',
                        'nama_mahasiswa' => 'Nama Mahasiswa',
                        'code_dosen' => '<encrypted kode_dosen>',
                        'nama_dosen' => 'Nama Dosen PA',
                        'code_tahun_akademik' => '<encrypted kode_tahun_akademik>',
                        'semester' => 1,
                        'tanggal_konsultasi' => '2026-12-04',
                        'topik' => 'Pemilihan Mata Kuliah Semester 1',
                        'catatan' => 'Mahasiswa disetujui mengambil 20 SKS.',
                        'bisa_validasi_krs' => true,
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    [
                        'name' => 'code_mahasiswa',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => true,
                        'source_type' => 'endpoint',
                        'source_endpoint_id' => $daftarEndpoint?->id,
                        'source_field' => 'perwalian[].code',
                        'source_note' => 'Encrypted code mahasiswa bimbingan.',
                        'example' => '<encrypted NIM>',
                        'sort_order' => 1,
                    ],
                    [
                        'name' => 'catatan',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => true,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Catatan hasil konsultasi KRS (maksimal 2000 karakter).',
                        'example' => 'Mahasiswa disetujui mengambil 20 SKS.',
                        'sort_order' => 2,
                    ],
                    [
                        'name' => 'topik',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Topik konsultasi KRS (maksimal 255 karakter).',
                        'example' => 'Pemilihan Mata Kuliah Semester 1',
                        'sort_order' => 3,
                    ],
                    [
                        'name' => 'tanggal_konsultasi',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Format YYYY-MM-DD. Default tanggal hari ini.',
                        'example' => '2026-12-04',
                        'sort_order' => 4,
                    ],
                    [
                        'name' => 'semester',
                        'type' => 'integer',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Opsional (1-14). Default otomatis dari KRS / semester aktif mahasiswa.',
                        'example' => '1',
                        'sort_order' => 5,
                    ],
                    [
                        'name' => 'code_tahun_akademik',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Opsional. Default menggunakan tahun akademik aktif.',
                        'example' => '<encrypted kode_tahun_akademik>',
                        'sort_order' => 6,
                    ],
                ],
            ],
            [
                'title' => 'Update Konsultasi KRS (Dosen)',
                'description' => 'Memperbarui catatan, topik, atau tanggal konsultasi KRS mahasiswa bimbingan.',
                'method' => 'PUT',
                'url' => '/api/dosen/perwalian/konsultasi',
                'headers' => $headers,
                'body' => json_encode([
                    'code_konsultasi' => '<encrypted kode_konsultasi_krs>',
                    'tanggal_konsultasi' => '2026-12-04',
                    'topik' => 'Revisi Pilihan Mata Kuliah',
                    'catatan' => 'Disetujui dengan pengurangan 2 SKS.',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 10,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Catatan konsultasi KRS berhasil diperbarui.',
                    'data' => [
                        'code' => '<encrypted kode_konsultasi_krs>',
                        'nim' => '25XXXXXXXXX',
                        'semester' => 1,
                        'tanggal_konsultasi' => '2026-12-04',
                        'topik' => 'Revisi Pilihan Mata Kuliah',
                        'catatan' => 'Disetujui dengan pengurangan 2 SKS.',
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    [
                        'name' => 'code_konsultasi',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => true,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => 'konsultasi[].code',
                        'source_note' => 'Encrypted code konsultasi KRS dari GET /api/dosen/perwalian/konsultasi.',
                        'example' => '<encrypted kode_konsultasi_krs>',
                        'sort_order' => 1,
                    ],
                    [
                        'name' => 'tanggal_konsultasi',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Format YYYY-MM-DD.',
                        'example' => '2026-12-04',
                        'sort_order' => 2,
                    ],
                    [
                        'name' => 'topik',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Topik konsultasi KRS.',
                        'example' => 'Revisi Pilihan Mata Kuliah',
                        'sort_order' => 3,
                    ],
                    [
                        'name' => 'catatan',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => null,
                        'source_note' => 'Catatan konsultasi KRS.',
                        'example' => 'Disetujui dengan pengurangan 2 SKS.',
                        'sort_order' => 4,
                    ],
                ],
            ],
            [
                'title' => 'Hapus Konsultasi KRS (Dosen)',
                'description' => 'Menghapus catatan konsultasi KRS. Ditolak (422) jika KRS mahasiswa sudah divalidasi (A) dan catatan tersebut adalah satu-satunya konsultasi pada semester tersebut.',
                'method' => 'DELETE',
                'url' => '/api/dosen/perwalian/konsultasi',
                'headers' => $headers,
                'body' => json_encode([
                    'code_konsultasi' => '<encrypted kode_konsultasi_krs>',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 11,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Catatan konsultasi KRS berhasil dihapus.',
                    'data' => [
                        'code' => '<encrypted kode_konsultasi_krs>',
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    [
                        'name' => 'code_konsultasi',
                        'type' => 'string',
                        'location' => 'body',
                        'is_required' => true,
                        'source_type' => 'input',
                        'source_endpoint_id' => null,
                        'source_field' => 'konsultasi[].code',
                        'source_note' => 'Encrypted code konsultasi KRS.',
                        'example' => '<encrypted kode_konsultasi_krs>',
                        'sort_order' => 1,
                    ],
                ],
            ],
        ];

        foreach ($konsultasiEndpoints as $epData) {
            $params = $epData['params'];
            unset($epData['params']);

            $endpoint = ApiEndpoint::updateOrCreate(
                [
                    'api_section_id' => $sectionId,
                    'method' => $epData['method'],
                    'url' => $epData['url'],
                ],
                $epData
            );

            foreach ($params as $param) {
                ApiEndpointParameter::updateOrCreate(
                    [
                        'api_endpoint_id' => $endpoint->id,
                        'name' => $param['name'],
                    ],
                    $param
                );
            }
        }
    }
}
