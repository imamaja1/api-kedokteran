<?php

use App\Http\Controllers\Api_Mahasiswa\KhsController as ApiMhsKhsController;
use App\Http\Controllers\Api_Mahasiswa\KrsController as ApiMhsKrsController;
use App\Http\Controllers\Api_Mahasiswa\KurikulumController as ApiMhsKurikulumController;
use App\Http\Controllers\Api_Mahasiswa\MahasiswaController;
use App\Http\Controllers\Api_Mahasiswa\PetikanNIlaiController as ApiMhsPetikanNilaiController;
use App\Http\Controllers\Api_Mahasiswa\JadwalController as ApiMhsJadwalController;
use App\Http\Controllers\Api_Mahasiswa\KuisionerController as ApiMhsKuisionerController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// ─── Protected Mahasiswa (auth:mahasiswa_web) ─────────────────────────────────
Route::prefix('api/mhs')
    ->middleware(['sanctum.spa', 'auth:mahasiswa_web', 'sanctum.cookie', 'log.activity'])
    ->group(function () {
        // Auth
        Route::get('me', [MahasiswaController::class, 'me']);

        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/profile', [MahasiswaController::class, 'profil']);
        Route::put('/profile/update', [MahasiswaController::class, 'profil_update']);
        Route::put('/profile/foto', [MahasiswaController::class, 'foto_profil_update']);
        Route::get('semester', [MahasiswaController::class, 'semester']);
        // kurikulum
        Route::get('kurikulum', [ApiMhsKurikulumController::class, 'kurikulum']);
        // krs
        Route::get('krs', [ApiMhsKrsController::class, 'krs']);
        Route::get('krs/centang', [ApiMhsKrsController::class, 'centangKrs']);
        Route::get('krs/update', [ApiMhsKrsController::class, 'krsUpdate']);
        Route::put('krs/update', [ApiMhsKrsController::class, 'replaceDetail']);
        Route::get('krs/sks-info', [ApiMhsKrsController::class, 'sksInfo']);
        Route::middleware('throttle:30,1')->group(function () {
            Route::post('krs/detail', [ApiMhsKrsController::class, 'addDetail']);
            Route::delete('krs/detail', [ApiMhsKrsController::class, 'removeDetail']);
        });
        // khs
        Route::get('khs', [ApiMhsKhsController::class, 'khs']);
        // petikan
        Route::get('petikan-nilai', [ApiMhsPetikanNilaiController::class, 'petikan_nilai']);
        // jadwal kuliah
        Route::get('jadwal', [ApiMhsJadwalController::class, 'index']);
        // kuisioner
        Route::prefix('kuisioner')->group(function () {
            Route::get('/', [ApiMhsKuisionerController::class, 'index']);
            Route::get('/detail', [ApiMhsKuisionerController::class, 'detail']);
            Route::post('/submit', [ApiMhsKuisionerController::class, 'submit']);
        });
    });
