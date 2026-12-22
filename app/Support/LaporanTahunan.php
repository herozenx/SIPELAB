<?php

namespace App\Support;

use App\Enums\JenisBayar;
use App\Enums\Status;
use App\Models\Lhu;
use App\Models\Pengembalian;
use App\Models\Permohonan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Tiga laporan tahunan Balai (file contoh 16 dan 22 Des), terisi otomatis seperti Report Bulanan:
 * - TOTAL PENGUJIAN MUTU: jumlah uji tiap parameter per bulan, dan jumlah permohonan per bulan.
 * - DATA FREKUENSI PENGUJIAN LABORATORIUM: satu sheet per bulan terbit LHP, satu baris per contoh uji.
 * - LHP MELEBIHI BAKU MUTU: hasil yang tidak memenuhi beserta uji ulangnya; sheet FIX = yang tetap tidak memenuhi.
 */
final class LaporanTahunan
{
    public const JENIS = [
        'total' => 'Total Pengujian Mutu',
        'frekuensi' => 'Data Frekuensi Pengujian',
        'melebihi' => 'LHP Melebihi Baku Mutu',
    ];

    private const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** Kolom sheet "Lab": [judul baris 1, judul baris 2, kode parameter, lebar]. Jamur dan Uji Biokimia Bakteri tidak ada di aplikasi. */
    private const KOLOM_TOTAL = [
        ['Jamur', null, [], 8.7], ['Uji Biokimia Bakteri', null, [], 10.6], ['Formalin', null, ['F'], 9.7], ['Histamin', null, ['H'], 10.3],
        ['AOZ', null, ['AOZ'], 6.9], ['AMOZ', null, ['AMOZ'], 7.5], ['AHD', null, ['AHD'], 6.6], ['SEM', null, ['SEM'], 6.6], ['CAP', null, ['CAP'], 6.6],
        [null, 'Pb', ['PB'], 5.7], [null, 'Cd', ['CD'], 5.7], [null, 'Hg', ['HG'], 5.7],
        ['ALT', null, ['A'], 7.1], ['E. coli', null, ['E1', 'E2', 'EK'], 7.4], ['Salmonella spp.', null, ['S'], 12.3],
        ['V. parahaemolyticus', null, ['VP'], 19], ['V. cholerae', null, ['VC'], 12.7], ['S. aureus', null, ['SA'], 10.6], ['Coliform', null, ['C', 'CK'], 10.3],
        ['MEMBRAN FILTER', 'Enterococci', ['ENTM'], 11.5], [null, 'E. coli', ['CM', 'ECM'], 8.9], [null, 'Coliform', ['CM'], 9.3],
        ['O', null, ['O'], 7.4], ['Cesium C-137', null, ['CS'], 9.3],
    ];

    /** Nama singkat di kolom jenis_periksa; parameter lain memakai nama aslinya. */
    private const SINGKAT = [
        'O' => 'Organoleptik', 'A' => 'ALT', 'E1' => 'E.coli', 'E2' => 'E.coli', 'EK' => 'E.coli', 'S' => 'Salmonella', 'C' => 'Coliform', 'CK' => 'Coliform',
        'ENTM' => 'Enterococci (Membran Filter)', 'CM' => 'E.coli dan Coliform (Membran Filter)', 'ECM' => 'E.coli (Membran Filter)',
        'HG' => 'Hg', 'PB' => 'Pb', 'CD' => 'Cd', 'CAP' => 'CAP', 'CS' => 'Cesium C-137',
    ];

    private const KOLOM_FREKUENSI = ['No', 'NAMA_UPI', 'nomor_lhp', 'tgl_terbit_lhp', 'ur_maksud_kegiatan', 'jenis_periksa', 'volume', 'satuan', 'Keterangan'];

    private const KOLOM_MELEBIHI = ['No', 'Unit Pengolahan Ikan', 'Jenis Produk', 'Parameter Pengujian', 'Metode Pengujian', 'Baku Mutu', 'Hasil Pengujian', 'Tanggal Pengujian', 'Tujuan Pengujian', 'Tindak Lanjut'];

    private const LEBAR_MELEBIHI = [5.9, 21.1, 17.7, 19.1, 23.1, 20.1, 17.6, 21, 15, 12.6];

