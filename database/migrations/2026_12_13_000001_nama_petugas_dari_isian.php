<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nama petugas yang dicetak di surat diambil dari isian, bukan dari akun yang login (permintaan Balai, Zoom 10 Des):
 * Petugas Penerima Contoh Uji (FPPCU, Bukti Terima) dan Petugas Preparasi (Lembar Disposisi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permohonan', function (Blueprint $t) {
            $t->string('penerima_nama', 150)->nullable()->after('diterima_oleh');
            $t->string('petugas_preparasi', 150)->nullable()->after('penerima_nama');
        });
    }

    public function down(): void
    {
        Schema::table('permohonan', fn (Blueprint $t) => $t->dropColumn(['penerima_nama', 'petugas_preparasi']));
    }
};
