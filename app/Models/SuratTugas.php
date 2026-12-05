<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Surat tugas pengujian untuk satu bidang/lab, ditujukan kepada Penyelia bidang tersebut. */
class SuratTugas extends Model
{
    protected $table = 'surat_tugas';

    protected $guarded = ['id'];

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class);
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    public function penyelia(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penyelia_id');
    }

    /**
     * Pilihan penanda tangan surat tugas (Zoom 3 Des): hanya Bu Dyah dan Pak Rudi Barmara, masing-masing dengan NIP-nya.
     *
     * @return array<string, array{nama: string, nip: string}>
     */
    public static function pilihanPenanda(): array
    {
        $pilihan = [];
        foreach (preg_split('/\R/',Setting::get('ttd_surat_tugas')) ?: [] as $i => $baris) {
            [$nama, $nip] = array_map('trim', explode('|', $baris, 2) + [1 => '']);
            if ($nama !== '') {
                $pilihan['s'.($i + 1)] = ['nama' => $nama, 'nip' => $nip];
            }
        }

        return $pilihan;
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
