<?php

namespace App\Enums;

/**
 * Jenis layanan = "Tujuan permohonan" (masukan Balai 25 Nov 2026).
 * - Pengguna jasa memilih saat mengajukan: Ekspor (Test Result), Uji Mandiri, Uji Banding, Surveilen, Monitoring, Uji Ulang (16 Des), Pengujian Eksternal (3 Des).
 * - Petugas (Operator/Admin Lab) tetap dapat menggantinya saat registrasi, termasuk ke Uji Profisiensi.
 * Ekspor dan Uji Mandiri dibayar di awal (billing SIMPONI sebelum diuji); Monitoring, Uji Profisiensi, dan Uji Banding gratis (Balai 16 Des);
 * Surveilen, Uji Ulang, dan Pengujian Eksternal dibayar di belakang.
 */
enum JenisBayar: string
{
    case TestResult = 'TEST_RESULT';
    case Mandiri = 'MANDIRI';
    case UjiBanding = 'UJI_BANDING';
    case Surveilen = 'SURVEILEN';
    case Monitoring = 'MONITORING';
    case UjiProfisiensi = 'UJI_PROFISIENSI';
    case UjiUlang = 'UJI_ULANG';
    case Eksternal = 'EKSTERNAL';

    public function label(): string
    {
        return match ($this) {
            self::TestResult => 'Ekspor (Test Result)',
            self::Mandiri => 'Uji Mandiri',
            self::UjiBanding => 'Uji Banding',
            self::Surveilen => 'Surveilen',
            self::Monitoring => 'Monitoring',
            self::UjiProfisiensi => 'Uji Profisiensi',
            self::UjiUlang => 'Uji Ulang',
            self::Eksternal => 'Pengujian Eksternal',
        };
    }

    /** @return self[] pilihan pengguna jasa saat mengajukan permohonan. */
    public static function pilihanPengguna(): array
    {
        return [self::TestResult, self::Mandiri, self::UjiBanding, self::Surveilen, self::Monitoring, self::UjiUlang, self::Eksternal];
    }

    /** @return self[] pilihan saat petugas (Operator/Admin Lab) memasukkan permohonan. */
    public static function pilihanPetugas(): array
    {
        return [self::Surveilen, self::Monitoring, self::UjiProfisiensi, self::Eksternal];
    }

    /** @return self[] layanan tanpa pembayaran sama sekali (Balai 16 Des: Monitoring, Uji Profisiensi, dan Uji Banding gratis). */
    public static function tanpaBayar(): array
    {
        return [self::Monitoring, self::UjiProfisiensi, self::UjiBanding];
    }

    public function gratis(): bool
    {
        return in_array($this, self::tanpaBayar(), true);
    }

    /** @return self[] layanan yang dibayar sebelum sampel diuji. */
    public static function bayarAwal(): array
    {
        return [self::TestResult, self::Mandiri];
    }

    /** @return self[] semua jenis yang bisa ditetapkan petugas saat registrasi. */
    public static function pilihan(): array
    {
        return self::cases();
    }

    /**
     * Awalan kode sampel (SP = surat pengajuan) sesuai buku sampel lab, mis. SP.E/251126.01.
     * Terkonfirmasi dari dokumen Balai: E, M, S, PE. Lainnya sementara, menunggu konfirmasi Balai.
     */
    public function kodeSurat(): string
    {
        return match ($this) {
            self::TestResult => 'SP.E',
            self::Mandiri => 'SP.M',
            self::UjiBanding => 'SP.UB',
            self::Surveilen => 'SP.S',
            self::Monitoring => 'SP.MN',
            self::UjiProfisiensi => 'SP.UP',
            self::UjiUlang => 'SP.UU', // sementara: kode Uji Ulang belum ditetapkan Balai (Zoom 16 Des)
            self::Eksternal => 'SP.PE',
        };
    }

    public function keterangan(): string
    {
        return match (true) {
            $this->gratis() => 'Gratis, tanpa pembayaran',
            $this->bayarDiAwal() => 'Bayar di awal, sebelum sampel diuji',
            default => 'Dibayar di belakang, setelah LHP disahkan',
        };
    }

    /** Penjelasan singkat di form pengajuan. */
    public function penjelasan(): string
    {
        return match ($this) {
            self::TestResult => 'Hasil uji untuk keperluan ekspor',
            self::Mandiri => 'Pengujian atas kemauan sendiri',
            self::UjiBanding => 'Pembanding hasil uji laboratorium lain, tanpa biaya',
            default => $this->keterangan(),
        };
    }

    /** true = tagihan dibayar sebelum sampel diuji. */
    public function bayarDiAwal(): bool
    {
        return in_array($this, self::bayarAwal(), true);
    }

    /** Tujuan distribusi yang dicetak di LHP mengikuti jenis layanan. */
    public function tujuan(): Tujuan
    {
        return $this === self::TestResult ? Tujuan::Ekspor : Tujuan::Domestik;
    }
}