    /** @return array{0:Xlsx, 1:string} [berkas, nama berkas] */
    public static function buat(string $jenis, int $tahun): array
    {
        $xlsx = new Xlsx;
        match ($jenis) {
            'total' => self::total($xlsx, $tahun),
            'frekuensi' => self::frekuensi($xlsx, $tahun),
            'melebihi' => self::melebihi($xlsx, $tahun),
        };

        return [$xlsx, match ($jenis) {
            'total' => "TOTAL PENGUJIAN MUTU {$tahun}.xlsx",
            'frekuensi' => "DATA FREKUENSI PENGUJIAN LABORATORIUM {$tahun}.xlsx",
            'melebihi' => "LHP melebihi baku mutu {$tahun}.xlsx",
        }];
    }

    /** Sampel yang diterima di tahun itu, urut nomor agenda. */
    private static function sampel(int $tahun, array $with): Collection
    {
        $awal = Carbon::create($tahun, 1, 1, 0, 0, 0, config('app.timezone'));

        return Permohonan::query()->whereNotNull('kode_sampel')->where('status', '!=', Status::Ditolak->value)
            ->whereBetween('diterima_at', [$awal, $awal->copy()->endOfYear()])
            ->with($with)->orderBy('diterima_at')->orderBy('no_agenda')->orderBy('id')->get();
    }

    /** Bulan terakhir yang diisi: bulan yang belum berjalan dibiarkan kosong seperti file Balai. */
    private static function bulanTerakhir(int $tahun): int
    {
        return $tahun < now()->year ? 12 : ($tahun === now()->year ? now()->month : 0);
    }

    private static function tanggal(?Carbon $t): string
    {
        return $t ? $t->format('d').' '.self::BULAN[$t->month - 1].' '.$t->year : '';
    }

    private static function total(Xlsx $xlsx, int $tahun): void
    {
        $sampel = self::sampel($tahun, ['parameter'])->groupBy(fn ($p) => $p->diterima_at->month);
        $sampai = self::bulanTerakhir($tahun);
        $n = count(self::KOLOM_TOTAL);
        $k = fn ($v) => ['v' => $v, 's' => Xlsx::KEPALA];
        $t = fn ($v) => ['v' => $v, 's' => Xlsx::TENGAH];

        $baris = [
            array_map($k, ['NO', 'BULAN', ...array_column(self::KOLOM_TOTAL, 0), 'TOTAL PENGUJIAN PER BULAN']),
            array_map($k, [null, null, ...array_column(self::KOLOM_TOTAL, 1), null]),
        ];
        $jumlahKolom = array_fill(0, $n, 0);
        foreach (self::BULAN as $i => $nama) {
            if ($i + 1 > $sampai) {
                $baris[] = array_map($t, [$i + 1, mb_strtoupper($nama), ...array_fill(0, $n, null), 0]);

                continue;
            }
            $param = ($sampel[$i + 1] ?? collect())->flatMap->parameter;
            $isi = array_map(fn ($kol) => (int) $param->whereIn('kode', $kol[2])->sum('jumlah'), self::KOLOM_TOTAL);
            $jumlahKolom = array_map(fn ($a, $b) => $a + $b, $jumlahKolom, $isi);
            $baris[] = array_map($t, [$i + 1, mb_strtoupper($nama), ...$isi, array_sum($isi)]);
        }
        $baris[] = array_map($k, ['TOTAL', null, ...$jumlahKolom, array_sum($jumlahKolom)]);

        // Judul dua baris: kolom tanpa sub-judul digabung ke bawah, logam berat dan membran filter ke samping.
        $gabung = ['A1:A2', 'B1:B2', 'L1:N1', 'V1:X1', 'AA1:AA2', 'A15:B15'];
        foreach (self::KOLOM_TOTAL as $i => $kol) {
            if ($kol[1] === null) {
                $h = Xlsx::kolom($i + 2);
                $gabung[] = "{$h}1:{$h}2";
            }
        }
        $xlsx->sheet('Lab', [5.9, 14.6, ...array_column(self::KOLOM_TOTAL, 3), 17.1], $baris, $gabung, mendatar: true);

        $polos = fn ($v) => ['v' => $v, 's' => Xlsx::JUDUL];
        $daftar = [[], [], [$polos(null), $polos('JUMLAH PERMOHONAN')], [], [$polos(null), $k('BULAN'), $k('JUMLAH')]];
        foreach (self::BULAN as $i => $nama) {
            $daftar[] = [$polos(null), mb_strtoupper($nama), $t($i + 1 > $sampai ? null : count($sampel[$i + 1] ?? []))];
        }
        $xlsx->sheet('JMLH PERMOHONAN', [9, 14, 11.7], $daftar);
    }

