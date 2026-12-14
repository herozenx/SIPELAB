<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Target Organ di Agenda Preparasi (Zoom 10 Des): dicentang Penyelia Preparasi di web saat preparasi.
 * Tiga kotak: Jar. Otot, Utuh, dan satu kotak kosong yang diisi sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permohonan_produk', function (Blueprint $t) {
            $t->boolean('organ_otot')->default(false)->after('titik_uji');
            $t->boolean('organ_utuh')->default(false)->after('organ_otot');
            $t->string('organ_lain', 60)->nullable()->after('organ_utuh');
        });
    }

    public function down(): void
    {
        Schema::table('permohonan_produk', fn (Blueprint $t) => $t->dropColumn(['organ_otot', 'organ_utuh', 'organ_lain']));
    }
};
