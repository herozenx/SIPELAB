<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pak Zaki 27 Nov: penandatangan LHP = Rudi Barmara, Dyah Setyawati, Zaki Muhammad Wijaya, Laminem, Nanang,
        // Wiryadi. Sebagian juga penyelia, jadi nama penanda tangan dipilih saat pengesahan (bukan dari akun).
        Schema::table('lhu', function (Blueprint $t) {
            if (! Schema::hasColumn('lhu', 'penanda_nama')) {
                $t->string('penanda_nama', 100)->nullable();
            }
            if (! Schema::hasColumn('lhu', 'penanda_nip')) {
                $t->string('penanda_nip', 30)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('lhu', fn (Blueprint $t) => $t->dropColumn(['penanda_nama', 'penanda_nip']));
    }
};