    private static function frekuensi(Xlsx $xlsx, int $tahun): void
    {
        $awal = Carbon::create($tahun, 1, 1, 0, 0, 0, config('app.timezone'));
        $lhp = Lhu::query()->whereNotNull('nomor')->whereBetween('validated_at', [$awal, $awal->copy()->endOfYear()])
            ->with(['permohonan.produk', 'permohonan.parameter.lab', 'permohonan.pemohon'])
            ->orderBy('validated_at')->orderBy('nomor_urut')->orderBy('id')->get()->groupBy(fn ($l) => $l->validated_at->month);

        // Bulan terbaru di sheet paling depan, seperti file Balai.
        foreach (range(max(1, self::bulanTerakhir($tahun)), 1) as $bulan) {
            $baris = [
                [['v' => 'DATA FREKUENSI PENGUJIAN LABORATORIUM', 's' => Xlsx::JUDUL_TENGAH]],
                [['v' => 'UPT BPPMHKP SURABAYA II', 's' => Xlsx::JUDUL_TENGAH]],
                [],
                array_map(fn ($v) => ['v' => $v, 's' => Xlsx::KEPALA], self::KOLOM_FREKUENSI),
            ];
            $no = 0;
            foreach (($lhp[$bulan] ?? collect())->sortBy('nomor_urut') as $l) {
                $p = $l->permohonan;
                foreach (self::contohUji($p) as [$nama, $berat, $param]) {
                    [$volume, $satuan] = self::volume($berat);
                    $baris[] = [
                        ['v' => ++$no, 's' => Xlsx::TENGAH], $p->namaPelanggan(), $l->nomor, self::tanggal($l->validated_at),
                        match ($p->jenis_bayar) {
                            JenisBayar::TestResult => 'Ekspor TR',
                            JenisBayar::Mandiri => 'Mandiri',
                            default => (string) $p->jenis_bayar?->label(),
                        },
                        $param->map(fn ($x) => self::SINGKAT[$x->kode] ?? $x->nama)->unique()->implode(', '),
                        ['v' => $volume, 's' => Xlsx::TENGAH], ['v' => $satuan, 's' => Xlsx::TENGAH], null,
                    ];
                }
            }
            $xlsx->sheet(self::BULAN[$bulan - 1], [5, 51.7, 40.4, 20, 31.4, 51.7, 14.4, 12, 19.4], $baris, ['A1:I1', 'A2:I2'], mendatar: true);
        }
    }

