<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zoom 16 Des: tanggal pengujian dihitung sejak penyelia menugaskan analis, bukan sejak surat tugas. Data lama kosong = tetap tanggal masuk lab. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tahap_lab', fn (Blueprint $t) => $t->timestamp('mulai_uji_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('tahap_lab', fn (Blueprint $t) => $t->dropColumn('mulai_uji_at'));
    }
};
