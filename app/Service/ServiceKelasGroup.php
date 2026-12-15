<?php

namespace App\Service;

use App\Http\Responses\ApiResponse;
use App\Models\AssessmentDosen;
use App\Models\AssessmentTemplate;
use App\Models\Dosen;
use App\Models\Kelas;
use App\Models\KelasGroup;
use App\Models\KelasGroupMahasiswa;
use App\Models\Mahasiswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ServiceKelasGroup
{
    /**
     * Mengambil daftar node asesmen yang statusnya ON/aktif untuk suatu kelas.
     * Mendukung node di level 1, 2, atau 3.
     */
    public function getActiveNodes(string $codeKelas): JsonResponse
    {
        $kelas = Kelas::findByCode($codeKelas);
        if (! $kelas) {
            return ApiResponse::notFound('Kelas tidak ditemukan.');
        }

        $assessment = AssessmentDosen::with('template')
            ->where('kelas_id', $kelas->kelas_id)
            ->orderByDesc('id')
            ->first();

        $assessmentStatus = $assessment?->status ?? 'belum_dibuat';
        $isAssessmentActive = ($assessmentStatus === 'aktif');

        $template = $assessment?->template
            ?? AssessmentTemplate::where('id_matakuliah', $kelas->id_matakuliah)
                ->active()
                ->orderByDesc('versi')
                ->first();

        if (! $template) {
            return ApiResponse::notFound('Template asesmen untuk matakuliah kelas ini belum tersedia.');
        }

        $allNodes = [];
        $this->traverseNodes($template->structure, null, 0, $allNodes);

        $existingGroups = KelasGroup::with(['dosen', 'groupMahasiswa'])
            ->where('kelas_id', $kelas->kelas_id)
            ->get()
            ->groupBy('node_key');

        $resultNodes = array_map(function ($node) use ($existingGroups) {
            $nodeKey = $node['key'];
            $groups = $existingGroups->get($nodeKey, collect());

            return [
                'key'            => $nodeKey,
                'name'           => $node['name'],
                'level'          => $node['level'],
                'type'           => $node['type'],
                'weight'         => $node['weight'],
                'parent_key'     => $node['parent_key'],
                'status'         => $node['status'],
                'is_active_node' => ($node['status'] === 'on'),
                'groups_count'   => $groups->count(),
                'total_assigned_mahasiswa' => $groups->sum(fn ($g) => $g->groupMahasiswa->count()),
                'groups'         => $groups->map(fn ($g) => [
                    'code_group'       => $g->toCode(),
                    'kelas_group_id'   => $g->id,
                    'nama_group'       => $g->nama_group,
                    'dosen'            => $g->dosen ? [
                        'code_dosen' => $g->dosen->toCode(),
                        'kode_dosen' => $g->dosen->kode_dosen,
                        'nama_dosen' => $g->dosen->nama_dosen,
                    ] : null,
                    'jumlah_mahasiswa' => $g->groupMahasiswa->count(),
                ])->values()->toArray(),
            ];
        }, $allNodes);

        $description = match ($assessmentStatus) {
            'aktif'        => 'Asesmen aktif. Dosen dan group dapat dimasukkan/diatur.',
            'belum_dibuat' => 'Assessment dosen belum dibuat. Jalankan POST /api/staff/assessment/dosen terlebih dahulu sebelum membuat group.',
            default        => 'Asesmen non-aktif. Penugasan dosen dan group dikunci.',
        };

        return ApiResponse::success([
            'kelas' => [
                'code_kelas'      => $kelas->toCode(),
                'kelas_id'        => $kelas->kelas_id,
                'nama_kelas'      => $kelas->namaKelas?->nama_kelas,
                'semester'        => $kelas->semester,
                'matakuliah'      => $kelas->matakuliah?->nama_matakuliah,
                'kode_matakuliah' => $kelas->matakuliah?->kode_matakuliah,
            ],
            'assessment' => [
                'assessment_dosen_id' => $assessment?->id,
                'status'              => $assessmentStatus,
                'is_active'           => $isAssessmentActive,
                'can_assign_dosen'    => $isAssessmentActive,
                'description'         => $description,
            ],
            'nodes' => $resultNodes,
        ], 'Daftar node asesmen kelas berhasil diambil.');
    }

    /**
     * Mengambil daftar group beserta dosen dan mahasiswa pada node tertentu (atau seluruh kelas).
     */
    public function getGroups(string $codeKelas, ?string $nodeKey = null): JsonResponse
    {
        $kelas = Kelas::findByCode($codeKelas);
        if (! $kelas) {
            return ApiResponse::notFound('Kelas tidak ditemukan.');
        }

        $query = KelasGroup::with(['dosen', 'groupMahasiswa.mahasiswa'])
            ->where('kelas_id', $kelas->kelas_id);

        if (! empty($nodeKey)) {
            $query->where('node_key', $nodeKey);
        }

        $groups = $query->orderBy('node_key')->orderBy('nama_group')->get();

        $data = $groups->map(fn ($g) => [
            'code_group'     => $g->toCode(),
            'kelas_group_id' => $g->id,
            'kelas_id'       => $g->kelas_id,
            'node_key'       => $g->node_key,
            'nama_group'     => $g->nama_group,
            'dosen'          => $g->dosen ? [
                'code_dosen' => $g->dosen->toCode(),
                'kode_dosen' => $g->dosen->kode_dosen,
                'nama_dosen' => $g->dosen->nama_dosen,
            ] : null,
            'total_mahasiswa' => $g->groupMahasiswa->count(),
            'mahasiswa'       => $g->groupMahasiswa->map(fn ($gm) => [
                'nim'            => $gm->nim,
                'nama_mahasiswa' => $gm->mahasiswa?->nama_mahasiswa,
            ])->values()->toArray(),
        ])->values()->toArray();

        return ApiResponse::success($data, 'Data group kelas berhasil diambil.');
    }

    /**
     * Membuat group baru pada suatu node yang ON di kelas.
     * Wajib assessment_dosen sudah dibuat dan berstatus 'aktif'.
     */
    public function storeGroup(array $data): JsonResponse
    {
        $kelas = Kelas::findByCode($data['code_kelas']);
        if (! $kelas) {
            return ApiResponse::notFound('Kelas tidak ditemukan.');
        }

        $assessment = $this->ensureActiveAssessment($kelas, 'membuat group atau menugaskan dosen');
        if ($assessment instanceof JsonResponse) {
            return $assessment;
        }

        $nodeKey = trim($data['node_key']);
        $nodeCheck = $this->ensureActiveNode($assessment, $nodeKey);
        if ($nodeCheck instanceof JsonResponse) {
            return $nodeCheck;
        }

        $namaGroup = trim($data['nama_group']);

        $exists = KelasGroup::where('kelas_id', $kelas->kelas_id)
            ->where('node_key', $nodeKey)
            ->where('nama_group', $namaGroup)
            ->exists();

        if ($exists) {
            return ApiResponse::error("Group '{$namaGroup}' sudah ada untuk node '{$nodeKey}' pada kelas ini.", 422);
        }

        $kodeDosen = $this->resolveActiveDosenId($data['code_dosen'] ?? null);
        if ($kodeDosen instanceof JsonResponse) {
            return $kodeDosen;
        }

        $nimList = $this->validateAndPrepareNimList($kelas->kelas_id, $nodeKey, $data['nim_list'] ?? []);
        if ($nimList instanceof JsonResponse) {
            return $nimList;
        }

        DB::beginTransaction();
        try {
            $group = KelasGroup::create([
                'kelas_id'   => $kelas->kelas_id,
                'node_key'   => $nodeKey,
                'nama_group' => $namaGroup,
                'kode_dosen' => $kodeDosen,
            ]);

            if (! empty($nimList)) {
                $this->insertGroupMembers($group->id, $nimList);
            }

            DB::commit();

            $group->load(['dosen', 'groupMahasiswa.mahasiswa']);

            return ApiResponse::success([
                'code_group'      => $group->toCode(),
                'kelas_group_id'  => $group->id,
                'kelas_id'        => $group->kelas_id,
                'node_key'        => $group->node_key,
                'nama_group'      => $group->nama_group,
                'dosen'           => $group->dosen ? [
                    'code_dosen' => $group->dosen->toCode(),
                    'kode_dosen' => $group->dosen->kode_dosen,
                    'nama_dosen' => $group->dosen->nama_dosen,
                ] : null,
                'total_mahasiswa' => $group->groupMahasiswa->count(),
            ], 'Group berhasil dibuat.', 201);
        } catch (\Throwable $e) {
            DB::rollBack();

            return ApiResponse::serverError('Gagal membuat group: ' . $e->getMessage());
        }
    }

    /**
     * Memperbarui group (mengubah dosen, nama group, atau komposisi mahasiswa).
     */
    public function updateGroup(string $codeGroup, array $data): JsonResponse
    {
        $group = $this->resolveGroupWithActiveAssessment($codeGroup, 'mengubah group atau dosen');
        if ($group instanceof JsonResponse) {
            return $group;
        }

        if (isset($data['nama_group'])) {
            $newName = trim($data['nama_group']);
            $duplicate = KelasGroup::where('kelas_id', $group->kelas_id)
                ->where('node_key', $group->node_key)
                ->where('nama_group', $newName)
                ->where('id', '!=', $group->id)
                ->exists();

            if ($duplicate) {
                return ApiResponse::error("Group '{$newName}' sudah ada untuk node '{$group->node_key}' pada kelas ini.", 422);
            }
        }

        $hasDosenField = array_key_exists('code_dosen', $data);
        $resolvedDosenId = null;
        if ($hasDosenField && ! empty($data['code_dosen'])) {
            $resolvedDosenId = $this->resolveActiveDosenId($data['code_dosen']);
            if ($resolvedDosenId instanceof JsonResponse) {
                return $resolvedDosenId;
            }
        }

        $hasNimList = array_key_exists('nim_list', $data) && is_array($data['nim_list']);
        $preparedNims = [];
        if ($hasNimList) {
            $preparedNims = $this->validateAndPrepareNimList(
                $group->kelas_id,
                $group->node_key,
                $data['nim_list'],
                $group->id
            );
            if ($preparedNims instanceof JsonResponse) {
                return $preparedNims;
            }
        }

        DB::beginTransaction();
        try {
            if (isset($data['nama_group'])) {
                $group->nama_group = trim($data['nama_group']);
            }

            if ($hasDosenField) {
                $group->kode_dosen = $resolvedDosenId;
            }

            $group->save();

            if ($hasNimList) {
                $group->groupMahasiswa()->delete();
                if (! empty($preparedNims)) {
                    $this->insertGroupMembers($group->id, $preparedNims);
                }
            }

            DB::commit();

            $group->load(['dosen', 'groupMahasiswa.mahasiswa']);

            return ApiResponse::success([
                'code_group'      => $group->toCode(),
                'kelas_group_id'  => $group->id,
                'nama_group'      => $group->nama_group,
                'node_key'        => $group->node_key,
                'dosen'           => $group->dosen ? [
                    'code_dosen' => $group->dosen->toCode(),
                    'kode_dosen' => $group->dosen->kode_dosen,
                    'nama_dosen' => $group->dosen->nama_dosen,
                ] : null,
                'total_mahasiswa' => $group->groupMahasiswa->count(),
            ], 'Group berhasil diperbarui.');
        } catch (\Throwable $e) {
            DB::rollBack();

            return ApiResponse::serverError('Gagal memperbarui group: ' . $e->getMessage());
        }
    }

    /**
     * Menghapus group.
     */
    public function deleteGroup(string $codeGroup): JsonResponse
    {
        $group = $this->resolveGroupWithActiveAssessment($codeGroup, 'menghapus group');
        if ($group instanceof JsonResponse) {
            return $group;
        }

        $group->delete();

        return ApiResponse::success(null, 'Group berhasil dihapus.');
    }

    /**
     * Menyalin komposisi group dan mahasiswa dari satu node ke node lain pada kelas yang sama.
     */
    public function copyGroups(string $codeKelas, string $fromNodeKey, string $toNodeKey): JsonResponse
    {
        $kelas = Kelas::findByCode($codeKelas);
        if (! $kelas) {
            return ApiResponse::notFound('Kelas tidak ditemukan.');
        }

        $assessment = $this->ensureActiveAssessment($kelas, 'menyalin group');
        if ($assessment instanceof JsonResponse) {
            return $assessment;
        }

        $fromNodeKey = trim($fromNodeKey);
        $toNodeKey = trim($toNodeKey);

        if ($fromNodeKey === $toNodeKey) {
            return ApiResponse::error('Node sumber dan node tujuan tidak boleh sama.', 422);
        }

        $nodeCheck = $this->ensureActiveNode($assessment, $toNodeKey);
        if ($nodeCheck instanceof JsonResponse) {
            return $nodeCheck;
        }

        $sourceGroups = KelasGroup::with('groupMahasiswa')
            ->where('kelas_id', $kelas->kelas_id)
            ->where('node_key', $fromNodeKey)
            ->get();

        if ($sourceGroups->isEmpty()) {
            return ApiResponse::notFound("Tidak ada group sumber pada node '{$fromNodeKey}'.");
        }

        DB::beginTransaction();
        try {
            KelasGroup::where('kelas_id', $kelas->kelas_id)
                ->where('node_key', $toNodeKey)
                ->delete();

            $copiedCount = 0;
            foreach ($sourceGroups as $src) {
                $newGroup = KelasGroup::create([
                    'kelas_id'   => $kelas->kelas_id,
                    'node_key'   => $toNodeKey,
                    'nama_group' => $src->nama_group,
                    'kode_dosen' => $src->kode_dosen,
                ]);

                $nims = $src->groupMahasiswa->pluck('nim')->all();
                if (! empty($nims)) {
                    $this->insertGroupMembers($newGroup->id, $nims);
                }

                $copiedCount++;
            }

            DB::commit();

            return ApiResponse::success([
                'copied_groups' => $copiedCount,
                'from_node'     => $fromNodeKey,
                'to_node'       => $toNodeKey,
            ], "Berhasil menyalin {$copiedCount} group ke node '{$toNodeKey}'.");
        } catch (\Throwable $e) {
            DB::rollBack();

            return ApiResponse::serverError('Gagal menyalin group: ' . $e->getMessage());
        }
    }

    // ─── Private Helpers ────────────────────────────────────────────────────────

    private function ensureActiveAssessment(Kelas $kelas, string $actionLabel): AssessmentDosen|JsonResponse
    {
        $assessment = AssessmentDosen::with('template')
            ->where('kelas_id', $kelas->kelas_id)
            ->orderByDesc('id')
            ->first();

        if (! $assessment) {
            $hasTemplate = AssessmentTemplate::where('id_matakuliah', $kelas->id_matakuliah)
                ->active()
                ->exists();

            if (! $hasTemplate) {
                $mkName = $kelas->matakuliah?->nama_matakuliah ?? 'matakuliah ini';

                return ApiResponse::error(
                    "Matakuliah '{$mkName}' belum memiliki template assessment aktif. Silakan buat template melalui POST /api/staff/assessment/templates lalu aktifkan kelas via POST /api/staff/assessment/dosen sebelum {$actionLabel}.",
                    422,
                    [
                        'code' => 'ASSESSMENT_TEMPLATE_NOT_FOUND',
                        'required_endpoints' => [
                            'POST /api/staff/assessment/templates',
                            'POST /api/staff/assessment/dosen',
                        ],
                    ]
                );
            }

            return ApiResponse::error(
                "Assessment dosen untuk kelas ini belum dibuat. Silakan aktifkan terlebih dahulu melalui POST /api/staff/assessment/dosen dengan code_kelas sebelum {$actionLabel}.",
                422,
                [
                    'code' => 'ASSESSMENT_DOSEN_NOT_CREATED',
                    'required_endpoint' => 'POST /api/staff/assessment/dosen',
                ]
            );
        }

        if ($assessment->status !== 'aktif') {
            return ApiResponse::error(
                "Asesmen kelas sedang non-aktif. Tidak dapat {$actionLabel}.",
                422,
                [
                    'code' => 'ASSESSMENT_DOSEN_INACTIVE',
                ]
            );
        }

        return $assessment;
    }

    private function ensureActiveNode(AssessmentDosen $assessment, string $nodeKey): array|JsonResponse
    {
        $template = $assessment->template;
        if (! $template || ! is_array($template->structure)) {
            return ApiResponse::error(
                'Template assessment kelas tidak ditemukan atau tidak valid.',
                422,
                ['code' => 'ASSESSMENT_TEMPLATE_NOT_FOUND']
            );
        }

        $nodes = [];
        $this->traverseNodes($template->structure, null, 0, $nodes);

        $activeKeys = collect($nodes)
            ->where('status', 'on')
            ->pluck('key')
            ->values()
            ->all();

        $matched = collect($nodes)->firstWhere('key', $nodeKey);

        if (! $matched) {
            return ApiResponse::error(
                "Node '{$nodeKey}' tidak ditemukan pada template assessment kelas ini.",
                422,
                [
                    'code' => 'NODE_NOT_FOUND',
                    'available_active_nodes' => $activeKeys,
                ]
            );
        }

        if ($matched['status'] !== 'on') {
            return ApiResponse::error(
                "Node '{$nodeKey}' ({$matched['name']}) sedang non-aktif (OFF) pada template. Hanya node aktif yang dapat dibuatkan group.",
                422,
                [
                    'code' => 'NODE_INACTIVE',
                    'available_active_nodes' => $activeKeys,
                ]
            );
        }

        return $matched;
    }

    private function resolveGroupWithActiveAssessment(string $codeGroup, string $actionLabel): KelasGroup|JsonResponse
    {
        $group = KelasGroup::findByCode($codeGroup);
        $group?->load('kelas');

        if (! $group || ! $group->kelas) {
            return ApiResponse::notFound('Group tidak ditemukan.');
        }

        $assessment = $this->ensureActiveAssessment($group->kelas, $actionLabel);
        if ($assessment instanceof JsonResponse) {
            return $assessment;
        }

        return $group;
    }

    private function resolveActiveDosenId(?string $codeDosen): int|null|JsonResponse
    {
        if (empty($codeDosen)) {
            return null;
        }

        $dosen = Dosen::findByCode($codeDosen);
        if (! $dosen) {
            return ApiResponse::notFound('Data dosen tidak ditemukan.');
        }

        if ($dosen->aktif !== 'A') {
            return ApiResponse::error(
                "Dosen '{$dosen->nama_dosen}' berstatus non-aktif dan tidak dapat ditugaskan ke group.",
                422,
                ['code' => 'DOSEN_INACTIVE']
            );
        }

        return (int) $dosen->kode_dosen;
    }

    private function validateAndPrepareNimList(
        int $kelasId,
        string $nodeKey,
        array $nimList,
        ?int $excludeGroupId = null
    ): array|JsonResponse {
        $uniqueNims = array_values(array_unique(array_filter(
            array_map(fn ($v) => trim((string) $v), $nimList),
            fn ($v) => $v !== ''
        )));

        if (empty($uniqueNims)) {
            return [];
        }

        $existingNims = Mahasiswa::whereIn('nim', $uniqueNims)->pluck('nim')->all();
        $missingNims = array_values(array_diff($uniqueNims, $existingNims));

        if (! empty($missingNims)) {
            return ApiResponse::validation([
                'nim_list' => ['NIM tidak ditemukan di data mahasiswa: ' . implode(', ', $missingNims)],
            ]);
        }

        $conflictedNims = KelasGroupMahasiswa::whereIn('nim', $uniqueNims)
            ->whereHas('group', function ($q) use ($kelasId, $nodeKey, $excludeGroupId) {
                $q->where('kelas_id', $kelasId)->where('node_key', $nodeKey);
                if ($excludeGroupId !== null) {
                    $q->where('id', '!=', $excludeGroupId);
                }
            })
            ->pluck('nim')
            ->unique()
            ->values()
            ->all();

        if (! empty($conflictedNims)) {
            return ApiResponse::error(
                'Sebagian mahasiswa sudah terdaftar di group lain pada node ini: ' . implode(', ', $conflictedNims),
                422,
                [
                    'code' => 'MAHASISWA_ALREADY_IN_GROUP',
                    'conflicted_nims' => $conflictedNims,
                ]
            );
        }

        return $uniqueNims;
    }

    private function insertGroupMembers(int $groupId, array $nimList): void
    {
        $now = now();
        $insertData = array_map(fn (string $nim) => [
            'kelas_group_id' => $groupId,
            'nim'            => $nim,
            'created_at'     => $now,
            'updated_at'     => $now,
        ], $nimList);

        KelasGroupMahasiswa::insert($insertData);
    }

    private function traverseNodes(array $node, ?string $parentKey, int $level, array &$nodes): void
    {
        $key = $node['key'] ?? '';
        $name = $node['name'] ?? '';
        $type = $node['type'] ?? 'category';
        $weight = $node['weight'] ?? 0;

        $status = 'on';
        if (isset($node['status'])) {
            $status = strtolower($node['status']) === 'off' ? 'off' : 'on';
        } elseif (isset($node['is_active']) && $node['is_active'] === false) {
            $status = 'off';
        } elseif (isset($node['is_on']) && $node['is_on'] === false) {
            $status = 'off';
        }

        if ($level > 0) {
            $nodes[] = [
                'key'        => $key,
                'name'       => $name,
                'level'      => $level,
                'type'       => $type,
                'weight'     => $weight,
                'parent_key' => $parentKey,
                'status'     => $status,
            ];
        }

        if (! empty($node['children'])) {
            foreach ($node['children'] as $child) {
                $this->traverseNodes($child, $key, $level + 1, $nodes);
            }
        }
    }
}
