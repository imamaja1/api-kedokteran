<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointParameter;
use App\Models\ApiSection;
use Illuminate\Database\Seeder;

class KuisionerDocSeeder extends Seeder
{
    public function run(): void
    {
        $headers = "Cookie: laravel-session\r\nContent-Type: application/json";

        // 1. Update dokumentasi KHS & Petikan Nilai (Mahasiswa - Akademik)
        $mhsAkademikSectionId = ApiSection::where('title', 'Mahasiswa - Akademik')->value('id') ?? 4;

        $khsEndpoint = ApiEndpoint::where('api_section_id', $mhsAkademikSectionId)
            ->where('method', 'GET')
            ->where('url', '/api/mhs/khs')
            ->first();

        if ($khsEndpoint) {
            $khsEndpoint->update([
                'description' => 'Menampilkan Kartu Hasil Studi (KHS) mahasiswa per semester. Jika mahasiswa memiliki KRS pada semester/TA yang kuisionernya aktif (status TA = A dan status_kuisioner = A) serta masih ada kuisioner wajib belum diisi, endpoint akan mengembalikan 403 (KUISIONER_BELUM_LENGKAP). Jika kuisioner TA nonaktif atau mahasiswa tidak memiliki KRS pada periode tersebut, akses tidak diblokir.',
            ]);
        }

        $petikanEndpoint = ApiEndpoint::where('api_section_id', $mhsAkademikSectionId)
            ->where('method', 'GET')
            ->where('url', '/api/mhs/petikan-nilai')
            ->first();

        if ($petikanEndpoint) {
            $petikanEndpoint->update([
                'description' => 'Menampilkan Petikan Nilai / Transkrip kurikulum mahasiswa. Jika mahasiswa memiliki KRS pada periode kuisioner aktif (status TA = A dan status_kuisioner = A) dan masih ada kuisioner wajib belum diisi, endpoint akan mengembalikan 403 (KUISIONER_BELUM_LENGKAP). Jika kuisioner nonaktif atau mahasiswa belum pernah KRS, akses tidak diblokir.',
            ]);
        }

        // 2. Section Staff - Kuisioner
        $staffSection = ApiSection::firstOrCreate(
            ['title' => 'Staff - Kuisioner'],
            ['sort_order' => (ApiSection::max('sort_order') ?? 32) + 1]
        );

        $staffEndpoints = [
            [
                'title' => 'Daftar Status Kuisioner per Tahun Akademik',
                'description' => 'Menampilkan status aktif/nonaktif kuisioner per Tahun Akademik (status TA dan status_kuisioner). Kuisioner hanya aktif jika status TA = A dan status_kuisioner = A.',
                'method' => 'GET',
                'url' => '/api/staff/kuisioner/periode',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 1,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar status kuisioner per tahun akademik berhasil diambil.',
                    'data' => [
                        [
                            'code' => '<encrypted kode_tahun_akademik>',
                            'tahun_akademik' => '2026/2027',
                            'semester' => '1',
                            'status' => 'A',
                            'status_kuisioner' => 'A',
                            'kuisioner_aktif' => true,
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'status', 'type' => 'string', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Filter status TA: A atau N.', 'example' => 'A', 'sort_order' => 1],
                    ['name' => 'status_kuisioner', 'type' => 'string', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Filter status kuisioner: A atau N.', 'example' => 'A', 'sort_order' => 2],
                ],
            ],
            [
                'title' => 'Toggle Aktif/Nonaktif Kuisioner per Tahun Akademik',
                'description' => 'Mengaktifkan (A) atau menonaktifkan (N) kuisioner pada Tahun Akademik tertentu (hanya TA berstatus A yang dapat diaktifkan kuisionernya). Jika code_tahun_akademik kosong, otomatis memilih TA aktif.',
                'method' => 'PATCH',
                'url' => '/api/staff/kuisioner/periode/toggle',
                'headers' => $headers,
                'body' => json_encode([
                    'code_tahun_akademik' => '<encrypted kode_tahun_akademik>',
                    'status_kuisioner' => 'A',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 2,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Status kuisioner tahun akademik berhasil diaktifkan (A).',
                    'data' => [
                        'code' => '<encrypted kode_tahun_akademik>',
                        'tahun_akademik' => '2026/2027',
                        'semester' => '1',
                        'status' => 'A',
                        'status_kuisioner' => 'A',
                        'kuisioner_aktif' => true,
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_tahun_akademik', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Opsional; default Tahun Akademik aktif.', 'example' => '<encrypted kode_tahun_akademik>', 'sort_order' => 1],
                    ['name' => 'status_kuisioner', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Opsional (A/N); jika kosong akan membalik status saat ini.', 'example' => 'A', 'sort_order' => 2],
                ],
            ],
            [
                'title' => 'Daftar Kategori Kuisioner',
                'description' => 'Menampilkan seluruh kategori kuisioner beserta status ON/OFF (is_active), tahun akademik terkait, tipe target (umum, dosen, matakuliah), dan syarat matakuliah.',
                'method' => 'GET',
                'url' => '/api/staff/kuisioner/kategori',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 3,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar kategori kuisioner berhasil diambil.',
                    'data' => [
                        [
                            'code' => '<encrypted kode_kategori>',
                            'nama_kategori' => 'Kuisioner Dosen',
                            'deskripsi' => 'Evaluasi kinerja dosen pengajar',
                            'tipe_target' => 'dosen',
                            'scope_matakuliah' => 'semua_krs',
                            'is_active' => true,
                            'is_wajib' => true,
                            'urutan' => 1,
                            'jumlah_pertanyaan' => 5,
                            'jumlah_pertanyaan_aktif' => 5,
                            'matakuliah' => [],
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    [
                        'name' => 'is_active',
                        'type' => 'boolean',
                        'location' => 'query',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_note' => 'Filter status aktif: 1 atau 0.',
                        'example' => '1',
                        'sort_order' => 1,
                    ],
                    [
                        'name' => 'code_tahun_akademik',
                        'type' => 'string',
                        'location' => 'query',
                        'is_required' => false,
                        'source_type' => 'input',
                        'source_note' => 'Filter berdasarkan code tahun akademik.',
                        'example' => '<encrypted kode_tahun_akademik>',
                        'sort_order' => 2,
                    ],
                ],
            ],
            [
                'title' => 'Tambah Kategori Kuisioner',
                'description' => 'Membuat kategori kuisioner baru (umum/pelayanan, dosen, atau matakuliah) dengan pengaturan wajib/opsional, ON/OFF, tahun akademik (opsional), dan syarat matakuliah tertentu.',
                'method' => 'POST',
                'url' => '/api/staff/kuisioner/kategori',
                'headers' => $headers,
                'body' => json_encode([
                    'nama_kategori' => 'Kuisioner Dosen',
                    'deskripsi' => 'Evaluasi dosen per matakuliah di KRS',
                    'code_tahun_akademik' => null,
                    'tipe_target' => 'dosen',
                    'scope_matakuliah' => 'semua_krs',
                    'is_active' => true,
                    'is_wajib' => true,
                    'urutan' => 1,
                    'matakuliah_codes' => [],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 4,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Kategori kuisioner berhasil dibuat.',
                    'data' => [
                        'code' => '<encrypted kode_kategori>',
                        'nama_kategori' => 'Kuisioner Dosen',
                        'tipe_target' => 'dosen',
                        'scope_matakuliah' => 'semua_krs',
                        'is_active' => true,
                        'is_wajib' => true,
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'nama_kategori', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => 'Kuisioner Dosen', 'sort_order' => 1],
                    ['name' => 'code_tahun_akademik', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Opsional; jika kosong berlaku untuk TA aktif.', 'example' => '<encrypted kode_tahun_akademik>', 'sort_order' => 2],
                    ['name' => 'tipe_target', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'source_note' => 'Nilai: umum, dosen, matakuliah', 'example' => 'dosen', 'sort_order' => 3],
                    ['name' => 'scope_matakuliah', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Nilai: none (untuk umum), semua_krs, matakuliah_tertentu', 'example' => 'semua_krs', 'sort_order' => 4],
                    ['name' => 'is_active', 'type' => 'boolean', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'example' => 'true', 'sort_order' => 5],
                    ['name' => 'is_wajib', 'type' => 'boolean', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'example' => 'true', 'sort_order' => 6],
                    ['name' => 'matakuliah_codes', 'type' => 'array', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Wajib diisi jika scope_matakuliah = matakuliah_tertentu', 'example' => '["<encrypted id_matakuliah>"]', 'sort_order' => 7],
                ],
            ],
            [
                'title' => 'Update Kategori Kuisioner',
                'description' => 'Memperbarui data kategori kuisioner dan syarat matakuliahnya.',
                'method' => 'PUT',
                'url' => '/api/staff/kuisioner/kategori',
                'headers' => $headers,
                'body' => json_encode([
                    'code' => '<encrypted kode_kategori>',
                    'nama_kategori' => 'Kuisioner Pelayanan Akademik',
                    'tipe_target' => 'umum',
                    'scope_matakuliah' => 'none',
                    'is_active' => true,
                    'is_wajib' => true,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 5,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Kategori kuisioner berhasil diperbarui.',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Toggle ON/OFF Kategori Kuisioner',
                'description' => 'Mengaktifkan (ON) atau menonaktifkan (OFF) kategori kuisioner.',
                'method' => 'PATCH',
                'url' => '/api/staff/kuisioner/kategori/toggle',
                'headers' => $headers,
                'body' => json_encode([
                    'code' => '<encrypted kode_kategori>',
                    'is_active' => false,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 6,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Kategori kuisioner berhasil dinonaktifkan (OFF).',
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                    ['name' => 'is_active', 'type' => 'boolean', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'source_note' => 'Opsional; jika kosong akan membalik status saat ini.', 'example' => 'false', 'sort_order' => 2],
                ],
            ],
            [
                'title' => 'Hapus Kategori Kuisioner',
                'description' => 'Menghapus kategori kuisioner beserta pertanyaan di dalamnya.',
                'method' => 'DELETE',
                'url' => '/api/staff/kuisioner/kategori',
                'headers' => $headers,
                'body' => json_encode(['code' => '<encrypted kode_kategori>'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 7,
                'response_example' => json_encode(['status' => true, 'message' => 'Kategori kuisioner berhasil dihapus.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Daftar Pertanyaan Kuisioner',
                'description' => 'Menampilkan daftar pertanyaan pada kategori kuisioner tertentu (skala jawaban 1–5).',
                'method' => 'GET',
                'url' => '/api/staff/kuisioner/pertanyaan',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 8,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar pertanyaan kuisioner berhasil diambil.',
                    'data' => [
                        'code_kategori' => '<encrypted kode_kategori>',
                        'nama_kategori' => 'Kuisioner Dosen',
                        'skala_min' => 1,
                        'skala_max' => 5,
                        'pertanyaan' => [
                            [
                                'code' => '<encrypted kode_pertanyaan>',
                                'pertanyaan' => 'Kejelasan penyampaian materi perkuliahan',
                                'is_wajib' => true,
                                'is_active' => true,
                                'urutan' => 1,
                                'skala_min' => 1,
                                'skala_max' => 5,
                            ],
                        ],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_kategori', 'type' => 'string', 'location' => 'query', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Tambah Pertanyaan Kuisioner',
                'description' => 'Menambahkan pertanyaan baru pada kategori kuisioner dengan skala jawaban 1–5.',
                'method' => 'POST',
                'url' => '/api/staff/kuisioner/pertanyaan',
                'headers' => $headers,
                'body' => json_encode([
                    'code_kategori' => '<encrypted kode_kategori>',
                    'pertanyaan' => 'Ketepatan waktu dosen dalam memulai perkuliahan',
                    'is_wajib' => true,
                    'is_active' => true,
                    'urutan' => 1,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 9,
                'response_example' => json_encode(['status' => true, 'message' => 'Pertanyaan kuisioner berhasil ditambahkan.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_kategori', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                    ['name' => 'pertanyaan', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => 'Kejelasan materi', 'sort_order' => 2],
                ],
            ],
            [
                'title' => 'Update Pertanyaan Kuisioner',
                'description' => 'Memperbarui teks atau pengaturan pertanyaan kuisioner.',
                'method' => 'PUT',
                'url' => '/api/staff/kuisioner/pertanyaan',
                'headers' => $headers,
                'body' => json_encode([
                    'code' => '<encrypted kode_pertanyaan>',
                    'pertanyaan' => 'Kejelasan materi dan diskusi kelas',
                    'is_wajib' => true,
                    'is_active' => true,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 10,
                'response_example' => json_encode(['status' => true, 'message' => 'Pertanyaan kuisioner berhasil diperbarui.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_pertanyaan>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Toggle ON/OFF Pertanyaan Kuisioner',
                'description' => 'Mengaktifkan (ON) atau menonaktifkan (OFF) pertanyaan kuisioner.',
                'method' => 'PATCH',
                'url' => '/api/staff/kuisioner/pertanyaan/toggle',
                'headers' => $headers,
                'body' => json_encode([
                    'code' => '<encrypted kode_pertanyaan>',
                    'is_active' => true,
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 11,
                'response_example' => json_encode(['status' => true, 'message' => 'Pertanyaan kuisioner berhasil diaktifkan (ON).'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_pertanyaan>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Hapus Pertanyaan Kuisioner',
                'description' => 'Menghapus pertanyaan kuisioner.',
                'method' => 'DELETE',
                'url' => '/api/staff/kuisioner/pertanyaan',
                'headers' => $headers,
                'body' => json_encode(['code' => '<encrypted kode_pertanyaan>'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 12,
                'response_example' => json_encode(['status' => true, 'message' => 'Pertanyaan kuisioner berhasil dihapus.'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_pertanyaan>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Rekap Hasil Kuisioner',
                'description' => 'Menampilkan statistik jumlah pengisian dan rata-rata skor (1–5) per kategori dan per pertanyaan.',
                'method' => 'GET',
                'url' => '/api/staff/kuisioner/rekap',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 13,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Rekap kuisioner berhasil diambil.',
                    'data' => [
                        'tahun_akademik' => ['code' => '<encrypted kode_tahun_akademik>', 'tahun_akademik' => '2026/2027', 'semester' => '1'],
                        'rekap' => [],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_tahun_akademik', 'type' => 'string', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'example' => '<encrypted kode_tahun_akademik>', 'sort_order' => 1],
                    ['name' => 'code_kategori', 'type' => 'string', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 2],
                    ['name' => 'code_dosen', 'type' => 'string', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'example' => '<encrypted kode_dosen>', 'sort_order' => 3],
                ],
            ],
        ];

        $this->upsertEndpoints($staffSection->id, $staffEndpoints);

        // 3. Section Mahasiswa - Kuisioner
        $mhsSection = ApiSection::firstOrCreate(
            ['title' => 'Mahasiswa - Kuisioner'],
            ['sort_order' => (ApiSection::max('sort_order') ?? 33) + 1]
        );

        $mhsEndpoints = [
            [
                'title' => 'Daftar Kuisioner Mahasiswa',
                'description' => 'Menampilkan daftar kuisioner yang aktif (TA aktif & status_kuisioner = A) dan belum diisi oleh mahasiswa sesuai KRS & matakuliah yang diambil. Target yang sudah diisi hanya muncul sekali dan otomatis hilang dari items setelah disubmit.',
                'method' => 'GET',
                'url' => '/api/mhs/kuisioner',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 1,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Daftar kuisioner mahasiswa berhasil diambil.',
                    'data' => [
                        'has_krs' => true,
                        'kuisioner_aktif' => true,
                        'boleh_akses_nilai' => false,
                        'total_kuisioner' => 2,
                        'total_selesai' => 0,
                        'total_wajib' => 2,
                        'wajib_belum_diisi' => 2,
                        'items' => [],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'semester', 'type' => 'integer', 'location' => 'query', 'is_required' => false, 'source_type' => 'input', 'example' => '1', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Detail Pertanyaan Kuisioner (Mahasiswa)',
                'description' => 'Menampilkan daftar pertanyaan aktif untuk kategori kuisioner tertentu dengan skala penilaian 1–5.',
                'method' => 'GET',
                'url' => '/api/mhs/kuisioner/detail',
                'headers' => 'Cookie: laravel-session',
                'body' => null,
                'sort_order' => 2,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Detail pertanyaan kuisioner berhasil diambil.',
                    'data' => [
                        'code_kategori' => '<encrypted kode_kategori>',
                        'nama_kategori' => 'Kuisioner Pelayanan',
                        'skala_min' => 1,
                        'skala_max' => 5,
                        'pertanyaan' => [],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_kategori', 'type' => 'string', 'location' => 'query', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                ],
            ],
            [
                'title' => 'Submit Jawaban Kuisioner (Mahasiswa)',
                'description' => 'Menyimpan jawaban kuisioner mahasiswa dengan skala nilai 1–5 per pertanyaan.',
                'method' => 'POST',
                'url' => '/api/mhs/kuisioner/submit',
                'headers' => $headers,
                'body' => json_encode([
                    'code_kategori' => '<encrypted kode_kategori>',
                    'code_krs_detail' => null,
                    'code_dosen' => null,
                    'komentar' => 'Pelayanan sudah baik.',
                    'jawaban' => [
                        ['code_pertanyaan' => '<encrypted kode_pertanyaan>', 'nilai' => 5],
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'sort_order' => 3,
                'response_example' => json_encode([
                    'status' => true,
                    'message' => 'Jawaban kuisioner berhasil disimpan.',
                    'data' => [
                        'code_pengisian' => '<encrypted kode_pengisian>',
                        'code_kategori' => '<encrypted kode_kategori>',
                        'nama_kategori' => 'Kuisioner Pelayanan',
                        'jumlah_jawaban' => 1,
                    ],
                ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                'params' => [
                    ['name' => 'code_kategori', 'type' => 'string', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'example' => '<encrypted kode_kategori>', 'sort_order' => 1],
                    ['name' => 'code_krs_detail', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'example' => '<encrypted kode_krs_detail>', 'sort_order' => 2],
                    ['name' => 'code_dosen', 'type' => 'string', 'location' => 'body', 'is_required' => false, 'source_type' => 'input', 'example' => '<encrypted kode_dosen>', 'sort_order' => 3],
                    ['name' => 'jawaban', 'type' => 'array', 'location' => 'body', 'is_required' => true, 'source_type' => 'input', 'source_note' => 'Array berisi code_pertanyaan dan nilai (integer 1-5).', 'example' => '[{"code_pertanyaan":"<encrypted>","nilai":5}]', 'sort_order' => 4],
                ],
            ],
        ];

        $this->upsertEndpoints($mhsSection->id, $mhsEndpoints);
    }

    private function upsertEndpoints(int $sectionId, array $endpoints): void
    {
        foreach ($endpoints as $epData) {
            $params = $epData['params'] ?? [];
            unset($epData['params']);

            $endpoint = ApiEndpoint::updateOrCreate(
                [
                    'api_section_id' => $sectionId,
                    'method' => $epData['method'],
                    'url' => $epData['url'],
                ],
                array_merge($epData, ['api_section_id' => $sectionId])
            );

            $endpoint->parameters()->delete();

            foreach ($params as $param) {
                ApiEndpointParameter::create(array_merge([
                    'source_endpoint_id' => null,
                    'source_field' => null,
                    'source_note' => null,
                ], $param, [
                    'api_endpoint_id' => $endpoint->id,
                ]));
            }
        }
    }
}
