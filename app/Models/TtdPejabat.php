<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Gambar tanda tangan penanda tangan surat, dicetak otomatis di FPPCU (Mengetahui) dan Surat Tugas. */
class TtdPejabat extends Model
{
    protected $table = 'ttd_pejabat';

    protected $guarded = ['id'];

    public static function gambar(?string $nama): ?string
    {
        return $nama ? static::query()->where('nama', $nama)->value('gambar') : null;
    }
}
