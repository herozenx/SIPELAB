<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Tanda tangan yang digambar di layar (PNG data URL), dicetak di Bukti Terima, FPPCU, dan Lembar Disposisi. */
class TandaTangan extends Model
{
    public const PEMOHON = 'PEMOHON';
    public const PENERIMA = 'PENERIMA';
    public const PREPARASI = 'PREPARASI';

    public const UPDATED_AT = null;

    protected $table = 'tanda_tangan';

    protected $guarded = ['id'];

    /** Tanda tangan penyelia di Lembar Disposisi, per akun: satu sampel bisa diuji beberapa lab. */
    public static function penyelia(User $u): string
    {
        return 'PENYELIA-'.$u->id;
    }

    public static function simpan(Permohonan $p, string $jenis, ?string $gambar): void
    {
        if ($gambar !== null && $gambar !== '') {
            static::query()->updateOrCreate(['permohonan_id' => $p->id, 'jenis' => $jenis], ['gambar' => $gambar]);
        }
    }
}
