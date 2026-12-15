<?php

use App\Models\User;
use Database\Seeders\JadwalDocsSeeder;
use Illuminate\Support\Facades\DB;

test('admin can access /admin/docs and sees three resizable panel elements', function () {
    // Ensure docs data is available
    if (DB::table('api_sections')->count() === 0) {
        $this->seed(JadwalDocsSeeder::class);
    }

    $admin = User::first() ?? User::factory()->create(['role' => 'admin']);

    $response = $this->actingAs($admin)->get('/admin/docs');

    $response->assertStatus(200);

    // Verify gutters and IDs
    $response->assertSee('id="workspace-container"', false);
    $response->assertSee('id="col-sidebar"', false);
    $response->assertSee('id="gutter-left"', false);
    $response->assertSee('id="col-specs"', false);
    $response->assertSee('id="gutter-right"', false);
    $response->assertSee('id="col-tester"', false);

    // Verify accessibility attributes (PRD Section 11)
    $response->assertSee('role="separator"', false);
    $response->assertSee('aria-orientation="vertical"', false);
    $response->assertSee('aria-label="Pemisah panel seksi dan endpoint"', false);
    $response->assertSee('aria-label="Pemisah panel live API tester"', false);

    // Verify layout buttons (PRD F-07 and F-11)
    $response->assertSee('id="btn-reset-layout"', false);
    $response->assertSee('id="btn-toggle-tester"', false);

    // Verify local storage key and script initialization
    $response->assertSee('siska_docs_panel_layout_v1', false);
    $response->assertSee('initPanelLayout()', false);
    $response->assertSee('data-method="PATCH"', false);
});

test('docs explorer groups staff master data dosen and mahasiswa under Staff role instead of Mahasiswa or Dosen', function () {
    $admin = User::first() ?? User::factory()->create(['role' => 'admin']);

    $secMhs = \App\Models\ApiSection::create(['title' => 'Mahasiswa - Akademik', 'sort_order' => 1]);
    \App\Models\ApiEndpoint::create([
        'api_section_id' => $secMhs->id,
        'title' => 'KRS Mahasiswa',
        'method' => 'GET',
        'url' => '/api/mhs/krs',
        'sort_order' => 1,
    ]);

    $secStaffMhs = \App\Models\ApiSection::create(['title' => 'Staff - Master Data (Mahasiswa)', 'sort_order' => 2]);
    \App\Models\ApiEndpoint::create([
        'api_section_id' => $secStaffMhs->id,
        'title' => 'Reset Password Mahasiswa',
        'method' => 'PATCH',
        'url' => '/api/staff/master-data/mahasiswa/reset-password',
        'sort_order' => 1,
    ]);

    $secStaffDosen = \App\Models\ApiSection::create(['title' => 'Staff - Master Data (Dosen)', 'sort_order' => 3]);
    \App\Models\ApiEndpoint::create([
        'api_section_id' => $secStaffDosen->id,
        'title' => 'Reset Password Dosen',
        'method' => 'PATCH',
        'url' => '/api/staff/master-data/dosen/reset-password',
        'sort_order' => 1,
    ]);

    $secStaffReset = \App\Models\ApiSection::create(['title' => 'Staff - Reset Password', 'sort_order' => 4]);
    \App\Models\ApiEndpoint::create([
        'api_section_id' => $secStaffReset->id,
        'title' => 'One-Time Password Link',
        'method' => 'GET',
        'url' => '/api/staff/reset-password/{token}',
        'sort_order' => 1,
    ]);

    $secDosen = \App\Models\ApiSection::create(['title' => 'Dosen - Data Dosen', 'sort_order' => 5]);
    \App\Models\ApiEndpoint::create([
        'api_section_id' => $secDosen->id,
        'title' => 'Profil Dosen',
        'method' => 'GET',
        'url' => '/api/dosen/me',
        'sort_order' => 1,
    ]);

    $response = $this->actingAs($admin)->get('/admin/docs');
    $response->assertStatus(200);

    $html = $response->getContent();

    expect($html)
        ->toContain('data-role-group="Staff" data-section-id="'.$secStaffMhs->id.'"')
        ->toContain('data-role-group="Staff" data-section-id="'.$secStaffDosen->id.'"')
        ->toContain('data-role-group="Staff" data-section-id="'.$secStaffReset->id.'"')
        ->toContain('data-role-group="Mahasiswa" data-section-id="'.$secMhs->id.'"')
        ->toContain('data-role-group="Dosen" data-section-id="'.$secDosen->id.'"')
        ->not->toContain('data-role-group="Mahasiswa" data-section-id="'.$secStaffMhs->id.'"')
        ->not->toContain('data-role-group="Dosen" data-section-id="'.$secStaffDosen->id.'"');
});
