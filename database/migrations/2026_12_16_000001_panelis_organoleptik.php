<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panelis Standar Organoleptik sesuai SK KEP.80/KPA/BPPMHKP.SBY.II/TU.110/VI/2026 (16 Des): sebagian besar panelis
 * terdaftar di lab lain, jadi cukup ditandai di akunnya supaya bisa dipilih di disposisi analis Organoleptik.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('panelis_organoleptik')->default(false)->after('lab_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('panelis_organoleptik'));
    }
};
