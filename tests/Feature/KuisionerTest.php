<?php

namespace Tests\Feature;

use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\KelasGroup;
use App\Models\KelasGroupMahasiswa;
use App\Models\KelasMahasiswa;
use App\Models\Krs;
use App\Models\KrsDetail;
use App\Models\KurikulumAngkatan;
use App\Models\KuisionerPengisian;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\Mengajar;
use App\Models\NamaKelas;
use App\Models\NamaKurikulum;
use App\Models\ProgramStudi;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Helpers\TestDataHelper;
use Tests\TestCase;

class KuisionerTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private ProgramStudi $prodi;
    private TahunAkademik $ta;
    private Dosen $dosen;
    private Matakuliah $mk1;
    private Matakuliah $mk2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = TestDataHelper::createStaff();
        $this->prodi = TestDataHelper::createProgramStudi();
        $this->ta = TestDataHelper::createTahunAkademik([
            'status' => 'A',
            'status_kuisioner' => 'N',
        ]);
        $this->dosen = TestDataHelper::createDosen();

        $this->mk1 = Matakuliah::create([
            'kode_matakuliah' => 'KDK101',
            'nama_matakuliah' => 'Anatomi Dasar',
            'jenis' => 1,
            'sks_teori' => 2,
            'sks_praktik' => 1,
            'kode_program_studi' => $this->prodi->kode_program_studi,
            'block' => '1',
            'tipe' => 'W',
        ]);

        $this->mk2 = Matakuliah::create([
            'kode_matakuliah' => 'KDK102',
            'nama_matakuliah' => 'Fisiologi',
            'jenis' => 1,
            'sks_teori' => 2,
            'sks_praktik' => 0,
            'kode_program_studi' => $this->prodi->kode_program_studi,
            'block' => '0',
            'tipe' => 'W',
        ]);
    }

    private function activateKuisionerPeriode(?TahunAkademik $ta = null): void
    {
        $targetTa = $ta ?? $this->ta;

        $this->actingAs($this->staff, 'staff_web')
            ->patchJson('/api/staff/kuisioner/periode/toggle', [
                'code_tahun_akademik' => $targetTa->toCode(),
                'status_kuisioner' => 'A',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.kuisioner_aktif', true);
    }

    private function createMahasiswaWithKurikulum(string $nim = '2510100001'): Mahasiswa
    {
        $mhs = TestDataHelper::createMahasiswa([
            'nim' => $nim,
            'program_studi_kode' => $this->prodi->kode_program_studi,
        ]);

        $namaKurikulum = NamaKurikulum::create([
            'nama_kurikulum' => 'Kurikulum 2025',
            'kode_program_studi' => $this->prodi->kode_program_studi,
            'tahun_mulai' => 2025,
            'status' => 'A',
        ]);

        KurikulumAngkatan::create([
            'angkatan' => '2025',
            'kode_nama_kurikulum' => $namaKurikulum->kode_nama_kurikulum,
        ]);

        return $mhs;
    }

    private function createKrsWithMkAndDosen(
        Mahasiswa $mhs,
        Matakuliah $mk,
        ?Dosen $dosen = null,
        ?TahunAkademik $ta = null,
        int $semester = 1
    ): array {
        $targetTa = $ta ?? $this->ta;

        $krs = Krs::firstOrCreate(
            ['nim' => $mhs->nim, 'kode_tahun_akademik' => $targetTa->kode_tahun_akademik],
            ['semester' => $semester]
        );

        $detail = KrsDetail::create([
            'kode_krs_detail' => random_int(100000, 999999),
            'kode_krs' => $krs->kode_krs,
            'id_matakuliah' => $mk->id_matakuliah,
            'status' => 'B',
        ]);

        $kelas = null;
        if ($dosen) {
            $namaKelas = NamaKelas::firstOrCreate(['nama_kelas' => 'A']);
            $kelas = Kelas::create([
                'nama_kelas_id' => $namaKelas->nama_kelas_id,
                'semester' => $semester,
                'kode_tahun_akademik' => $targetTa->kode_tahun_akademik,
                'kode_program_studi' => $this->prodi->kode_program_studi,
                'id_matakuliah' => $mk->id_matakuliah,
            ]);

            Mengajar::create([
                'kode_dosen' => $dosen->kode_dosen,
                'kelas_id' => $kelas->kelas_id,
            ]);

            KelasMahasiswa::create([
                'kode_krs_detail' => $detail->kode_krs_detail,
                'kelas_id' => $kelas->kelas_id,
            ]);
        }

        return ['krs' => $krs, 'detail' => $detail, 'kelas' => $kelas];
    }

    public function test_staff_can_manage_periode_kategori_rules_and_pertanyaan(): void
    {
        $taNonAktif = TestDataHelper::createTahunAkademik([
            'tahun_akademik' => '2023/2024',
            'semester' => '1',
            'status' => 'N',
        ]);

        $this->actingAs($this->staff, 'staff_web')
            ->getJson('/api/staff/kuisioner/periode')
            ->assertStatus(200)
            ->assertJsonPath('data.0.kuisioner_aktif', false);

        // Tidak boleh mengaktifkan kuisioner untuk TA yang berstatus Nonaktif (N)
        $this->actingAs($this->staff, 'staff_web')
            ->patchJson('/api/staff/kuisioner/periode/toggle', [
                'code_tahun_akademik' => $taNonAktif->toCode(),
                'status_kuisioner' => 'A',
            ])
            ->assertStatus(422);

        $this->activateKuisionerPeriode();

        // Validasi kombinasi target yang tidak valid
        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Invalid Umum Scope',
                'tipe_target' => 'umum',
                'scope_matakuliah' => 'matakuliah_tertentu',
            ])
            ->assertStatus(422);

        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Invalid Dosen Scope',
                'tipe_target' => 'dosen',
                'scope_matakuliah' => 'none',
            ])
            ->assertStatus(422);

        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Invalid MK Empty',
                'tipe_target' => 'matakuliah',
                'scope_matakuliah' => 'matakuliah_tertentu',
                'matakuliah_codes' => [],
            ])
            ->assertStatus(422);

        $resKat = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Pelayanan',
                'deskripsi' => 'Pelayanan akademik & kemahasiswaan',
                'code_tahun_akademik' => $this->ta->toCode(),
                'tipe_target' => 'umum',
                'is_active' => true,
                'is_wajib' => true,
            ]);

        $resKat->assertStatus(201)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.tahun_akademik.kuisioner_aktif', true);
        $codeKategori = $resKat->json('data.code');

        $resPert = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $codeKategori,
                'pertanyaan' => 'Kecepatan pelayanan administrasi',
                'is_wajib' => true,
            ]);

        $resPert->assertStatus(201)
            ->assertJsonPath('data.skala_min', 1)
            ->assertJsonPath('data.skala_max', 5);

        $toggle = $this->actingAs($this->staff, 'staff_web')
            ->patchJson('/api/staff/kuisioner/kategori/toggle', [
                'code' => $codeKategori,
                'is_active' => false,
            ]);

        $toggle->assertStatus(200)->assertJsonPath('data.is_active', false);
    }

    public function test_kuisioner_inactive_on_tahun_akademik_does_not_appear_or_block(): void
    {
        $mhs = $this->createMahasiswaWithKurikulum('2510100001');
        $this->createKrsWithMkAndDosen($mhs, $this->mk1, $this->dosen);

        // Buat kategori aktif, tapi status_kuisioner pada Tahun Akademik masih 'N'
        $kat = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Pelayanan',
                'tipe_target' => 'umum',
                'is_active' => true,
                'is_wajib' => true,
            ])->json('data.code');

        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $kat,
                'pertanyaan' => 'Kualitas layanan',
            ]);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.has_krs', true)
            ->assertJsonPath('data.kuisioner_aktif', false)
            ->assertJsonPath('data.boleh_akses_nilai', true)
            ->assertJsonCount(0, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner/detail?code_kategori='.$kat)
            ->assertStatus(422);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/petikan-nilai')->assertStatus(200);

        // Setelah Staff mengaktifkan kuisioner untuk TA aktif -> langsung berlaku & memblokir
        $this->activateKuisionerPeriode();

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.kuisioner_aktif', true)
            ->assertJsonPath('data.boleh_akses_nilai', false)
            ->assertJsonCount(1, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(403);

        // Staff nonaktifkan kembali status_kuisioner TA -> langsung nonaktif & tidak memblokir
        $this->actingAs($this->staff, 'staff_web')
            ->patchJson('/api/staff/kuisioner/periode/toggle', [
                'code_tahun_akademik' => $this->ta->toCode(),
                'status_kuisioner' => 'N',
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.kuisioner_aktif', false);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);
    }

    public function test_mahasiswa_without_krs_has_no_kuisioner_and_is_not_blocked(): void
    {
        $this->activateKuisionerPeriode();
        $mhs = $this->createMahasiswaWithKurikulum('2510100002');

        $katRes = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Pelayanan',
                'tipe_target' => 'umum',
                'is_active' => true,
                'is_wajib' => true,
            ]);
        $codeKat = $katRes->json('data.code');

        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $codeKat,
                'pertanyaan' => 'Kualitas layanan',
            ]);

        $listRes = $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner');
        $listRes->assertStatus(200)
            ->assertJsonPath('data.has_krs', false)
            ->assertJsonPath('data.kuisioner_aktif', false)
            ->assertJsonPath('data.boleh_akses_nilai', true)
            ->assertJsonCount(0, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/petikan-nilai')->assertStatus(200);
    }

    public function test_kuisioner_shows_once_per_tahun_akademik_and_matakuliah_and_unlocks_nilai(): void
    {
        $this->activateKuisionerPeriode();

        $mhs = $this->createMahasiswaWithKurikulum('2510100003');
        $krsSetup = $this->createKrsWithMkAndDosen($mhs, $this->mk1, $this->dosen);

        // Tambahkan dosen kelompok di kelas_groups untuk memastikan ikut terbaca sebagai target dosen
        $dosenGroup = TestDataHelper::createDosen(['alamat_email' => 'tutor@test.com']);
        $group = KelasGroup::create([
            'kelas_id' => $krsSetup['kelas']->kelas_id,
            'node_key' => 'tutorial_1',
            'nama_group' => 'Group A',
            'kode_dosen' => $dosenGroup->kode_dosen,
        ]);
        KelasGroupMahasiswa::create([
            'kelas_group_id' => $group->id,
            'nim' => $mhs->nim,
        ]);

        // Staff buat kategori Umum + Dosen
        $katUmum = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Pelayanan',
                'tipe_target' => 'umum',
                'is_active' => true,
                'is_wajib' => true,
            ])->json('data.code');

        $pUmum = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $katUmum,
                'pertanyaan' => 'Kenyamanan ruang kuliah',
            ])->json('data.code');

        $katDosen = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Dosen',
                'tipe_target' => 'dosen',
                'scope_matakuliah' => 'semua_krs',
                'is_active' => true,
                'is_wajib' => true,
            ])->json('data.code');

        $pDosen = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $katDosen,
                'pertanyaan' => 'Penguasaan materi oleh dosen',
            ])->json('data.code');

        // Sebelum diisi -> KHS dan Petikan Nilai diblokir 403
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')
            ->assertStatus(403)
            ->assertJsonPath('errors.code', 'KUISIONER_BELUM_LENGKAP');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/petikan-nilai')
            ->assertStatus(403)
            ->assertJsonPath('errors.code', 'KUISIONER_BELUM_LENGKAP');

        // Harus ada 3 item: 1 umum + 2 dosen (1 dari mengajar, 1 dari kelas_groups)
        $daftar = $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.total_kuisioner', 3)
            ->assertJsonPath('data.wajib_belum_diisi', 3)
            ->assertJsonCount(3, 'data.items')
            ->json('data.items');

        $itemUmum = collect($daftar)->firstWhere('tipe_target', 'umum');
        $itemsDosen = collect($daftar)->where('tipe_target', 'dosen')->values();
        expect($itemsDosen)->toHaveCount(2);

        // Nilai di luar range 1-5 ditolak (422)
        $this->actingAs($mhs, 'mahasiswa_web')
            ->postJson('/api/mhs/kuisioner/submit', [
                'code_kategori' => $itemUmum['code_kategori'],
                'jawaban' => [['code_pertanyaan' => $pUmum, 'nilai' => 6]],
            ])
            ->assertStatus(422);

        // Submit kategori umum (nilai 4)
        $this->actingAs($mhs, 'mahasiswa_web')
            ->postJson('/api/mhs/kuisioner/submit', [
                'code_kategori' => $itemUmum['code_kategori'],
                'jawaban' => [['code_pertanyaan' => $pUmum, 'nilai' => 4]],
            ])
            ->assertStatus(201);

        // Setelah umum diisi -> umum TIDAK tampil lagi di daftar items (sekali tampil per TA)
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.total_kuisioner', 3)
            ->assertJsonPath('data.total_selesai', 1)
            ->assertJsonPath('data.wajib_belum_diisi', 2)
            ->assertJsonCount(2, 'data.items');

        // Detail & re-submit untuk kategori umum yang sudah diisi ditolak (422)
        $this->actingAs($mhs, 'mahasiswa_web')
            ->getJson('/api/mhs/kuisioner/detail?code_kategori='.$katUmum)
            ->assertStatus(422);

        $this->actingAs($mhs, 'mahasiswa_web')
            ->postJson('/api/mhs/kuisioner/submit', [
                'code_kategori' => $itemUmum['code_kategori'],
                'jawaban' => [['code_pertanyaan' => $pUmum, 'nilai' => 5]],
            ])
            ->assertStatus(422);

        expect(KuisionerPengisian::count())->toBe(1);

        // Submit kedua target dosen (nilai 5)
        foreach ($itemsDosen as $itemDosen) {
            $this->actingAs($mhs, 'mahasiswa_web')
                ->postJson('/api/mhs/kuisioner/submit', [
                    'code_kategori' => $itemDosen['code_kategori'],
                    'code_krs_detail' => $itemDosen['code_krs_detail'],
                    'code_dosen' => $itemDosen['code_dosen'],
                    'jawaban' => [['code_pertanyaan' => $pDosen, 'nilai' => 5]],
                ])
                ->assertStatus(201);
        }

        // Semua selesai -> items kosong, boleh_akses_nilai = true, KHS & Petikan terbuka
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.total_selesai', 3)
            ->assertJsonPath('data.wajib_belum_diisi', 0)
            ->assertJsonPath('data.boleh_akses_nilai', true)
            ->assertJsonCount(0, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/petikan-nilai')->assertStatus(200);

        // Kategori / pertanyaan yang sudah terisi tidak boleh di-hard-delete (422)
        $this->actingAs($this->staff, 'staff_web')
            ->deleteJson('/api/staff/kuisioner/kategori', ['code' => $katUmum])
            ->assertStatus(422);

        $this->actingAs($this->staff, 'staff_web')
            ->deleteJson('/api/staff/kuisioner/pertanyaan', ['code' => $pUmum])
            ->assertStatus(422);

        // Cek rekap staff
        $this->actingAs($this->staff, 'staff_web')
            ->getJson('/api/staff/kuisioner/rekap')
            ->assertStatus(200)
            ->assertJsonPath('data.tahun_akademik.kuisioner_aktif', true)
            ->assertJsonPath('data.rekap.0.rata_rata_keseluruhan', 4)
            ->assertJsonPath('data.rekap.1.rata_rata_keseluruhan', 5);

        // Tahun Akademik baru aktif -> kuisioner muncul lagi untuk TA & KRS baru
        $this->ta->update(['status' => 'N']);
        $taBaru = TestDataHelper::createTahunAkademik([
            'tahun_akademik' => '2025/2026',
            'semester' => '2',
            'status' => 'A',
            'status_kuisioner' => 'A',
        ]);
        $this->createKrsWithMkAndDosen($mhs, $this->mk1, $this->dosen, $taBaru, 2);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.kuisioner_aktif', true)
            ->assertJsonPath('data.total_selesai', 0)
            ->assertJsonPath('data.wajib_belum_diisi', 2)
            ->assertJsonCount(2, 'data.items');

        // KHS semester 1 (TA lama yang sudah N) tetap tidak terblokir
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs?semester=1')->assertStatus(200);
    }

    public function test_kategori_syarat_matakuliah_tertentu_and_toggle_off(): void
    {
        $this->activateKuisionerPeriode();

        $mhs = $this->createMahasiswaWithKurikulum('2510100004');
        // Mahasiswa hanya mengambil mk2 (Fisiologi), tidak mengambil mk1 (Anatomi Dasar)
        $this->createKrsWithMkAndDosen($mhs, $this->mk2, $this->dosen);

        $katKhusus = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/kategori', [
                'nama_kategori' => 'Kuisioner Praktikum Anatomi',
                'tipe_target' => 'matakuliah',
                'scope_matakuliah' => 'matakuliah_tertentu',
                'matakuliah_codes' => [$this->mk1->toCode()],
                'is_active' => true,
                'is_wajib' => true,
            ])->json('data.code');

        $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kuisioner/pertanyaan', [
                'code_kategori' => $katKhusus,
                'pertanyaan' => 'Kelengkapan alat praktikum anatomi',
            ]);

        // Mahasiswa tidak mengambil mk1 -> kuisioner tidak muncul, detail ditolak, & tidak memblokir
        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.boleh_akses_nilai', true)
            ->assertJsonCount(0, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner/detail?code_kategori='.$katKhusus)
            ->assertStatus(422);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);

        // Tambahkan mk1 ke KRS mahasiswa -> kuisioner muncul & memblokir KHS
        $this->createKrsWithMkAndDosen($mhs, $this->mk1, $this->dosen);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner')
            ->assertStatus(200)
            ->assertJsonPath('data.boleh_akses_nilai', false)
            ->assertJsonCount(1, 'data.items');

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/kuisioner/detail?code_kategori='.$katKhusus)
            ->assertStatus(200);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(403);

        // Staff toggle OFF kategori -> KHS langsung terbuka kembali
        $this->actingAs($this->staff, 'staff_web')
            ->patchJson('/api/staff/kuisioner/kategori/toggle', [
                'code' => $katKhusus,
                'is_active' => false,
            ])
            ->assertStatus(200);

        $this->actingAs($mhs, 'mahasiswa_web')->getJson('/api/mhs/khs')->assertStatus(200);
    }
}
