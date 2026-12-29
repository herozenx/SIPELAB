<?php

namespace App\Models;

use App\Enums\JenisBayar;
use App\Enums\Status;
use App\Enums\Tujuan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Permohonan extends Model
{
    protected $table = 'permohonan';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'tujuan' => Tujuan::class,
            'jenis_bayar' => JenisBayar::class,
            'jumlah_sampel' => 'integer',
            'tagihan' => 'integer',
            'no_agenda' => 'integer',
            'tahun_agenda' => 'integer',
            'masuk_lab_at' => 'datetime',
            'target_selesai_at' => 'datetime',
            'diterima_at' => 'datetime',
            'billing_at' => 'datetime',
            'billing_kedaluwarsa_at' => 'datetime',
            'dibayar_at' => 'datetime',
            'pemohon_setuju_at' => 'datetime',
            'kaji_ulang' => 'array',
            'data_dicek_at' => 'datetime',
        ];
    }

    /** Permohonan milik perusahaan pengguna jasa (diajukan admin perusahaan atau operatornya). */
    public function scopeMilikPerusahaan(\Illuminate\Database\Eloquent\Builder $q, User $u): \Illuminate\Database\Eloquent\Builder
    {
        return $q->whereIn('user_id', User::query()->sePerusahaan($u)->select('id'));
    }

    public function pemohon(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Pelanggan yang dicetak di LHP: diisi petugas, PT lain yang dipilih pengguna jasa, atau instansi/nama akun pemohon. */
    public function namaPelanggan(): string
    {
        return (string) ($this->pelanggan ?: ($this->pemohon?->instansi ?: $this->pemohon?->nama));
    }

    /** Nama personel yang dihubungi: hasil koreksi Admin Lab, atau nama akun pemohon. Kosong bila dimasukkan petugas. */
    public function namaKontak(): string
    {
        return (string) ($this->kontak_nama ?: ($this->diinputPetugas() ? '' : $this->pemohon?->nama));
    }

    public function teleponKontak(): string
    {
        return (string) ($this->pelanggan_telepon ?: ($this->diinputPetugas() ? '' : $this->pemohon?->telepon));
    }

    public function pengecekData(): BelongsTo
    {
        return $this->belongsTo(User::class, 'data_dicek_oleh');
    }

    public function tandaTangan(): HasMany
    {
        return $this->hasMany(TandaTangan::class);
    }

    public function pilihanPenyelia(): HasMany
    {
        return $this->hasMany(TandaTangan::class)->select(['id', 'permohonan_id', 'jenis'])->where('jenis', 'like', 'LAB%')->orderBy('id');
    }

    /** Tanda tangan yang digambar di layar; null untuk permohonan sebelum fitur ini. */
    public function ttd(string $jenis): ?string
    {
        return $this->tandaTangan->firstWhere('jenis', $jenis)?->gambar;
    }

    /**
     * Kesimpulan kaji ulang yang dicentang di FPPCU. Lab internal dan eksternal boleh dua-duanya (Zoom 16 Des).
     *
     * @return string[] kunci Workflow::KESIMPULAN
     */
    public function kesimpulanKaji(): array
    {
        $kaji = $this->kaji_ulang ?? [];
        if (empty($kaji['lab_uji'])) {
            return array_filter([$kaji['kesimpulan'] ?? null]);
        }

        return array_map(fn ($l) => $l === 'eksternal' ? 'eksternal' : 'dapat', $kaji['lab_uji']);
    }

    /** true = permohonan dimasukkan petugas Balai atas nama pelanggan (bukan diajukan pengguna jasa). */
    public function diinputPetugas(): bool
    {
        return $this->pelanggan !== null && $this->pemohon?->role !== \App\Enums\Role::PenggunaJasa;
    }

    public function labSaatIni(): BelongsTo
    {
        return $this->belongsTo(Lab::class, 'current_lab_id');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diterima_oleh');
    }

    /** Petugas Penerima Contoh Uji yang dicetak: isian saat registrasi; data lama memakai akun yang meregistrasi. */
    public function namaPenerima(): string
    {
        return (string) ($this->penerima_nama ?: $this->penerima?->nama);
    }

    /** Petugas Penerima Contoh Uji (PPC) sesuai SK KEP.80 Lampiran 1 bagian IV.C.1). */
    public const PETUGAS_PENERIMA = ['Bimantyo Brojo Negoro, S.Pi', 'Umi Faristin, A.Md.Pi', 'Wildan Herlambang, S.M'];

    /**
     * Nama personel Balai (akun staf aktif) sebagai pilihan isian nama petugas di surat.
     * Nama boleh juga diketik bebas untuk petugas yang tidak punya akun.
     *
     * @return \Illuminate\Support\Collection<int, string>
     */
    public static function pilihanPersonel(): \Illuminate\Support\Collection
    {
        return User::query()->where('aktif', true)
            ->whereNotIn('role', [\App\Enums\Role::PenggunaJasa->value, \App\Enums\Role::Superadmin->value])
            ->orderBy('nama')->pluck('nama')->unique()->values();
    }

    /** Produk/jenis sampel dalam permohonan ini (minimal satu). */
    public function produk(): HasMany
    {
        return $this->hasMany(PermohonanProduk::class)->orderBy('urut');
    }

    /** Parameter yang diminta beserta hasil ujinya. */
    public function parameter(): HasMany
    {
        return $this->hasMany(PermohonanParameter::class)->orderBy('id');
    }

    /** Hasil uji format lama (satu hasil per lab), dipakai LHU yang terbit sebelum revisi 2. */
    public function hasil(): HasMany
    {
        return $this->hasMany(HasilUji::class);
    }

    public function dokumen(): HasMany
    {
        return $this->hasMany(Dokumen::class);
    }

    public function lhu(): HasOne
    {
        return $this->hasOne(Lhu::class);
    }

    public function riwayat(): HasMany
    {
        return $this->hasMany(StatusLog::class)->orderBy('id');
    }

    /** Tahapan pengujian per lab (norma waktu & analis yang menangani). */
    public function tahap(): HasMany
    {
        return $this->hasMany(TahapLab::class)->orderBy('id');
    }

    /** Tanggal pengujian (Zoom 16 Des): saat penyelia pertama menugaskan analis; tanpa penugasan memakai tanggal masuk lab. */
    public function mulaiUji(): ?\Illuminate\Support\Carbon
    {
        return $this->tahap->min('mulai_uji_at') ?? $this->tahap->min('masuk_at');
    }

    public function suratTugas(): HasMany
    {
        return $this->hasMany(SuratTugas::class)->orderBy('id');
    }

    public function persetujuan(): HasMany
    {
        return $this->hasMany(Persetujuan::class)->orderBy('id');
    }

    public function pengembalian(): HasMany
    {
        return $this->hasMany(Pengembalian::class)->orderBy('id');
    }

    /** Tahap di lab yang masih berjalan (salah satunya, untuk tampilan ringkas). */
    public function tahapAktif(): HasOne
    {
        return $this->hasOne(TahapLab::class)->whereNull('selesai_at')->latestOfMany();
    }

    /** Kode yang dikenal petugas: kode sampel bila sudah mulai diuji, selain itu nomor permohonan. */
    public function kodeTampil(): string
    {
        return $this->kode_sampel ?: (string) $this->kode;
    }

    /** Bayar di awal: Ekspor dan Uji Mandiri. */
    public function mandiri(): bool
    {
        return ($this->jenis_bayar ?? JenisBayar::Mandiri)->bayarDiAwal();
    }

    /** Selain Ekspor dan Uji Mandiri: dibayar di belakang, atau gratis. */
    public function eksternal(): bool
    {
        return ! $this->mandiri();
    }

    public function lhpTerbit(): bool
    {
        return $this->lhu?->nomor !== null;
    }

    /** Monitoring, Uji Profisiensi, dan Uji Banding: tanpa billing, LHP langsung selesai setelah disahkan. */
    public function gratis(): bool
    {
        return (bool) $this->jenis_bayar?->gratis();
    }

    /** Tahap pembayaran setelah LHP disahkan (layanan non-Mandiri). */
    public function menungguPelunasan(): bool
    {
        return $this->status->tahapBayar() && $this->lhpTerbit();
    }

    /** @return \Illuminate\Support\Collection<int, int> id lab yang terlibat (punya parameter). */
    public function labTerlibat()
    {
        return $this->parameter->pluck('lab_id')->unique()->values();
    }
}
