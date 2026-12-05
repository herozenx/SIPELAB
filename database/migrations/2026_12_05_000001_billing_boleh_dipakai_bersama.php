<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Zoom 3 Des: satu kode billing SIMPONI boleh dipakai beberapa permohonan (mis. beberapa sampel dibayar sekaligus). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permohonan', function (Blueprint $t) {
            $t->dropUnique(['kode_billing']);
            $t->index('kode_billing');
        });
    }

    public function down(): void
    {
        Schema::table('permohonan', function (Blueprint $t) {
            $t->dropIndex(['kode_billing']);
            $t->unique('kode_billing');
        });
    }
};
