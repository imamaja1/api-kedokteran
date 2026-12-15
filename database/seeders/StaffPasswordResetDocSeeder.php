<?php

namespace Database\Seeders;

use App\Models\ApiEndpoint;
use App\Models\ApiEndpointParameter;
use App\Models\ApiSection;
use Illuminate\Database\Seeder;

class StaffPasswordResetDocSeeder extends Seeder
{
    public function run(): void
    {
        $headersJson = "Cookie: laravel-session\r\nContent-Type: application/json";

        $dosenSection = ApiSection::firstOrCreate(
            ['title' => 'Staff - Master Data (Dosen)'],
            ['sort_order' => 6]
        );
        $mahasiswaSection = ApiSection::firstOrCreate(
            ['title' => 'Staff - Master Data (Mahasiswa)'],
            ['sort_order' => 5]
        );
        $resetSection = ApiSection::firstOrCreate(
            ['title' => 'Staff - Reset Password'],
            ['sort_order' => (ApiSection::max('sort_order') ?? 34) + 1]
        );

        $dosenListId = ApiEndpoint::where('method', 'GET')
            ->where('url', '/api/staff/master-data/dosen')
            ->value('id');
        $mhsListId = ApiEndpoint::where('method', 'GET')
            ->where('url', '/api/staff/master-data/mahasiswa')
            ->value('id');

        $this->upsertEndpoint($dosenSection->id, [
            'title' => 'Reset Password Dosen',
            'description' => 'Mereset password akun dosen menjadi random password 12 karakter secara otomatis, mencabut token Sanctum aktif bila ada, dan mengembalikan satu API URL sekali lihat (berlaku 15 menit). Mendukung parameter code di body maupun path (PATCH /api/staff/master-data/dosen/{code}/reset-password).',
            'method' => 'PATCH',
            'url' => '/api/staff/master-data/dosen/reset-password',
            'headers' => $headersJson,
            'body' => json_encode([
                'code' => '<encrypted kode_dosen>',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'response_example' => json_encode([
                'status' => true,
                'message' => 'Password Dosen berhasil direset',
                'data' => [
                    'code' => 'eyJpdiI6...(encrypted kode_dosen)',
                    'nama_dosen' => 'dr. Nama Dosen, Sp.PK',
                    'password_url' => 'http://localhost/api/staff/reset-password/aBcDeFgHiJ1234567890kLmNoPqRsTuVwXyZ0123',
                    'expires_at' => '2026-12-14T15:48:05+08:00',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'sort_order' => 9,
            'params' => [
                [
                    'name' => 'code',
                    'type' => 'string',
                    'location' => 'body',
                    'is_required' => true,
                    'source_type' => $dosenListId ? 'endpoint' : 'input',
                    'source_endpoint_id' => $dosenListId,
                    'source_field' => $dosenListId ? 'data[].code' : null,
                    'source_note' => 'Kode dosen dari GET /api/staff/master-data/dosen',
                    'example' => '<encrypted kode_dosen>',
                    'sort_order' => 1,
                ],
            ],
        ]);

        $this->upsertEndpoint($mahasiswaSection->id, [
            'title' => 'Reset Password Mahasiswa',
            'description' => 'Mereset password akun mahasiswa menjadi random password 12 karakter secara otomatis, mencabut token Sanctum aktif bila ada, dan mengembalikan satu API URL sekali lihat (berlaku 15 menit). Mendukung parameter code di body maupun path (PATCH /api/staff/master-data/mahasiswa/{code}/reset-password).',
            'method' => 'PATCH',
            'url' => '/api/staff/master-data/mahasiswa/reset-password',
            'headers' => $headersJson,
            'body' => json_encode([
                'code' => '<encrypted nim>',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'response_example' => json_encode([
                'status' => true,
                'message' => 'Password Mahasiswa berhasil direset',
                'data' => [
                    'code' => 'eyJpdiI6...(encrypted NIM)',
                    'nim' => '25XXXXXXXXX',
                    'nama_mahasiswa' => 'Nama Mahasiswa',
                    'password_url' => 'http://localhost/api/staff/reset-password/aBcDeFgHiJ1234567890kLmNoPqRsTuVwXyZ0123',
                    'expires_at' => '2026-12-14T15:48:05+08:00',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'sort_order' => 9,
            'params' => [
                [
                    'name' => 'code',
                    'type' => 'string',
                    'location' => 'body',
                    'is_required' => true,
                    'source_type' => $mhsListId ? 'endpoint' : 'input',
                    'source_endpoint_id' => $mhsListId,
                    'source_field' => $mhsListId ? 'data[].code' : null,
                    'source_note' => 'Encrypted NIM mahasiswa dari GET /api/staff/master-data/mahasiswa',
                    'example' => '<encrypted nim>',
                    'sort_order' => 1,
                ],
            ],
        ]);

        $this->upsertEndpoint($resetSection->id, [
            'title' => 'Ambil Password Sementara (One-Time URL)',
            'description' => 'Mengambil password acak hasil reset password Dosen atau Mahasiswa dari parameter password_url. Endpoint ini hanya dapat diakses SATU KALI dalam 15 menit; jika diakses kembali, token tidak valid, atau kedaluwarsa akan mengembalikan HTTP 404 (NOT_FOUND).',
            'method' => 'GET',
            'url' => '/api/staff/reset-password/{token}',
            'headers' => 'Cookie: laravel-session',
            'body' => '-',
            'response_example' => json_encode([
                'status' => true,
                'message' => 'Password sementara berhasil diambil. Link ini hanya dapat diakses satu kali.',
                'data' => [
                    'type' => 'dosen',
                    'identifier' => 'dosen@example.com',
                    'nama' => 'dr. Nama Dosen, Sp.PK',
                    'password' => 'AbC123xYz789',
                ],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
            'sort_order' => 1,
            'params' => [
                [
                    'name' => 'token',
                    'type' => 'string',
                    'location' => 'path',
                    'is_required' => true,
                    'source_type' => 'input',
                    'source_endpoint_id' => null,
                    'source_field' => null,
                    'source_note' => 'Token 40 karakter dari field password_url hasil PATCH reset-password (berlaku 15 menit, 1x akses)',
                    'example' => 'aBcDeFgHiJ1234567890kLmNoPqRsTuVwXyZ0123',
                    'sort_order' => 1,
                ],
            ],
        ]);
    }

    private function upsertEndpoint(int $sectionId, array $epData): void
    {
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
