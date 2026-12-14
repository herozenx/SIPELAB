<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Produk/jenis sampel dalam satu permohonan. Sesuai buku sampel: satu perusahaan yang menguji
 * beberapa produk di hari yang sama memakai satu kode (SP.x/DDMMYY.NN) dengan akhiran A, B, C...,
 * satu nomor agenda, dan satu nomor LHP (satu halaman per produk).
 */
class PermohonanProduk extends Model
{
    protected $table = 'permohonan_produk';

    protected $guarded = ['id'];

    /** Pilihan Titik Uji / Sampling Point di FPPCU (FL/OK/SUB II/8.5.2.a). */
    public const TITIK_UJI = ['1', '3', '5', '9'];

    /** @return list<string> Titik uji yang dipilih, mis. ['1', '5']. */
    public function titikUji(): array
    {
        return array_values(array_filter(explode(',', (string) $this->titik_uji)));
    }

    protected function casts(): array
    {
        return ['urut' => 'integer', 'jumlah' => 'integer', 'organ_otot' => 'boolean', 'organ_utuh' => 'boolean'];
    }

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class);
    }

    public function parameter(): HasMany
    {
        return $this->hasMany(PermohonanParameter::class, 'produk_id')->orderBy('id');
    }

    /** Akhiran kode produk ke-n bila permohonan berisi lebih dari satu produk: A, B, C, ... */
    public static function akhiran(int $urut): string
    {
        return chr(64 + $urut);
    }
}
