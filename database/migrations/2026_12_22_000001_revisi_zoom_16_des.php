<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi Zoom 16 Des:
 * - tanda_tangan: tanda tangan yang digambar pemohon, petugas penerima, dan petugas preparasi, satu per permohonan;
 *   tabel terpisah supaya daftar permohonan tidak ikut memuat gambarnya.
 * - ttd_pejabat: gambar tanda tangan penanda tangan surat (Bu Dyah, Pak Rudi) yang tercetak otomatis.
 * - permohonan: kontak hasil koreksi dan catatan bahwa data pengguna jasa sudah dicek Admin Lab.
 * - permohonan_parameter.panelis: 6 panelis yang dipilih penyelia Organoleptik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tanda_tangan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('permohonan_id')->constrained('permohonan')->cascadeOnDelete();
            $t->string('jenis', 20);
            $t->longText('gambar');
            $t->timestamp('created_at')->nullable();
            $t->unique(['permohonan_id', 'jenis']);
        });
        Schema::create('ttd_pejabat', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 150)->unique();
            $t->longText('gambar');
            $t->timestamps();
        });
        Schema::table('permohonan', function (Blueprint $t) {
            $t->string('kontak_nama', 100)->nullable();
            $t->timestamp('data_dicek_at')->nullable();
            $t->foreignId('data_dicek_oleh')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::table('permohonan_parameter', function (Blueprint $t) {
            $t->json('panelis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('permohonan_parameter', fn (Blueprint $t) => $t->dropColumn('panelis'));
        Schema::table('permohonan', function (Blueprint $t) {
            $t->dropConstrainedForeignId('data_dicek_oleh');
            $t->dropColumn(['kontak_nama', 'data_dicek_at']);
        });
        Schema::dropIfExists('ttd_pejabat');
        Schema::dropIfExists('tanda_tangan');
    }
};
