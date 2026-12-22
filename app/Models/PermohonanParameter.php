<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Parameter yang diminta pada satu permohonan, beserta jumlah pengujian dan hasilnya (masuk ke LHP). */
class PermohonanParameter extends Model
{
    protected $table = 'permohonan_parameter';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer', 'tarif' => 'integer', 'lama_uji_hari' => 'integer', 'akreditasi' => 'boolean',
            'memenuhi' => 'boolean', 'diinput_at' => 'datetime', 'lembar_kerja' => 'array', 'panelis' => 'array',
        ];
    }

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class);
    }

    public function produk(): BelongsTo
    {
        return $this->belongsTo(PermohonanProduk::class, 'produk_id');
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    /** Analis yang ditugaskan penyelia (disposisi). */
    public function analis(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analis_id');
    }

    public function penginput(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diinput_oleh');
    }

    /** Zoom 10 Des: hasil berpangkat (mis. 2,5 x 10⁴ kol/g) hanya ada di ALT dan Staphylococcus aureus; tombol x² hanya untuk keduanya. */
    public const KODE_PANGKAT = ['A', 'SA'];

    public function pakaiPangkat(): bool
    {
        return in_array($this->kode, self::KODE_PANGKAT, true) || (bool) preg_match('/lempeng total|staphylococcus aureus/i', (string) $this->nama);
    }

    /** Zoom 16 Des: hasil yang persyaratannya Negatif/25 g (E. coli ISO 16649-3, Salmonella, Vibrio cholerae, Listeria) dipilih, tidak diketik. */
    public const PILIHAN_NEGATIF = ['Negatif/25 g', 'Positif/25 g'];

    public const KODE_NEGATIF = ['E1', 'S', 'VC', 'LM'];

    /** @return string[] pilihan hasil, atau kosong bila hasilnya diketik */
    public function pilihanHasil(): array
    {
        return in_array($this->kode, self::KODE_NEGATIF, true) ? self::PILIHAN_NEGATIF : [];
    }

    /** Hasil dinilai 6 panelis, bukan satu analis. */
    public function organoleptik(): bool
    {
        return $this->bidang === Lab::ORGANOLEPTIK;
    }

    public function sudahDiisi(): bool
    {
        return $this->hasil !== null && $this->memenuhi !== null;
    }

    public function subtotal(): int
    {
        return $this->tarif * $this->jumlah;
    }
}
