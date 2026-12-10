<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Titik Uji per produk seperti kolom "Titik Uji / Sampling Point" di FPPCU (FL/OK/SUB II/8.5.2.a), mis. "01,05". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permohonan_produk', fn (Blueprint $t) => $t->string('titik_uji', 20)->nullable()->after('berat'));
    }

    public function down(): void
    {
        Schema::table('permohonan_produk', fn (Blueprint $t) => $t->dropColumn('titik_uji'));
    }
};
