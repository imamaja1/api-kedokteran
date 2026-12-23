<?php

use App\Http\Controllers\Api_Staff\AkademikController;
use App\Http\Controllers\Api_Staff\PembayaranController;
use App\Http\Controllers\Api_Staff\PenempatanController;
use App\Http\Controllers\Api_Staff\AssessmentGradeController;
use App\Http\Controllers\Api_Staff\AssessmentDosenController;
use App\Http\Controllers\Api_Staff\AssessmentScoreController;
use App\Http\Controllers\Api_Staff\AssessmentTemplateController;
use App\Http\Controllers\Api_Staff\DefaultController;
use App\Http\Controllers\Api_Staff\DosenController;
use App\Http\Controllers\Api_Staff\KurikulumAngkatanController;
use App\Http\Controllers\Api_Staff\KelasController;
use App\Http\Controllers\Api_Staff\KelasGroupController;
use App\Http\Controllers\Api_Staff\MahasiswaController;
use App\Http\Controllers\Api_Staff\MatakuliahController;
use App\Http\Controllers\Api_Staff\NamaKurikulumController;
use App\Http\Controllers\Api_Staff\PasswordResetController;
use App\Http\Controllers\Api_Staff\ProgramStudiController;
use App\Http\Controllers\Api_Staff\SksRuleController;
use App\Http\Controllers\Api_Staff\TahunAkademikController;
use App\Http\Controllers\Api_Staff\RuanganController;
use App\Http\Controllers\Api_Staff\HariController;
use App\Http\Controllers\Api_Staff\JadwalKelasController;
use App\Http\Controllers\Api_Staff\AuditFeederController;
use App\Http\Controllers\Api_Staff\KuisionerController as StaffKuisionerController;
use App\Http\Controllers\Auth\AuthController;
use Illuminate\Support\Facades\Route;

