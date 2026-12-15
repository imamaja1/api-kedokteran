<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perwalian_konsultasi_krs', function (Blueprint $table) {
            $table->bigIncrements('kode_konsultasi_krs');
            $table->char('nim', 11);
            $table->unsignedBigInteger('kode_dosen');
            $table->unsignedSmallInteger('kode_tahun_akademik');
            $table->unsignedTinyInteger('semester');
            $table->date('tanggal_konsultasi');
            $table->string('topik', 255)->nullable();
            $table->text('catatan');
            $table->timestamps();

            $table->index(['nim', 'kode_tahun_akademik'], 'idx_konsultasi_nim_ta');
            $table->index('kode_dosen', 'idx_konsultasi_dosen');

            $table->foreign('nim', 'fk_konsultasi_krs_mahasiswa')
                ->references('nim')
                ->on('mahasiswa')
                ->onUpdate('CASCADE');

            $table->foreign('kode_dosen', 'fk_konsultasi_krs_dosen')
                ->references('kode_dosen')
                ->on('dosen')
                ->onUpdate('CASCADE');

            $table->foreign('kode_tahun_akademik', 'fk_konsultasi_krs_ta')
                ->references('kode_tahun_akademik')
                ->on('tahun_akademik')
                ->onUpdate('CASCADE');
        });
    }

    public function down(): void
    {
        Schema::table('perwalian_konsultasi_krs', function (Blueprint $table) {
            $table->dropForeign('fk_konsultasi_krs_mahasiswa');
            $table->dropForeign('fk_konsultasi_krs_dosen');
            $table->dropForeign('fk_konsultasi_krs_ta');
            $table->dropIndex('idx_konsultasi_nim_ta');
            $table->dropIndex('idx_konsultasi_dosen');
        });

        Schema::dropIfExists('perwalian_konsultasi_krs');
    }
};
