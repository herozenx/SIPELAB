<?php

namespace App\Support;

/**
 * Penilaian organoleptik (Zoom 16 Des): penyelia memilih 6 panelis, nilai tiap panelis diisi per kolom seperti buku
 * agenda, dan LHP hanya memuat kolom yang terisi.
 * Isian disimpan di permohonan_parameter.lembar_kerja: ['jenis' => 'segar', 'skor' => [id panelis => [kolom => nilai]]].
 */
class Organoleptik
{
    public const JUMLAH_PANELIS = 6;

    /** Kolom per jenis produk, dari foto buku agenda organoleptik Balai; Daging, Rasa (beku) dan Konsistensi (kaleng) dari form LHPS Balai (22 Des). */
    public const JENIS = [
        'beku' => ['Beku', ['es' => 'Lapisan es', 'dehidrasi' => 'Dehidrasi', 'diskolorasi' => 'Diskolorasi', 'kenampakan' => 'Kenampakan', 'bau' => 'Bau', 'tekstur' => 'Tekstur', 'daging' => 'Daging', 'rasa' => 'Rasa']],
        'surimi' => ['Surimi beku', ['es' => 'Lapisan es', 'dehidrasi' => 'Dehidrasi', 'diskolorasi' => 'Diskolorasi', 'kenampakan' => 'Kenampakan', 'lipat' => 'Uji lipat', 'gigit' => 'Uji gigit']],
        'segar' => ['Segar', ['kenampakan' => 'Kenampakan', 'insang' => 'Insang', 'lendir' => 'Lendir', 'daging' => 'Daging', 'bau' => 'Bau', 'tekstur' => 'Tekstur']],
        'kering' => ['Produk kering', ['kenampakan' => 'Kenampakan', 'bau' => 'Bau', 'rasa' => 'Rasa', 'tekstur' => 'Tekstur', 'jamur' => 'Jamur']],
        'kaleng' => ['Produk kaleng', ['kenampakan' => 'Kenampakan', 'bau' => 'Bau', 'rasa' => 'Rasa', 'tekstur' => 'Tekstur', 'konsistensi' => 'Konsistensi']],
    ];

    /** Jenis yang terpilih saat lembar masih kosong, dari bentuk dan kemasan yang dicatat waktu registrasi. */
    public static function jenisBawaan(?string $bentuk, ?string $kemasan): string
    {
        // Bentuk dan kemasan boleh diketik, jadi huruf besar kecil tidak dibedakan.
        $bentuk = ucfirst(mb_strtolower(trim((string) $bentuk)));
        $kemasan = ucfirst(mb_strtolower(trim((string) $kemasan)));

        return match (true) {
            $kemasan === 'Kaleng' => 'kaleng',
            $bentuk === 'Segar' => 'segar',
            $bentuk === 'Kering' => 'kering',
            default => 'beku',
        };
    }

    /**
     * Rapikan isian: hanya kolom jenis itu dan panelis yang dipilih, nilai 1 sampai 9.
     *
     * @param  array<int, array{id:int, nama:string}>  $panelis
     * @return array{jenis:string, skor:array<int, array<string, string>>}
     *
     * @throws \InvalidArgumentException bila ada nilai yang tidak sah
     */
    public static function rapikan(array $masuk, array $panelis): array
    {
        $jenis = (string) ($masuk['jenis'] ?? '');
        if (! isset(self::JENIS[$jenis])) {
            throw new \InvalidArgumentException('Pilih jenis produk organoleptik.');
        }
        $skor = [];
        foreach ($panelis as $x) {
            foreach (self::JENIS[$jenis][1] as $k => $label) {
                $v = $masuk['skor'][$x['id']][$k] ?? '';
                $v = str_replace(',', '.', trim(is_scalar($v) ? (string) $v : ''));
                if ($v === '') {
                    continue;
                }
                if (! preg_match('/^\d(\.\d)?$/', $v) || (float) $v < 1 || (float) $v > 9) {
                    throw new \InvalidArgumentException("Nilai {$label} dari {$x['nama']} harus angka 1 sampai 9.");
                }
                $skor[$x['id']][$k] = self::angka((float) $v);
            }
        }

        return ['jenis' => $jenis, 'skor' => $skor];
    }

