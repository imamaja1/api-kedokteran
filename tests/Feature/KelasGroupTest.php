<?php

namespace Tests\Feature;

use App\Models\AssessmentDosen;
use App\Models\AssessmentTemplate;
use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\KelasGroup;
use App\Models\KurikulumAngkatan;
use App\Models\Mahasiswa;
use App\Models\Matakuliah;
use App\Models\NamaKelas;
use App\Models\NamaKurikulum;
use App\Models\ProgramStudi;
use App\Models\TahunAkademik;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Helpers\TestDataHelper;
use Tests\TestCase;

class KelasGroupTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private ProgramStudi $prodi;
    private TahunAkademik $ta;
    private Matakuliah $mk;
    private Kelas $kelas;
    private NamaKurikulum $nk;
    private KurikulumAngkatan $ka;
    private Dosen $dosenAktif;
    private Dosen $dosenNonAktif;
    private Mahasiswa $mhs1;
    private Mahasiswa $mhs2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = TestDataHelper::createStaff();
        $this->prodi = TestDataHelper::createProgramStudi();
        $this->ta    = TestDataHelper::createTahunAkademik(['status' => 'A']);

        $namaKelas = NamaKelas::create(['nama_kelas' => 'A']);

        $this->mk = Matakuliah::create([
            'kode_matakuliah'    => 'BLOK-KG-01',
            'nama_matakuliah'    => 'Blok Pengantar Kedokteran',
            'jenis'              => 1,
            'sks_teori'          => 2,
            'sks_praktik'        => 1,
            'block'              => 1,
            'tipe'               => 'W',
            'kode_program_studi' => $this->prodi->kode_program_studi,
        ]);

        $this->kelas = Kelas::create([
            'nama_kelas_id'       => $namaKelas->nama_kelas_id,
            'semester'            => '1',
            'kode_tahun_akademik' => $this->ta->kode_tahun_akademik,
            'kode_program_studi'  => $this->prodi->kode_program_studi,
            'id_matakuliah'       => $this->mk->id_matakuliah,
        ]);

        $this->nk = NamaKurikulum::create([
            'nama_kurikulum'     => 'Kurikulum 2026',
            'kode_program_studi' => $this->prodi->kode_program_studi,
        ]);

        $this->ka = KurikulumAngkatan::create([
            'kode_nama_kurikulum' => $this->nk->kode_nama_kurikulum,
            'angkatan'            => '2026',
        ]);

        $this->dosenAktif = TestDataHelper::createDosen([
            'nama_dosen' => 'dr. Aktif Pengampu',
            'aktif'      => 'A',
        ]);

        $this->dosenNonAktif = TestDataHelper::createDosen([
            'nama_dosen' => 'dr. Non Aktif',
            'aktif'      => 'N',
        ]);

        $this->mhs1 = TestDataHelper::createMahasiswa([
            'nim'            => '2601001',
            'nama_mahasiswa' => 'Mahasiswa Satu',
        ]);

        $this->mhs2 = TestDataHelper::createMahasiswa([
            'nim'            => '2601002',
            'nama_mahasiswa' => 'Mahasiswa Dua',
        ]);
    }

    private function createActiveTemplate(): AssessmentTemplate
    {
        return AssessmentTemplate::create([
            'id_matakuliah'           => $this->mk->id_matakuliah,
            'kode_nama_kurikulum'     => $this->nk->kode_nama_kurikulum,
            'kode_tahun_akademik'     => $this->ta->kode_tahun_akademik,
            'kode_kurikulum_angkatan' => $this->ka->kode_kurikulum_angkatan,
            'versi'                   => 1,
            'status'                  => 'aktif',
            'is_active'               => true,
            'structure'               => [
                'key'       => 'root_blok',
                'name'      => 'Tes',
                'weight'    => 100,
                'status'    => 'on',
                'is_active' => true,
                'children'  => [
                    [
                        'key'       => 'proses_belajar',
                        'name'      => 'Proses Belajar',
                        'type'      => 'input',
                        'weight'    => 40,
                        'status'    => 'on',
                        'is_active' => true,
                    ],
                    [
                        'key'       => 'praktikum',
                        'name'      => 'Praktikum',
                        'type'      => 'input',
                        'weight'    => 20,
                        'status'    => 'on',
                        'is_active' => true,
                    ],
                    [
                        'key'       => 'ujian_akhir_blok',
                        'name'      => 'Ujian Akhir Blok',
                        'type'      => 'input',
                        'weight'    => 40,
                        'status'    => 'off',
                        'is_active' => false,
                    ],
                ],
            ],
        ]);
    }

    private function createAssessmentDosen(AssessmentTemplate $template, string $status = 'aktif'): AssessmentDosen
    {
        return AssessmentDosen::create([
            'template_id' => $template->id,
            'kelas_id'    => $this->kelas->kelas_id,
            'status'      => $status,
        ]);
    }

    public function test_unauthenticated_access_returns_401(): void
    {
        $codeKelas = $this->kelas->toCode();

        $this->getJson("/api/staff/kelas-group/active-nodes?code_kelas={$codeKelas}")->assertStatus(401);
        $this->getJson("/api/staff/kelas-group?code_kelas={$codeKelas}&node_key=proses_belajar")->assertStatus(401);
        $this->postJson('/api/staff/kelas-group', [])->assertStatus(401);
        $this->putJson('/api/staff/kelas-group', [])->assertStatus(401);
        $this->deleteJson('/api/staff/kelas-group', [])->assertStatus(401);
        $this->postJson('/api/staff/kelas-group/copy', [])->assertStatus(401);
    }

    public function test_store_without_template_returns_422_assessment_template_not_found(): void
    {
        $response = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'ASSESSMENT_TEMPLATE_NOT_FOUND')
            ->assertJsonPath('errors.required_endpoints.0', 'POST /api/staff/assessment/templates')
            ->assertJsonPath('errors.required_endpoints.1', 'POST /api/staff/assessment/dosen');
    }

    public function test_store_with_template_but_without_assessment_dosen_returns_422_not_created(): void
    {
        $this->createActiveTemplate();

        $response = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'ASSESSMENT_DOSEN_NOT_CREATED')
            ->assertJsonPath('errors.required_endpoint', 'POST /api/staff/assessment/dosen');

        $this->assertStringContainsString('POST /api/staff/assessment/dosen', $response->json('message'));
    }

    public function test_store_with_inactive_assessment_dosen_returns_422(): void
    {
        $template = $this->createActiveTemplate();
        $this->createAssessmentDosen($template, 'nonaktif');

        $response = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'ASSESSMENT_DOSEN_INACTIVE');
    }

    public function test_store_rejects_unknown_or_inactive_node_key(): void
    {
        $template = $this->createActiveTemplate();
        $this->createAssessmentDosen($template, 'aktif');

        $notFoundResponse = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'node_tidak_ada',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $notFoundResponse->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'NODE_NOT_FOUND');
        $this->assertContains('proses_belajar', $notFoundResponse->json('errors.available_active_nodes'));

        $inactiveResponse = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'ujian_akhir_blok',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $inactiveResponse->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'NODE_INACTIVE');
        $this->assertContains('proses_belajar', $inactiveResponse->json('errors.available_active_nodes'));
    }

    public function test_store_rejects_inactive_dosen_and_unknown_nim(): void
    {
        $template = $this->createActiveTemplate();
        $this->createAssessmentDosen($template, 'aktif');

        $inactiveDosenResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenNonAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $inactiveDosenResp->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'DOSEN_INACTIVE');

        $unknownNimResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $this->kelas->toCode(),
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok 1',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => ['9999999'],
            ]);

        $unknownNimResp->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonStructure(['errors' => ['nim_list']]);
    }

    public function test_full_kelas_group_workflow_active_nodes_crud_duplicate_and_copy(): void
    {
        $template = $this->createActiveTemplate();
        $this->createAssessmentDosen($template, 'aktif');
        $codeKelas = $this->kelas->toCode();

        // 1. Active nodes endpoint returns ON nodes & aktif status
        $activeNodesResp = $this->actingAs($this->staff, 'staff_web')
            ->getJson("/api/staff/kelas-group/active-nodes?code_kelas={$codeKelas}");

        $activeNodesResp->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.assessment.status', 'aktif');

        // 2. Create Group A with mhs1
        $storeAResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $codeKelas,
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok A',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $storeAResp->assertStatus(201)
            ->assertJsonPath('status', true);

        $groupA = KelasGroup::where('kelas_id', $this->kelas->kelas_id)
            ->where('node_key', 'proses_belajar')
            ->where('nama_group', 'Kelompok A')
            ->firstOrFail();

        // 3. List groups returns Group A
        $indexResp = $this->actingAs($this->staff, 'staff_web')
            ->getJson("/api/staff/kelas-group?code_kelas={$codeKelas}&node_key=proses_belajar");

        $indexResp->assertStatus(200)
            ->assertJsonPath('status', true);

        // 4. Reject assigning same student to another group on the same node
        $conflictResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $codeKelas,
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok B',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs1->nim],
            ]);

        $conflictResp->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errors.code', 'MAHASISWA_ALREADY_IN_GROUP')
            ->assertJsonPath('errors.conflicted_nims.0', $this->mhs1->nim);

        // 5. Create Group B with mhs2
        $storeBResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group', [
                'code_kelas' => $codeKelas,
                'node_key'   => 'proses_belajar',
                'nama_group' => 'Kelompok B',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs2->nim],
            ]);

        $storeBResp->assertStatus(201)
            ->assertJsonPath('status', true);

        $groupB = KelasGroup::where('kelas_id', $this->kelas->kelas_id)
            ->where('node_key', 'proses_belajar')
            ->where('nama_group', 'Kelompok B')
            ->firstOrFail();

        // 6. Update Group B: duplicate nama_group rejected (422)
        $dupUpdateResp = $this->actingAs($this->staff, 'staff_web')
            ->putJson('/api/staff/kelas-group', [
                'code_group' => $groupB->toCode(),
                'nama_group' => 'Kelompok A',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs2->nim],
            ]);

        $dupUpdateResp->assertStatus(422)
            ->assertJsonPath('status', false);

        // 7. Valid update on Group B succeeds (200)
        $validUpdateResp = $this->actingAs($this->staff, 'staff_web')
            ->putJson('/api/staff/kelas-group', [
                'code_group' => $groupB->toCode(),
                'nama_group' => 'Kelompok B Revisi',
                'code_dosen' => $this->dosenAktif->toCode(),
                'nim_list'   => [$this->mhs2->nim],
            ]);

        $validUpdateResp->assertStatus(200)
            ->assertJsonPath('status', true);

        $this->assertDatabaseHas('kelas_groups', [
            'id'         => $groupB->id,
            'nama_group' => 'Kelompok B Revisi',
        ]);

        // 8. Copy to same node rejected (422), copy to another active node succeeds (200)
        $sameNodeCopyResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group/copy', [
                'code_kelas'    => $codeKelas,
                'from_node_key' => 'proses_belajar',
                'to_node_key'   => 'proses_belajar',
            ]);

        $sameNodeCopyResp->assertStatus(422)
            ->assertJsonPath('status', false);

        $validCopyResp = $this->actingAs($this->staff, 'staff_web')
            ->postJson('/api/staff/kelas-group/copy', [
                'code_kelas'    => $codeKelas,
                'from_node_key' => 'proses_belajar',
                'to_node_key'   => 'praktikum',
            ]);

        $validCopyResp->assertStatus(200)
            ->assertJsonPath('status', true);

        $this->assertDatabaseHas('kelas_groups', [
            'kelas_id'   => $this->kelas->kelas_id,
            'node_key'   => 'praktikum',
            'nama_group' => 'Kelompok A',
        ]);

        // 9. Delete Group A succeeds (200)
        $deleteResp = $this->actingAs($this->staff, 'staff_web')
            ->deleteJson('/api/staff/kelas-group', [
                'code_group' => $groupA->toCode(),
            ]);

        $deleteResp->assertStatus(200)
            ->assertJsonPath('status', true);

        $this->assertDatabaseMissing('kelas_groups', [
            'id' => $groupA->id,
        ]);
    }
}