// ─── Protected Staff (auth:staff_web) ─────────────────────────────────
Route::prefix("api/staff")
    ->middleware([
        "sanctum.spa",
        "auth:staff_web,web",
        "role:admin,staff",
        "sanctum.cookie",
        "log.activity",
    ])
    ->group(function () {
        // Auth
        Route::get("me", [AuthController::class, "me_staff"]);
        Route::post("logout", [AuthController::class, "logout"]);
        Route::get("tahun-angkatan", [
            DefaultController::class,
            "tahun_angkatan",
        ]);

        Route::get("dosen", [DosenController::class, "search"]);
        Route::get("mahasiswa", [MahasiswaController::class, "search"]);

        // Tahun Akademik Active
        Route::get("tahun-akademik/active", [TahunAkademikController::class, "active"]);

        // One-time reset password viewer
        Route::get("reset-password/{token}", PasswordResetController::class)
            ->middleware(["throttle:60,1"])
            ->name("staff.reset-password.show");

        // Pembayaran
        Route::prefix("pembayaran")->middleware(["throttle:60,1"])->group(function () {
            Route::get("/", [PembayaranController::class, "index"]);
            Route::get("/show", [PembayaranController::class, "show"]);
            Route::post("/", [PembayaranController::class, "store"]);
            Route::put("/", [PembayaranController::class, "update"]);
            Route::get("/sks-limit", [PembayaranController::class, "getSksLimit"]);
            Route::put("/sks-override", [PembayaranController::class, "setSksOverride"]);
        });

        // Penempatan Kelas
        Route::prefix("penempatan")->middleware(["throttle:60,1"])->group(function () {
            Route::get("/", [PenempatanController::class, "index"]);
            Route::get("belum-kelas", [PenempatanController::class, "belumKelas"]);
            Route::post("/", [PenempatanController::class, "store"]);
            Route::delete("/{id?}", [PenempatanController::class, "destroy"]);
        });

        // Kelas
        Route::prefix("kelas")->middleware(["throttle:60,1"])->group(function () {
            Route::get("matakuliah-konfigurasi", [KelasController::class, "matakuliahKonfigurasi"]);
            Route::get("/", [KelasController::class, "index"]);
            Route::post("/", [KelasController::class, "store"]);
            Route::get("show", [KelasController::class, "show"]);
            Route::get("mahasiswa-belum-kelas", [KelasController::class, "mahasiswaBelumKelas"]);
            Route::post("dosen", [KelasController::class, "storeDosen"]);
            Route::delete("dosen", [KelasController::class, "destroyDosen"]);
            Route::delete("/", [KelasController::class, "destroy"]);
        });

        // Kelas Group (Penjabaran Kelas per Node Aktif Asesmen)
        Route::prefix("kelas-group")->middleware(["throttle:60,1"])->group(function () {
            Route::get("active-nodes", [KelasGroupController::class, "activeNodes"]);
            Route::get("/", [KelasGroupController::class, "index"]);
            Route::post("/", [KelasGroupController::class, "store"]);
            Route::put("/", [KelasGroupController::class, "update"]);
            Route::delete("/", [KelasGroupController::class, "destroy"]);
            Route::post("copy", [KelasGroupController::class, "copy"]);
        });

        // Akademik
        Route::prefix("akademik")
            ->middleware(["throttle:30,1"])
            ->group(function () {
                Route::get("program-studi", [
                    AkademikController::class,
                    "program_studi",
                ]);
                Route::get("nama-kurikulum", [
                    AkademikController::class,
                    "nama_kurikulum",
                ]);
                Route::get("kurikulum", [
                    AkademikController::class,
                    "kurikulum",
                ]);
                Route::get("krs", [AkademikController::class, "krs"]);
                Route::get("krs-detail", [
                    AkademikController::class,
                    "krs_detail",
                ]);
                Route::get("krs-matakuliah-tahun-akademik", [
                    AkademikController::class,
                    "krs_matakuliah_tahun_akademik",
                ]);
                Route::get("khs", [AkademikController::class, "khs"]);
                Route::post("khs/direct-input", [
                    AkademikController::class,
                    "directInputKhs",
                ]);
                Route::get("khs-detail", [
                    AkademikController::class,
                    "khs_detail",
                ]);
                Route::get("petikan-nilai", [
                    AkademikController::class,
                    "petikan_nilai",
                ]);
                // Perwalian routes
                Route::prefix("perwalian")->group(function () {
                    Route::get("/", [AkademikController::class, "perwalian"]);
                    Route::post("/", [
                        AkademikController::class,
                        "storePerwalian",
                    ]);
                    Route::post("batch", [
                        AkademikController::class,
                        "storeBatchPerwalian",
                    ]);
                    Route::get("dosen", [
                        AkademikController::class,
                        "perwalianByDosen",
                    ]);
                    Route::get("mahasiswa", [
                        AkademikController::class,
                        "perwalianByMahasiswa",
                    ]);
                    Route::put("/{code?}", [
                        AkademikController::class,
                        "updatePerwalian",
                    ]);
                    Route::delete("/{code?}", [
                        AkademikController::class,
                        "destroyPerwalian",
                    ]);
                });
            });

        // Master Data
        Route::prefix("master-data")
            ->middleware(["throttle:60,1"])
            ->group(function () {
                // Matakuliah
                Route::prefix("matakuliah")->group(function () {
                    Route::get("/", [MatakuliahController::class, "index"]);
                    Route::get("/show", [MatakuliahController::class, "show"]);
                    Route::post("/", [MatakuliahController::class, "store"]);
                    Route::put("/", [MatakuliahController::class, "update"]);
                    Route::delete("/{code?}", [
                        MatakuliahController::class,
                        "destroy",
                    ]);
                });

                // Program Studi
                Route::prefix("program-studi")->group(function () {
                    Route::get("/", [ProgramStudiController::class, "index"]);
                    Route::get("/show", [
                        ProgramStudiController::class,
                        "show",
                    ]);
                    Route::post("/", [ProgramStudiController::class, "store"]);
                    Route::put("/", [ProgramStudiController::class, "update"]);
                    Route::get("kaprodi", [ProgramStudiController::class, "getKaprodi"]);
                    Route::put("kaprodi", [ProgramStudiController::class, "setKaprodi"]);
                    Route::delete("/{code?}", [
                        ProgramStudiController::class,
                        "destroy",
                    ]);
                });

                // Dosen (dengan soft delete)
                Route::prefix("dosen")->group(function () {
                    Route::get("/", [DosenController::class, "index"]);
                    Route::get("/show", [DosenController::class, "show"]);
                    Route::get("/trash", [DosenController::class, "trash"]);
                    Route::post("/", [DosenController::class, "store"]);
                    Route::put("/", [DosenController::class, "update"]);
                    Route::patch("/reset-password", [DosenController::class, "resetPassword"]);
                    Route::patch("/{code}/reset-password", [DosenController::class, "resetPassword"]);
                    Route::delete("/force", [
                        DosenController::class,
                        "forceDelete",
                    ]);
                    Route::delete("/{code}/force", [
                        DosenController::class,
                        "forceDelete",
                    ]);
                    Route::patch("/{code}/restore", [
                        DosenController::class,
                        "restore",
                    ]);
                    Route::delete("/{code?}", [
                        DosenController::class,
                        "destroy",
                    ]);
                });

                // Nama Kurikulum
                Route::prefix("nama-kurikulum")->group(function () {
                    Route::get("/", [NamaKurikulumController::class, "index"]);
                    Route::get("/show", [
                        NamaKurikulumController::class,
                        "show",
                    ]);
                    Route::post("/", [NamaKurikulumController::class, "store"]);
                    Route::put("/", [NamaKurikulumController::class, "update"]);
                    Route::delete("/{code?}", [
                        NamaKurikulumController::class,
                        "destroy",
                    ]);
                });

                // Tahun Akademik
                Route::prefix("tahun-akademik")->group(function () {
                    Route::get("/", [TahunAkademikController::class, "index"]);
                    Route::get("/show", [
                        TahunAkademikController::class,
                        "show",
                    ]);
                    Route::post("/", [TahunAkademikController::class, "store"]);
                    Route::put("/", [TahunAkademikController::class, "update"]);
                    Route::delete("/{code?}", [
                        TahunAkademikController::class,
                        "destroy",
                    ]);
                });

                // Kurikulum Angkatan (Tahun Kurikulum)
                Route::prefix("kurikulum-angkatan")->group(function () {
                    Route::get("/", [
                        KurikulumAngkatanController::class,
                        "index",
                    ]);
                    Route::get("/show", [
                        KurikulumAngkatanController::class,
                        "show",
                    ]);
                    Route::post("/", [
                        KurikulumAngkatanController::class,
                        "store",
                    ]);
                    Route::put("/", [
                        KurikulumAngkatanController::class,
                        "update",
                    ]);
                    Route::delete("/{code?}", [
                        KurikulumAngkatanController::class,
                        "destroy",
                    ]);
                });

                // Mahasiswa (dengan soft delete)
                Route::prefix("mahasiswa")->group(function () {
                    Route::get("/", [MahasiswaController::class, "index"]);
                    Route::get("/show", [MahasiswaController::class, "show"]);
                    Route::get("/trash", [MahasiswaController::class, "trash"]);
                    Route::post("/", [MahasiswaController::class, "store"]);
                    Route::put("/", [MahasiswaController::class, "update"]);
                    Route::patch("/reset-password", [MahasiswaController::class, "resetPassword"]);
                    Route::patch("/{code}/reset-password", [MahasiswaController::class, "resetPassword"]);
                    Route::delete("/force", [
                        MahasiswaController::class,
                        "forceDelete",
                    ]);
                    Route::delete("/{code}/force", [
                        MahasiswaController::class,
                        "forceDelete",
                    ]);
                    Route::patch("/{code}/restore", [
                        MahasiswaController::class,
                        "restore",
                    ]);
                    Route::delete("/{code?}", [
                        MahasiswaController::class,
                        "destroy",
                    ]);
                });
            });

        // ─── Assessment System ────────────────────────────────────────
        Route::prefix("assessment")
            ->middleware(["throttle:60,1"])
            ->group(function () {
                // Templates
                Route::prefix("templates")->group(function () {
                    Route::get("/", [
                        AssessmentTemplateController::class,
                        "index",
                    ]);
                    Route::post("/", [
                        AssessmentTemplateController::class,
                        "store",
                    ]);
                    Route::get("/show", [
                        AssessmentTemplateController::class,
                        "show",
                    ]);
                    Route::put("/update", [
                        AssessmentTemplateController::class,
                        "update",
                    ]);
                    Route::delete("/{code?}", [
                        AssessmentTemplateController::class,
                        "destroy",
                    ]);
                });

                // Scores
                Route::prefix("scores")->group(function () {
                    Route::post("/", [
                        AssessmentScoreController::class,
                        "store",
                    ]);
                    Route::delete("/", [
                        AssessmentScoreController::class,
                        "destroy",
                    ]);
                });

                // Student scores
                Route::get("/students/score", [
                    AssessmentScoreController::class,
                    "getStudentScore",
                ]);
                Route::get("/students/score/breakdown", [
                    AssessmentScoreController::class,
                    "getScoreBreakdown",
                ]);

                // Grade
                Route::prefix("grade")->group(function () {
                    Route::get("/", [
                        AssessmentGradeController::class,
                        "index",
                    ]);
                    Route::post("/", [
                        AssessmentGradeController::class,
                        "store",
                    ]);
                    Route::get("/show", [
                        AssessmentGradeController::class,
                        "show",
                    ]);
                    Route::put("/update", [
                        AssessmentGradeController::class,
                        "update",
                    ]);
                    Route::delete("/{code?}", [
                        AssessmentGradeController::class,
                        "destroy",
                    ]);
                });

                // AssessmentDosen (multi-level validation setup)
                Route::prefix("dosen")->group(function () {
                    Route::get("/check", [AssessmentDosenController::class, "checkStatus"]);
                    Route::get("/status", [AssessmentDosenController::class, "checkStatus"]);
                    Route::get("/check/{code}", [AssessmentDosenController::class, "checkStatus"]);
                    Route::get("/", [AssessmentDosenController::class, "getAssignments"]);
                    Route::get("/show", [AssessmentDosenController::class, "getAssignments"]);
                    Route::get("/assignments", [AssessmentDosenController::class, "getAssignments"]);
                    Route::get("/tree", [AssessmentDosenController::class, "getAssignments"]);
                    Route::get("/{code}", [AssessmentDosenController::class, "getAssignments"]);
                    Route::post("/", [AssessmentDosenController::class, "store"]);
                    Route::put("/assign", [AssessmentDosenController::class, "assignDosen"]);
                    Route::put("/update", [AssessmentDosenController::class, "assignDosen"]);
                    Route::delete("/{code?}", [AssessmentDosenController::class, "destroy"]);
                });
            });

        // ─── Alias direct: assessment-dosen ────────────────────────────
        Route::prefix("assessment-dosen")
            ->middleware(["throttle:60,1"])
            ->group(function () {
                Route::get("/check", [AssessmentDosenController::class, "checkStatus"]);
                Route::get("/status", [AssessmentDosenController::class, "checkStatus"]);
                Route::get("/check/{code}", [AssessmentDosenController::class, "checkStatus"]);
                Route::get("/", [AssessmentDosenController::class, "getAssignments"]);
                Route::get("/show", [AssessmentDosenController::class, "getAssignments"]);
                Route::get("/assignments", [AssessmentDosenController::class, "getAssignments"]);
                Route::get("/tree", [AssessmentDosenController::class, "getAssignments"]);
                Route::get("/{code}", [AssessmentDosenController::class, "getAssignments"]);
                Route::post("/", [AssessmentDosenController::class, "store"]);
                Route::put("/assign", [AssessmentDosenController::class, "assignDosen"]);
                Route::put("/update", [AssessmentDosenController::class, "assignDosen"]);
                Route::delete("/{code?}", [AssessmentDosenController::class, "destroy"]);
            });


        // ─── SKS Rule ──────────────────────────────────────────────────
        Route::prefix("sks-rule")
            ->middleware(["throttle:60,1"])
            ->group(function () {
                Route::get("/", [SksRuleController::class, "index"]);
                Route::post("/", [SksRuleController::class, "store"]);
                Route::get("/show", [SksRuleController::class, "show"]);
                Route::put("/update", [SksRuleController::class, "update"]);
                Route::delete("/{code?}", [SksRuleController::class, "destroy"]);
            });

        // ─── Master Data Ruangan ──────────────────────────────────────────────
        Route::prefix("ruangan")->group(function () {
            Route::get("/", [RuanganController::class, "index"]);
            Route::get("/show", [RuanganController::class, "show"]);
            Route::post("/", [RuanganController::class, "store"]);
            Route::put("/", [RuanganController::class, "update"]);
            Route::patch("/toggle", [RuanganController::class, "toggleStatus"]);
            Route::delete("/", [RuanganController::class, "destroy"]);

            // Dual support alias path parameter /{code}
            Route::get("/{code}", [RuanganController::class, "show"]);
            Route::put("/{code}", [RuanganController::class, "update"]);
            Route::patch("/{code}/toggle", [RuanganController::class, "toggleStatus"]);
            Route::delete("/{code}", [RuanganController::class, "destroy"]);
        });

        // ─── Master Data Hari ─────────────────────────────────────────────────
        Route::prefix("hari")->group(function () {
            Route::get("/", [HariController::class, "index"]);
            Route::get("/show", [HariController::class, "show"]);
            Route::put("/", [HariController::class, "update"]);
            Route::patch("/toggle", [HariController::class, "toggleStatus"]);

            // Dual support alias path parameter /{code}
            Route::get("/{code}", [HariController::class, "show"]);
            Route::put("/{code}", [HariController::class, "update"]);
            Route::patch("/{code}/toggle", [HariController::class, "toggleStatus"]);
        });

        // ─── Penjadwalan Kelas Kuliah ─────────────────────────────────────────
        Route::prefix("jadwal-kelas")->group(function () {
            Route::get("/", [JadwalKelasController::class, "index"]);
            Route::get("/status-kelas", [JadwalKelasController::class, "statusKelas"]);
            Route::get("/show", [JadwalKelasController::class, "show"]);
            Route::post("/", [JadwalKelasController::class, "store"]);
            Route::put("/", [JadwalKelasController::class, "update"]);
            Route::post("/copy", [JadwalKelasController::class, "copy"]);
            Route::delete("/", [JadwalKelasController::class, "destroy"]);

            // Filter sub-resource
            Route::get("/kelas", [JadwalKelasController::class, "getByKelas"]);
            Route::get("/kelas/{code}", [JadwalKelasController::class, "getByKelas"]);
            Route::get("/ruangan", [JadwalKelasController::class, "getByRuangan"]);
            Route::get("/ruangan/{code}", [JadwalKelasController::class, "getByRuangan"]);
            Route::get("/hari", [JadwalKelasController::class, "getByHari"]);
            Route::get("/hari/{code}", [JadwalKelasController::class, "getByHari"]);

            // Dual support alias path parameter /{code}
            Route::get("/{code}", [JadwalKelasController::class, "show"]);
            Route::put("/{code}", [JadwalKelasController::class, "update"]);
            Route::delete("/{code}", [JadwalKelasController::class, "destroy"]);
            Route::post("/{code}/copy", [JadwalKelasController::class, "copy"]);
        });

        // ─── Audit Feeder PDDIKTI ─────────────────────────────────────────────
        Route::prefix("feeder")->group(function () {
            Route::get("status", [AuditFeederController::class, "status"]);

            // Gaya Master Data Umum (?code= atau ?nim=)
            Route::get("pull/kelas", [AuditFeederController::class, "pullKelas"]);
            Route::get("audit/kelas", [AuditFeederController::class, "auditKelas"]);
            Route::get("pull/mahasiswa", [AuditFeederController::class, "pullMahasiswa"]);
            Route::get("audit/mahasiswa", [AuditFeederController::class, "auditMahasiswa"]);

            // Dual support alias path parameter /{code} dan /{nim}
            Route::get("pull/kelas/{code}", [AuditFeederController::class, "pullKelas"]);
            Route::get("audit/kelas/{code}", [AuditFeederController::class, "auditKelas"]);
            Route::get("pull/mahasiswa/{nim}", [AuditFeederController::class, "pullMahasiswa"]);
            Route::get("audit/mahasiswa/{nim}", [AuditFeederController::class, "auditMahasiswa"]);
        });

        // ─── Kuisioner ────────────────────────────────────────────────────────
        Route::prefix("kuisioner")->middleware(["throttle:60,1"])->group(function () {
            Route::get("periode", [StaffKuisionerController::class, "indexPeriode"]);
            Route::patch("periode/toggle", [StaffKuisionerController::class, "togglePeriode"]);

            Route::get("kategori", [StaffKuisionerController::class, "indexKategori"]);
            Route::post("kategori", [StaffKuisionerController::class, "storeKategori"]);
            Route::put("kategori", [StaffKuisionerController::class, "updateKategori"]);
            Route::patch("kategori/toggle", [StaffKuisionerController::class, "toggleKategori"]);
            Route::delete("kategori", [StaffKuisionerController::class, "destroyKategori"]);

            Route::get("pertanyaan", [StaffKuisionerController::class, "indexPertanyaan"]);
            Route::post("pertanyaan", [StaffKuisionerController::class, "storePertanyaan"]);
            Route::put("pertanyaan", [StaffKuisionerController::class, "updatePertanyaan"]);
            Route::patch("pertanyaan/toggle", [StaffKuisionerController::class, "togglePertanyaan"]);
            Route::delete("pertanyaan", [StaffKuisionerController::class, "destroyPertanyaan"]);

            Route::get("rekap", [StaffKuisionerController::class, "rekap"]);
        });
    });
