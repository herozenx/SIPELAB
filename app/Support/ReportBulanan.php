<?php

namespace App\Support;

use App\Enums\Status;
use App\Models\Permohonan;
use Illuminate\Support\Carbon;

/**
 * Report bulanan hasil uji (contoh Balai: "07. Data MM Semester II MUTU 2026.xlsx", grup LHP 14 Des).
 * Terisi otomatis dari data yang sudah ada: sampel masuk ke bulan tanggal diterimanya, urut nomor agenda
 * seperti Agenda Preparasi. Satu nomor per contoh uji (produk), parameternya berderet di bawahnya.
 */
final class ReportBulanan
{
    public const KOLOM = ['No', 'Jenis sampel', 'Parameter uji', 'Metode uji', 'Hasil uji', 'Tindaklanjut hasil Positif'];

    /** Lebar kolom sheet Juli26 file Balai. */
    public const LEBAR = [4, 42, 31.4, 21.4, 41.1, 28.6];

    public const TINDAK_LANJUT = 'Dilaporkan ke UPI Terkait';

    /** Nama instansi mengikuti LHP (PPMHKP), disetujui 14 Des; file contoh Balai masih memakai nama lama KIPM. */
    public const NAMA_LAB = 'Laboratorium Uji Balai PPMHKP Surabaya II';

    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Juli', 'Ags', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Nama sheet seperti file Balai: Juli26, Ags26, ... */
    public static function namaSheet(Carbon $bulan): string
    {
        return self::BULAN[$bulan->month - 1].$bulan->format('y');
    }

    /** "Semester II /2026" */
    public static function semester(Carbon $bulan): string
    {
        return 'Semester '.($bulan->month <= 6 ? 'I' : 'II').' /'.$bulan->year;
    }

    /**
     * Baris laporan satu bulan.
     *
     * @return list<array{no:int, jenis:string, parameter:list<array{nama:string, metode:string, hasil:string, tindak:string}>}>
     */
    public static function data(Carbon $bulan): array
    {
        $rows = Permohonan::query()->whereNotNull('kode_sampel')
            ->where('status', '!=', Status::Ditolak->value)
            ->whereBetween('diterima_at', [$bulan->copy()->startOfMonth(), $bulan->copy()->endOfMonth()])
            ->with(['produk', 'parameter.lab'])->orderBy('no_agenda')->orderBy('id')->get();

        $hasil = [];
        foreach ($rows as $p) {
            $produk = $p->produk->isNotEmpty() ? $p->produk->values() : collect([(object) ['id' => null, 'kode' => null, 'nama' => $p->nama_sampel]]);
            foreach ($produk as $n => $pr) {
                $param = ($pr->id ? $p->parameter->where('produk_id', $pr->id) : $p->parameter)
                    ->sortBy(fn ($x) => [$x->lab?->urutan, $x->id])->values();
                if ($param->isEmpty()) {
                    continue;
                }
                // Kode seperti Agenda Preparasi: produk pertama memakai kode sampel, berikutnya kode produk (.02B, .02C).
                $kode = $n === 0 ? (string) $p->kode_sampel : (string) ($pr->kode ?: $p->kode_sampel);
                $hasil[] = [
                    'no' => count($hasil) + 1,
                    'jenis' => trim(mb_strtoupper((string) $pr->nama).($kode !== '' ? ' ('.$kode.')' : '')),
                    'parameter' => $param->map(fn ($x) => [
                        'nama' => (string) $x->nama,
                        // Tanda * = parameter belum terakreditasi, seperti di LHP dan file Balai.
                        'metode' => trim((string) $x->metode).(! $x->akreditasi && ! str_ends_with(trim((string) $x->metode), '*') ? '*' : ''),
                        'hasil' => (string) $x->hasil,
                        'tindak' => $x->memenuhi === false ? self::TINDAK_LANJUT : '',
                    ])->all(),
                ];
            }
        }

        return $hasil;
    }

    /** Tambahkan satu sheet bulan. Seperti file Balai, judul laporan hanya di sheet pertama. */
    public static function tulis(Xlsx $xlsx, Carbon $bulan, string $namaLab, bool $judul = true): void
    {
        $baris = $judul ? [
            [['v' => 'Nama Laboratorium : '.$namaLab, 's' => Xlsx::JUDUL]],
            [['v' => 'Laporan semester/tahun : '.self::semester($bulan), 's' => Xlsx::JUDUL]],
            [],
        ] : [];
        $baris[] = array_map(fn ($k) => ['v' => $k, 's' => Xlsx::KEPALA], self::KOLOM);
        $gabung = [];
        foreach (self::data($bulan) as $s) {
            $awal = count($baris) + 1;
            foreach ($s['parameter'] as $i => $x) {
                $baris[] = [
                    ['v' => $i === 0 ? $s['no'] : null, 's' => Xlsx::TENGAH],
                    $i === 0 ? $s['jenis'] : null,
                    $x['nama'], $x['metode'], $x['hasil'], $x['tindak'],
                ];
            }
            $akhir = count($baris);
            if ($akhir > $awal) {
                $gabung[] = "A{$awal}:A{$akhir}";
                $gabung[] = "B{$awal}:B{$akhir}";
            }
        }
        $xlsx->sheet(self::namaSheet($bulan), self::LEBAR, $baris, $gabung);
    }
}
