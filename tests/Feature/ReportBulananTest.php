<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;
use ZipArchive;

/** Grup LHP 14 Des: report bulanan hasil uji (Excel) seperti contoh Balai, terisi otomatis dari data. */
class ReportBulananTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    /** @return array<string, string> isi xml di dalam xlsx */
    private function buka(string $isi): array
    {
        $f = tempnam(sys_get_temp_dir(), 'tes');
        file_put_contents($f, $isi);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($f) === true, 'Berkas bukan xlsx yang sah.');
        $hasil = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $hasil[$zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($f);
        foreach ($hasil as $nama => $xml) {
            if (str_ends_with($nama, '.xml') || str_ends_with($nama, '.rels')) {
                $this->assertNotFalse(simplexml_load_string($xml), "XML rusak: {$nama}");
            }
        }

        return $hasil;
    }

    public function test_report_bulan_terisi_dari_sampel_yang_diterima(): void
    {
        $p = $this->ajukan(kode: ['O', 'E1', 'H']);
        $this->verifikasi($p);
        $p->refresh();
        $bulan = $p->diterima_at->format('Y-m');
        $p->parameter()->where('kode', 'H')->update(['hasil' => '152,4 mg/kg', 'memenuhi' => false]);
        $p->parameter()->where('kode', 'E1')->update(['hasil' => '1,9 x 10⁴ kol/g', 'memenuhi' => true]);

        $this->as('pengguna@lab.local')->get('/laporan/report-bulanan.xlsx?bulan='.$bulan)->assertForbidden();

        $r = $this->as('admin@lab.local')->get('/laporan/report-bulanan.xlsx?bulan='.$bulan)->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $r->headers->get('content-type'));
        $x = $this->buka($r->getContent());
        $sheet = $x['xl/worksheets/sheet1.xml'];

        $this->assertStringContainsString('Laporan semester/tahun : Semester '.($p->diterima_at->month <= 6 ? 'I' : 'II').' /'.$p->diterima_at->year, $sheet);
        $this->assertStringContainsString('Tindaklanjut hasil Positif', $sheet);
        // Jenis sampel apa adanya seperti buku sampel Balai, tanpa kode sampel lab.
        $this->assertStringContainsString('>'.mb_strtoupper($p->produk()->first()->nama).'</t>', $sheet);
        $this->assertStringNotContainsString((string) $p->kode_sampel, $sheet);
        $this->assertStringContainsString('Histamin', $sheet);
        $this->assertStringContainsString('152,4 mg/kg', $sheet);
        $this->assertSame(1, substr_count($sheet, 'Dilaporkan ke UPI Terkait'), 'Tindak lanjut hanya untuk hasil yang tidak memenuhi.');
        // Pangkat jadi superscript di Excel.
        $this->assertStringContainsString('<vertAlign val="superscript"/><sz val="11"/><rFont val="Calibri"/><family val="2"/></rPr><t xml:space="preserve">4</t>', $sheet);
        // Nomor dan jenis sampel digabung untuk semua parameter produk itu.
        $this->assertStringContainsString('<mergeCell ref="A5:A7"/>', $sheet);

        // Bulan lain tidak memuat sampel ini.
        $lain = $p->diterima_at->copy()->subMonths(2)->format('Y-m');
        $kosong = $this->buka($this->as('admin@lab.local')->get('/laporan/report-bulanan.xlsx?bulan='.$lain)->getContent());
        $this->assertStringNotContainsString((string) $p->kode_sampel, $kosong['xl/worksheets/sheet1.xml']);
    }

    public function test_report_semester_berisi_enam_sheet(): void
    {
        $r = $this->as('admin@lab.local')->get('/laporan/report-bulanan.xlsx?semester=2026-2')->assertOk();
        $this->assertStringContainsString('Semester%20II%20MUTU%202026', (string) $r->headers->get('content-disposition'));
        $x = $this->buka($r->getContent());
        foreach (['Juli26', 'Ags26', 'Sep26', 'Okt26', 'Nov26', 'Des26'] as $nama) {
            $this->assertStringContainsString('name="'.$nama.'"', $x['xl/workbook.xml']);
        }
        $this->assertArrayHasKey('xl/worksheets/sheet6.xml', $x);

        $this->as('admin@lab.local')->get('/laporan')->assertOk()->assertSee('Report bulanan hasil uji')->assertSee('Unduh semester');
    }
}
