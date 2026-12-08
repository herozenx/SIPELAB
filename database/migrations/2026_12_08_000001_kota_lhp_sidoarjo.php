<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Zoom 3 Des: kota penerbitan LHP Sidoarjo. Database lama masih menyimpan Surabaya dari migrasi 24 Nov. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'kota_lhp')->where('value', 'Surabaya')->update(['value' => 'Sidoarjo']);
        cache()->forget('sipelab.settings');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'kota_lhp')->where('value', 'Sidoarjo')->update(['value' => 'Surabaya']);
        cache()->forget('sipelab.settings');
    }
};
