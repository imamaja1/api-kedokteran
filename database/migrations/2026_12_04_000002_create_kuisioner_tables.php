<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kuisioner_kategori', function (Blueprint $table) {
            $table->bigIncrements('kode_kategori');
            $table->string('nama_kategori', 150);
            $table->text('deskripsi')->nullable();
            $table->enum('tipe_target', ['umum', 'dosen', 'matakuliah'])->default('umum');
            $table->enum('scope_matakuliah', ['none', 'semua_krs', 'matakuliah_tertentu'])->default('none');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_wajib')->default(true);
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->timestamps();

            $table->index(['is_active', 'urutan'], 'idx_kuisioner_kat_active');
        });

        Schema::create('kuisioner_kategori_matakuliah', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('kode_kategori');
            $table->unsignedInteger('id_matakuliah');
            $table->timestamps();

            $table->unique(['kode_kategori', 'id_matakuliah'], 'uq_kuisioner_kat_mk');

            $table->foreign('kode_kategori', 'fk_kuis_kat_mk_kategori')
                ->references('kode_kategori')
                ->on('kuisioner_kategori')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');

            $table->foreign('id_matakuliah', 'fk_kuis_kat_mk_matakuliah')
                ->references('id_matakuliah')
                ->on('matakuliah')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');
        });

        Schema::create('kuisioner_pertanyaan', function (Blueprint $table) {
            $table->bigIncrements('kode_pertanyaan');
            $table->unsignedBigInteger('kode_kategori');
            $table->text('pertanyaan');
            $table->boolean('is_wajib')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('urutan')->default(1);
            $table->timestamps();

            $table->index(['kode_kategori', 'is_active', 'urutan'], 'idx_kuisioner_pert_kat');

            $table->foreign('kode_kategori', 'fk_kuis_pert_kategori')
                ->references('kode_kategori')
                ->on('kuisioner_kategori')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');
        });

        Schema::create('kuisioner_pengisian', function (Blueprint $table) {
            $table->bigIncrements('kode_pengisian');
            $table->unsignedBigInteger('kode_kategori');
            $table->char('nim', 11);
            $table->unsignedSmallInteger('kode_tahun_akademik');
            $table->unsignedBigInteger('kode_krs_detail')->nullable();
            $table->unsignedBigInteger('kode_dosen')->nullable();
            $table->text('komentar')->nullable();
            $table->timestamp('submitted_at')->useCurrent();
            $table->timestamps();

            $table->index(['nim', 'kode_tahun_akademik', 'kode_kategori'], 'idx_kuis_pengisian_lookup');
            $table->index(['kode_kategori', 'kode_tahun_akademik'], 'idx_kuis_pengisian_rekap');

            $table->foreign('kode_kategori', 'fk_kuis_pengisian_kat')
                ->references('kode_kategori')
                ->on('kuisioner_kategori')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');

            $table->foreign('nim', 'fk_kuis_pengisian_mhs')
                ->references('nim')
                ->on('mahasiswa')
                ->onUpdate('CASCADE');

            $table->foreign('kode_tahun_akademik', 'fk_kuis_pengisian_ta')
                ->references('kode_tahun_akademik')
                ->on('tahun_akademik')
                ->onUpdate('CASCADE');

            $table->foreign('kode_krs_detail', 'fk_kuis_pengisian_krs_det')
                ->references('kode_krs_detail')
                ->on('krs_detail')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');

            $table->foreign('kode_dosen', 'fk_kuis_pengisian_dosen')
                ->references('kode_dosen')
                ->on('dosen')
                ->onUpdate('CASCADE');
        });

        Schema::create('kuisioner_jawaban', function (Blueprint $table) {
            $table->bigIncrements('kode_jawaban');
            $table->unsignedBigInteger('kode_pengisian');
            $table->unsignedBigInteger('kode_pertanyaan');
            $table->unsignedTinyInteger('nilai');
            $table->timestamps();

            $table->unique(['kode_pengisian', 'kode_pertanyaan'], 'uq_kuisioner_jawaban_item');

            $table->foreign('kode_pengisian', 'fk_kuis_jwb_pengisian')
                ->references('kode_pengisian')
                ->on('kuisioner_pengisian')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');

            $table->foreign('kode_pertanyaan', 'fk_kuis_jwb_pertanyaan')
                ->references('kode_pertanyaan')
                ->on('kuisioner_pertanyaan')
                ->onDelete('CASCADE')
                ->onUpdate('CASCADE');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kuisioner_jawaban');
        Schema::dropIfExists('kuisioner_pengisian');
        Schema::dropIfExists('kuisioner_pertanyaan');
        Schema::dropIfExists('kuisioner_kategori_matakuliah');
        Schema::dropIfExists('kuisioner_kategori');
    }
};