    /** @return array<string, string> [label kolom => rata-rata panelis], hanya kolom yang terisi */
    public static function rata(?array $lembar): array
    {
        $hasil = [];
        foreach (self::JENIS[$lembar['jenis'] ?? ''][1] ?? [] as $k => $label) {
            $nilai = self::nilai($lembar, $k);
            if ($nilai !== []) {
                $hasil[$label] = self::angka(round(array_sum($nilai) / count($nilai), 1));
            }
        }

        return $hasil;
    }

    /** Judul kelompok dan nama kolom di report bulanan Balai (Data MM Semester II MUTU 2026, penulisan Agustus sampai November). */
    private const KELOMPOK = ['beku' => 'Keadaan Beku', 'surimi' => 'Keadaan Beku', 'segar' => 'Keadaan Segar', 'kering' => 'Produk Kering', 'kaleng' => 'Produk Kaleng'];

    private const NAMA_REPORT = ['diskolorasi' => 'Diskolorisasi', 'insang' => 'Kenampakan Insang', 'lendir' => 'Kenampakan Lendir', 'lipat' => 'Uji Lipat', 'gigit' => 'Uji Gigit'];

    /**
     * Rincian nilai untuk report bulanan: "A. Keadaan Beku", "  1. Lapisan es" 7,0, ..., "B. Thawing", ...
     * Hanya kolom yang terisi, nomornya berurutan.
     *
     * @return list<array{0:string, 1:string}> [nama baris, nilai; judul kelompok tanpa nilai]
     */
    public static function rincian(?array $lembar): array
    {
        $jenis = $lembar['jenis'] ?? '';
        $rata = self::rata($lembar);
        $adaBeku = isset($rata['Lapisan es']) || isset($rata['Dehidrasi']) || isset($rata['Diskolorasi']);
        $kelompok = [];
        foreach (self::JENIS[$jenis][1] ?? [] as $k => $label) {
            if (! isset($rata[$label])) {
                continue;
            }
            $beku = in_array($k, ['es', 'dehidrasi', 'diskolorasi'], true);
            // Surimi tanpa penilaian keadaan beku ditulis satu kelompok, seperti contoh Balai.
            $thawing = ! $beku && ($jenis === 'beku' || ($jenis === 'surimi' && $adaBeku));
            $nama = $jenis === 'segar' && $k === 'kenampakan' ? 'Kenampakan Mata' : (self::NAMA_REPORT[$k] ?? $label);
            $kelompok[$thawing ? 'Thawing' : self::KELOMPOK[$jenis]][] = [$nama, number_format((float) str_replace(',', '.', $rata[$label]), 1, ',', '')];
        }
        $baris = [];
        foreach (array_keys($kelompok) as $i => $judul) {
            $baris[] = [chr(65 + $i).'. '.$judul, ''];
            foreach ($kelompok[$judul] as $n => [$nama, $nilai]) {
                $baris[] = ['  '.($n + 1).'. '.$nama, $nilai];
            }
        }

        return $baris;
    }

    /** Teks kolom Hasil di LHP, mis. "Kenampakan 7; Bau 7,3; Tekstur 7". */
    public static function teks(?array $lembar): ?string
    {
        return collect(self::rata($lembar))->map(fn ($v, $k) => "{$k} {$v}")->join('; ') ?: null;
    }

    /** @return string[] kolom yang baru dinilai sebagian panelis */
    public static function belumLengkap(?array $lembar): array
    {
        return array_values(array_filter(self::JENIS[$lembar['jenis'] ?? ''][1] ?? [],
            fn ($label, $k) => ($n = count(self::nilai($lembar, $k))) > 0 && $n < self::JUMLAH_PANELIS, ARRAY_FILTER_USE_BOTH));
    }

    /** @return float[] */
    private static function nilai(?array $lembar, string $kolom): array
    {
        return array_values(array_map(fn ($v) => (float) str_replace(',', '.', (string) $v),
            array_filter(array_column($lembar['skor'] ?? [], $kolom), fn ($v) => $v !== '')));
    }

    private static function angka(float $n): string
    {
        return str_replace('.', ',', (string) $n);
    }
}
