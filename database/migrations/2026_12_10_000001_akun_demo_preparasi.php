<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Akun demo Penyelia Preparasi (peran baru Zoom 3 Des) untuk database demo yang diisi sebelum peran itu ada.
 * Hanya dibuat bila akun demo lain sudah ada; kata sandinya disalin dari operator@lab.local agar sama dengan akun demo lain.
 */
return new class extends Migration
{
    public function up(): void
    {
        $contoh = DB::table('users')->where('email', 'operator@lab.local')->value('password');
        if (! $contoh || DB::table('users')->where('email', 'preparasi@lab.local')->exists()) {
            return;
        }
        DB::table('users')->insert([
            'nama' => 'Penyelia Preparasi', 'email' => 'preparasi@lab.local', 'password' => $contoh,
            'role' => 'preparasi', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Akun dibiarkan: bisa saja sudah dipakai untuk mengisi agenda preparasi.
    }
};
