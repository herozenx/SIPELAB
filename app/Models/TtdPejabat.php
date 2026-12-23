<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Gambar tanda tangan penanda tangan surat, dicetak otomatis di FPPCU (Mengetahui) dan Surat Tugas. */
class TtdPejabat extends Model
{
    protected $table = 'ttd_pejabat';

    protected $guarded = ['id'];

    /** Tanda tangan penyelia, satu per orang dan ikut otomatis di semua sampel; coretan lama per sampel dipakai bila belum ada. */
    public static function penyelia(User $u): ?string
    {
        return static::gambar($u->nama) ?? TandaTangan::query()->where('jenis', TandaTangan::penyelia($u))->latest('id')->value('gambar');
    }

    public static function gambar(?string $nama): ?string
    {
        return $nama ? static::query()->where('nama', $nama)->value('gambar') : null;
    }
}
