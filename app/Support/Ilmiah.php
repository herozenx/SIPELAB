<?php

namespace App\Support;

/** Penanda nama ilmiah (genus dan spesies) supaya dicetak miring di halaman, PDF, dan Excel. */
class Ilmiah
{
    public const GENUS = ['Escherichia', 'Salmonella', 'Vibrio', 'Staphylococcus', 'Listeria', 'Enterococcus', 'Clostridium',
        'Bacillus', 'Shigella', 'Campylobacter', 'Pseudomonas', 'Klebsiella', 'Aspergillus', 'Candida'];

    public const EPITET = ['coli', 'aureus', 'cholerae', 'parahaemolyticus', 'monocytogenes', 'faecalis', 'faecium', 'enterica',
        'typhi', 'cereus', 'perfringens', 'botulinum', 'vulnificus', 'alginolyticus', 'aeruginosa', 'pneumoniae', 'flavus', 'albicans'];

    public const KELOMPOK = ['Coliform', 'Enterococci', 'Cesium(?:-137|\s+C-137)?'];

    /** Genus (+ epitet spesies yang dikenal), atau singkatan seperti E. coli / V. cholerae. sp./spp. tidak ikut miring. */
    public static function pola(): string
    {
        $genus = implode('|', self::GENUS);
        $epitet = implode('|', self::EPITET);

        return '/\b(?:(?:'.$genus.')(?:\s+(?:'.$epitet.'))?|[A-Z]\.\s?(?:'.$epitet.')|'.implode('|', self::KELOMPOK).')\b/iu';
    }

    /**
     * Pecah teks jadi potongan [teks, miring?].
     *
     * @return array<int, array{0:string, 1:bool}>
     */
    public static function potong(string $teks): array
    {
        $hasil = [];
        $posisi = 0;
        preg_match_all(self::pola(), $teks, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$cocok, $mulai]) {
            if ($mulai > $posisi) {
                $hasil[] = [substr($teks, $posisi, $mulai - $posisi), false];
            }
            $hasil[] = [$cocok, true];
            $posisi = $mulai + strlen($cocok);
        }
        if ($posisi < strlen($teks)) {
            $hasil[] = [substr($teks, $posisi), false];
        }

        return $hasil;
    }

    public static function html(string $teks): string
    {
        return collect(self::potong($teks))->map(fn ($x) => $x[1] ? '<i>'.e($x[0]).'</i>' : e($x[0]))->join('');
    }
}
