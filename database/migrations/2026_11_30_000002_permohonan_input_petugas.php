<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Masukan Balai 30 Nov (Amidya): Admin Lab/Administrator dapat memasukkan permohonan surveilen dll.
        // Pelanggannya (UPI/instansi) belum tentu punya akun, jadi nama & kontaknya disimpan di permohonan.
        Schema::table('permohonan', function (Blueprint $t) {
            if (! Schema::hasColumn('permohonan', 'pelanggan')) {
                $t->string('pelanggan', 150)->nullable();
            }
            if (! Schema::hasColumn('permohonan', 'pelanggan_telepon')) {
                $t->string('pelanggan_telepon', 30)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('permohonan', fn (Blueprint $t) => $t->dropColumn(['pelanggan', 'pelanggan_telepon']));
    }
};
