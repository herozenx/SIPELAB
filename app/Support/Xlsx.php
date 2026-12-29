<?php

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Penulis .xlsx sederhana tanpa pustaka tambahan: beberapa sheet, lebar kolom, sel gabungan,
 * garis tepi, huruf tebal, dan pangkat (10⁴ / 10^4) sebagai superscript seperti di LHP.
 *
 * Sel: string|int|float|null, atau ['v' => isi, 's' => gaya]. Gaya: lihat konstanta di bawah.
 */
final class Xlsx
{
    public const BIASA = 1;     // bergaris, rata tengah vertikal, teks melipat

    public const TENGAH = 2;    // bergaris, rata tengah (mendatar dan vertikal)

    public const KEPALA = 3;    // bergaris, tebal 12 pt, rata tengah (judul kolom)

    public const JUDUL = 4;     // tanpa garis, rata tengah vertikal (judul laporan)

    public const JUDUL_TENGAH = 5; // tanpa garis, tebal 12 pt, rata tengah (judul laporan yang digabung selebar tabel)

    /** @var list<array{nama:string, lebar:list<float>, baris:list<list<mixed>>, gabung:list<string>, mendatar:bool}> */
    private array $sheet = [];

    /**
     * @param  list<float>  $lebar  lebar kolom A, B, C, ...
     * @param  list<list<mixed>>  $baris
     * @param  list<string>  $gabung  rentang sel gabungan, mis. "A5:A9"
     * @param  bool  $mendatar  kertas mendatar dan selebar satu halaman saat dicetak
     */
    public function sheet(string $nama, array $lebar, array $baris, array $gabung = [], bool $mendatar = false): self
    {
        $nama = mb_substr(preg_replace('#[\[\]:*?/\\\\]#', ' ', $nama), 0, 31);
        $this->sheet[] = ['nama' => $nama, 'lebar' => $lebar, 'baris' => $baris, 'gabung' => $gabung, 'mendatar' => $mendatar];

        return $this;
    }

    public function isi(): string
    {
        if (! $this->sheet) {
            $this->sheet('Sheet1', [], []);
        }
        $berkas = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        if ($zip->open($berkas, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat berkas Excel.');
        }
        $n = count($this->sheet);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .implode('', array_map(fn ($i) => '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>', range(1, $n)))
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            .implode('', array_map(fn ($i) => '<sheet name="'.self::esc($this->sheet[$i - 1]['nama']).'" sheetId="'.$i.'" r:id="rId'.$i.'"/>', range(1, $n)))
            .'</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .implode('', array_map(fn ($i) => '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>', range(1, $n)))
            .'<Relationship Id="rId'.($n + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', self::GAYA);
        foreach ($this->sheet as $i => $s) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->sheetXml($s));
        }
        $zip->close();
        $isi = (string) file_get_contents($berkas);
        @unlink($berkas);

        return $isi;
    }

    private function sheetXml(array $s): string
    {
        $x = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .($s['mendatar'] ? '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>' : '');
        if ($s['lebar']) {
            $x .= '<cols>';
            foreach ($s['lebar'] as $i => $w) {
                $x .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
            }
            $x .= '</cols>';
        }
        $x .= '<sheetData>';
        foreach ($s['baris'] as $r => $baris) {
            $x .= '<row r="'.($r + 1).'">';
            foreach ($baris as $c => $sel) {
                [$v, $gaya] = is_array($sel) ? [$sel['v'] ?? null, $sel['s'] ?? self::BIASA] : [$sel, self::BIASA];
                $ref = self::kolom($c).($r + 1);
                if ($v === null || $v === '') {
                    $x .= '<c r="'.$ref.'" s="'.$gaya.'"/>';
                } elseif (is_int($v) || is_float($v)) {
                    $x .= '<c r="'.$ref.'" s="'.$gaya.'"><v>'.$v.'</v></c>';
                } else {
                    $x .= '<c r="'.$ref.'" s="'.$gaya.'" t="inlineStr"><is>'.self::teks((string) $v, in_array($gaya, [self::KEPALA, self::JUDUL_TENGAH], true)).'</is></c>';
                }
            }
            $x .= '</row>';
        }
        $x .= '</sheetData>';
        if ($s['gabung']) {
            $x .= '<mergeCells count="'.count($s['gabung']).'">'
                .implode('', array_map(fn ($g) => '<mergeCell ref="'.$g.'"/>', $s['gabung'])).'</mergeCells>';
        }

        return $x.'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .($s['mendatar'] ? '<pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/>' : '<pageSetup paperSize="9" orientation="portrait"/>').'</worksheet>';
    }

    /** Teks sel; pangkat (⁴ atau ^4 / ^{-2}) jadi potongan superscript, nama ilmiah (Escherichia coli) jadi miring. */
    private static function teks(string $v, bool $tebal): string
    {
        $atas = ['⁰' => '0', '¹' => '1', '²' => '2', '³' => '3', '⁴' => '4', '⁵' => '5', '⁶' => '6', '⁷' => '7', '⁸' => '8', '⁹' => '9', '⁻' => '-', '⁺' => '+'];
        $potong = [];
        foreach (Ilmiah::potong($v) as [$teks, $miring]) {
            $bagian = preg_split('/([⁰¹²³⁴⁵⁶⁷⁸⁹⁻⁺]+|\^\{[^}]{1,10}\}|\^[+\-−]?[0-9]{1,4})/u', $teks, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
            foreach ($bagian as $b) {
                $pangkat = (bool) preg_match('/^(\^|[⁰¹²³⁴⁵⁶⁷⁸⁹⁻⁺])/u', $b);
                $potong[] = [$pangkat ? strtr(trim(ltrim($b, '^'), '{}'), $atas) : $b, $miring, $pangkat];
            }
        }
        if (count($potong) === 1 && ! $potong[0][1] && ! $potong[0][2]) {
            return '<t xml:space="preserve">'.self::esc($v).'</t>';
        }
        $x = '';
        foreach ($potong as [$t, $miring, $pangkat]) {
            $x .= '<r><rPr>'.($tebal ? '<b/>' : '').($miring ? '<i/>' : '').($pangkat ? '<vertAlign val="superscript"/>' : '').'<sz val="'.($tebal ? 12 : 11).'"/><rFont val="Calibri"/><family val="2"/></rPr>'
                .'<t xml:space="preserve">'.self::esc($t).'</t></r>';
        }

        return $x;
    }

    /** Huruf kolom dari urutan mulai 0: 0 = A, 26 = AA. */
    public static function kolom(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private static function esc(string $s): string
    {
        $s = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private const GAYA = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<fonts count="2"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font><font><b/><sz val="12"/><name val="Calibri"/><family val="2"/></font></fonts>'
        .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        .'<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
        .'<border><left style="thin"/><right style="thin"/><top style="thin"/><bottom style="thin"/><diagonal/></border></borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="6">'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        .'<xf numFmtId="0" fontId="1" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="center"/></xf>'
        .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
        .'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
}
