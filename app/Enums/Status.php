<?php

namespace App\Enums;

/**
 * Alur permohonan.
 * Mandiri  : Diajukan -> Diterima (registrasi sampel) -> Menunggu billing -> Menunggu pembayaran -> Cek pembayaran -> Siap uji (surat tugas)
 *            -> Preparasi -> Di lab -> Paraf penyelia -> Validasi Administrator -> Paraf Admin Lab -> Pengesahan -> Selesai.
 * Lainnya  : Diajukan -> Diterima -> Siap uji -> Preparasi -> Di lab -> Paraf penyelia -> Validasi -> Paraf Admin Lab -> Pengesahan
 *            -> Menunggu billing -> Menunggu pembayaran -> Cek pembayaran -> Selesai (bayar di belakang).
 */
enum Status: string
{
    case Diajukan = 'DIAJUKAN';
    case Ditolak = 'DITOLAK';
    case Diterima = 'DITERIMA';
    case MenungguBilling = 'MENUNGGU_BILLING';
    case MenungguPembayaran = 'MENUNGGU_PEMBAYARAN';
    case MenungguKonfirmasiBayar = 'MENUNGGU_KONFIRMASI_BAYAR';
    case SiapUji = 'SIAP_UJI';
    case Preparasi = 'PREPARASI';
    case DiLab = 'DI_LAB';
    case MenungguPemeriksaan = 'MENUNGGU_PEMERIKSAAN';
    case MenungguParaf = 'MENUNGGU_PARAF';
    case MenungguParafAdmin = 'MENUNGGU_PARAF_ADMIN';
    case MenungguPengesahan = 'MENUNGGU_PENGESAHAN';
    case Selesai = 'SELESAI';

    /** Label untuk petugas Balai. */
    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Menunggu Verifikasi',
            self::Ditolak => 'Ditolak',
            self::Diterima => 'Menunggu Registrasi sampel',
            self::MenungguBilling => 'Menunggu Kode Billing',
            self::MenungguPembayaran => 'Menunggu Pembayaran',
            self::MenungguKonfirmasiBayar => 'Cek Pembayaran',
            self::SiapUji => 'Menunggu Surat Tugas',
            self::Preparasi => 'Preparasi Sampel',
            self::DiLab => 'Sedang Diuji',
            self::MenungguPemeriksaan => 'Validasi Hasil',
            self::MenungguParaf => 'Menunggu Paraf Penyelia',
            self::MenungguParafAdmin => 'Menunggu Paraf Admin Lab',
            self::MenungguPengesahan => 'Validasi Akhir',
            self::Selesai => 'LHP Selesai',
        };
    }

    /** Label untuk pengguna jasa: tahapan internal lab diringkas menjadi "Sedang diproses/pengujian". */
    public function labelPengguna(): string
    {
        return match ($this) {
            self::Diajukan => 'Menunggu Verifikasi',
            self::Ditolak => 'Ditolak',
            self::Diterima => 'Diterima',
            self::MenungguBilling => 'Menunggu Kode Billing',
            self::MenungguPembayaran => 'Menunggu Pembayaran',
            self::MenungguKonfirmasiBayar => 'Pembayaran Sedang Diperiksa',
            self::SiapUji, self::Preparasi, self::DiLab => 'Sedang Diproses',
            self::MenungguPemeriksaan, self::MenungguParaf, self::MenungguParafAdmin, self::MenungguPengesahan => 'Penyusunan LHP',
            self::Selesai => 'LHP Selesai',
        };
    }

    /** Nada warna badge: info | wait | lab | ok | bad */
    public function tone(): string
    {
        return match ($this) {
            self::Diajukan, self::Diterima, self::MenungguBilling, self::MenungguKonfirmasiBayar,
            self::MenungguPemeriksaan, self::MenungguParaf, self::MenungguParafAdmin, self::MenungguPengesahan => 'wait',
            self::MenungguPembayaran => 'info',
            self::SiapUji, self::Preparasi, self::DiLab => 'lab',
            self::Selesai => 'ok',
            self::Ditolak => 'bad',
        };
    }

    /** Tahap penyusunan LHP: hasil sudah lengkap, belum disahkan. Proses bisa dikembalikan ke lab. */
    public function tahapLhp(): bool
    {
        return in_array($this, [self::MenungguParaf, self::MenungguPemeriksaan, self::MenungguParafAdmin, self::MenungguPengesahan], true);
    }

    public function tahapBayar(): bool
    {
        return in_array($this, [self::MenungguBilling, self::MenungguPembayaran, self::MenungguKonfirmasiBayar], true);
    }
}
