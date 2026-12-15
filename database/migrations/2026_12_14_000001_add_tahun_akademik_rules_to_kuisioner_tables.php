<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tahun_akademik', function (Blueprint $table) {
            $table->enum('status_kuisioner', ['A', 'N'])->default('N')->after('status_kpat');
        });

        Schema::table('kuisioner_kategori', function (Blueprint $table) {
            $table->unsignedSmallInteger('kode_tahun_akademik')->nullable()->after('deskripsi');
            $table->index(['kode_tahun_akademik', 'is_active', 'urutan'], 'idx_kuis_kat_ta');
            $table->foreign('kode_tahun_akademik', 'fk_kuis_kat_ta')
                ->references('kode_tahun_akademik')
                ->on('tahun_akademik')
                ->nullOnDelete()
                ->onUpdate('CASCADE');
        });

        Schema::table('kuisioner_pengisian', function (Blueprint $table) {
            $table->string('target_key', 100)->default('umum')->after('kode_dosen');
        });

        DB::table('kuisioner_pengisian')
            ->orderBy('kode_pengisian')
            ->get(['kode_pengisian', 'kode_krs_detail', 'kode_dosen'])
            ->each(function (object $row): void {
                $targetKey = match (true) {
                    $row->kode_dosen !== null => "dosen:{$row->kode_krs_detail}:{$row->kode_dosen}",
                    $row->kode_krs_detail !== null => "mk:{$row->kode_krs_detail}",
                    default => 'umum',
                };

                DB::table('kuisioner_pengisian')
                    ->where('kode_pengisian', $row->kode_pengisian)
                    ->update(['target_key' => $targetKey]);
            });

        Schema::table('kuisioner_pengisian', function (Blueprint $table) {
            $table->unique(
                ['kode_kategori', 'nim', 'kode_tahun_akademik', 'target_key'],
                'uq_kuis_pengisian_target'
            );
        });
    }

    public function down(): void
    {
        Schema::table('kuisioner_pengisian', function (Blueprint $table) {
            $table->dropUnique('uq_kuis_pengisian_target');
            $table->dropColumn('target_key');
        });

        Schema::table('kuisioner_kategori', function (Blueprint $table) {
            $table->dropForeign('fk_kuis_kat_ta');
            $table->dropIndex('idx_kuis_kat_ta');
            $table->dropColumn('kode_tahun_akademik');
        });

        Schema::table('tahun_akademik', function (Blueprint $table) {
            $table->dropColumn('status_kuisioner');
        });
    }
};