    private static function melebihi(Xlsx $xlsx, int $tahun): void
    {
        $semua = [];
        $fix = [];
        $no = $noFix = 0;
        foreach (self::sampel($tahun, ['produk', 'parameter.lab', 'pengembalian', 'pemohon']) as $p) {
            $ulang = $p->pengembalian->where('jenis', Pengembalian::UJI_ULANG)->sortBy('id')->values();
            $baru = $baruFix = true;
            foreach (self::contohUji($p) as [$nama, , $param]) {
                $produkBaru = $produkBaruFix = true;
                foreach ($param as $x) {
                    // Urutan hasil parameter ini: hasil lama tiap uji ulang, lalu hasil sekarang. Tanggal pertama = sampel diterima.
                    $urut = [];
                    $tgl = $p->diterima_at;
                    foreach ($ulang->where('lab_id', $x->lab_id) as $u) {
                        $lama = collect($u->data_lama)->firstWhere('id', $x->id);
                        if ($lama) {
                            $urut[] = [$tgl, $lama['hasil'] ?? null, $lama['memenuhi'] ?? null];
                        }
                        $tgl = $u->created_at instanceof Carbon ? $u->created_at : Carbon::parse($u->created_at);
                    }
                    $urut[] = [$tgl, $x->hasil, $x->memenuhi];
                    $gagal = collect($urut)->search(fn ($h) => $h[2] !== null && ! $h[2]);
                    if ($gagal === false) {
                        continue;
                    }
                    $akhir = $urut[count($urut) - 1];
                    $diulang = $gagal < count($urut) - 1;
                    $isi = fn ($n, bool $upi, bool $produk, array $h) => [
                        ['v' => $upi ? $n : null, 's' => Xlsx::TENGAH], $upi ? $p->namaPelanggan() : null, $produk ? mb_strtoupper($nama) : null,
                        $x->nama, $x->metode, $x->persyaratan, $h[1], self::tanggal($h[0]),
                        match ($p->jenis_bayar) {
                            JenisBayar::TestResult => 'Ekspor TR',
                            JenisBayar::Surveilen => 'Surveilan',
                            default => (string) $p->jenis_bayar?->label(),
                        },
                        'Sampling ulang',
                    ];
                    $no += $baru ? 1 : 0;
                    $semua[] = [...$isi($no, $baru, $produkBaru, $urut[$gagal]), ['v' => null, 's' => Xlsx::JUDUL],
                        $diulang ? self::tanggal($akhir[0]) : null, $diulang ? $akhir[1] : null, null];
                    $baru = $produkBaru = false;

                    if ($akhir[2] !== null && ! $akhir[2]) {
                        $noFix += $baruFix ? 1 : 0;
                        $fix[] = $isi($noFix, $baruFix, $produkBaruFix, [$p->diterima_at, $akhir[1]]);
                        $baruFix = $produkBaruFix = false;
                    }
                }
            }
        }

        $kepala = fn ($v) => ['v' => $v, 's' => Xlsx::KEPALA];
        $judul = [
            [['v' => "PENGUJIAN LABORATORIUM MELEBIHI BAKU MUTU TAHUN {$tahun}", 's' => Xlsx::JUDUL_TENGAH]],
            [['v' => 'Balai PPMHKP Surabaya II', 's' => Xlsx::JUDUL_TENGAH]],
            [],
        ];
        $kolom = array_map($kepala, self::KOLOM_MELEBIHI);
        $xlsx->sheet("Melebihi Baku Mutu {$tahun}", [...self::LEBAR_MELEBIHI, 3, 18.3, 20.6, 20], [
            ...$judul, [...$kolom, ['v' => null, 's' => Xlsx::JUDUL], ...array_map($kepala, ['TANGGAL UJI ULANG', 'HASIL AKHIR', 'PENYERAHAN LHP DAN BERITA ACARA'])], ...$semua,
        ], ['A1:J1', 'A2:J2'], mendatar: true);
        $xlsx->sheet("FIX Melebihi Baku Mutu {$tahun}", self::LEBAR_MELEBIHI, [...$judul, $kolom, ...$fix], ['A1:J1', 'A2:J2'], mendatar: true);
    }

    /** @return list<array{0:string, 1:?string, 2:Collection}> [nama, berat, parameter] tiap contoh uji (produk) */
    private static function contohUji(Permohonan $p): array
    {
        $produk = $p->produk->isNotEmpty() ? $p->produk->sortBy('urut') : collect([(object) ['id' => null, 'nama' => $p->nama_sampel, 'berat' => null]]);
        $hasil = [];
        foreach ($produk as $pr) {
            $param = ($pr->id ? $p->parameter->where('produk_id', $pr->id) : $p->parameter)->sortBy(fn ($x) => [$x->lab?->urutan, $x->id])->values();
            if ($param->isNotEmpty()) {
                $hasil[] = [trim((string) $pr->nama), $pr->berat ?: $p->berat, $param];
            }
        }

        return $hasil;
    }

    /**
     * Berat isian ("500 g", "1,5 kg", "1.000 gram", "500 ml") menjadi [volume, satuan] seperti file Balai (gram/ml).
     * Isian yang satuannya tidak jelas ditulis apa adanya.
     *
     * @return array{0:int|float|string|null, 1:?string}
     */
    public static function volume(?string $berat): array
    {
        $berat = trim((string) $berat);
        if (! preg_match('/^([\d.,]+)\s*(kg|kilogram|gram|gr|g|ml|liter|l)\.?$/i', $berat, $m)) {
            return [$berat === '' ? null : $berat, null];
        }
        $angka = preg_match('/^\d{1,3}(\.\d{3})+$/', $m[1]) ? str_replace('.', '', $m[1]) : str_replace(',', '.', $m[1]);
        if (! is_numeric($angka)) {
            return [$berat, null];
        }
        [$kali, $satuan] = match (strtolower($m[2])) {
            'kg', 'kilogram' => [1000, 'gram'],
            'l', 'liter' => [1000, 'ml'],
            'ml' => [1, 'ml'],
            default => [1, 'gram'],
        };
        $v = round((float) $angka * $kali, 3);

        return [$v == (int) $v ? (int) $v : $v, $satuan];
    }
}
