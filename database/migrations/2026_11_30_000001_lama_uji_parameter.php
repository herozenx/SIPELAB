<?php

use App\Support\ParameterBawaan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pak Zaki 27 Nov: norma waktu mengikuti "rincian waktu maksimal pengujian" per parameter,
        // dihitung sejak tanggal pengujian (sampel masuk lab), bukan sejak input sampel.
        foreach (['parameter_uji', 'permohonan_parameter'] as $tabel) {
            if (! Schema::hasColumn($tabel, 'lama_uji_hari')) {
                Schema::table($tabel, fn (Blueprint $t) => $t->unsignedTinyInteger('lama_uji_hari')->nullable());
            }
        }

        foreach (ParameterBawaan::LAMA_UJI as $kode => $hari) {
            DB::table('parameter_uji')->where('kode', $kode)->whereNull('lama_uji_hari')->update(['lama_uji_hari' => $hari]);
        }

        // Salin ke parameter permohonan yang sudah ada, agar batas tahap yang dibuka ulang ikut aturan baru.
        DB::table('parameter_uji')->whereNotNull('lama_uji_hari')->get(['id', 'lama_uji_hari'])
            ->each(fn ($m) => DB::table('permohonan_parameter')->where('parameter_id', $m->id)->whereNull('lama_uji_hari')
                ->update(['lama_uji_hari' => $m->lama_uji_hari]));
    }

    public function down(): void
    {
        foreach (['parameter_uji', 'permohonan_parameter'] as $tabel) {
            Schema::table($tabel, fn (Blueprint $t) => $t->dropColumn('lama_uji_hari'));
        }
    }
};
