<?php

namespace Tests\Feature;

use App\Models\Permohonan;
use App\Support\LaporanTahunan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;
use ZipArchive;

/** Tiga laporan tahunan format Balai: total pengujian, frekuensi pengujian, dan melebihi baku mutu. */
class LaporanTahunanTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    /** @return array<string, array<string, string>> [nama sheet => [sel => isi]] */
    private function unduh(string $jenis, int $tahun): array
    {
        $isi = $this->as('admin@lab.local')->get("/laporan/tahunan.xlsx?jenis={$jenis}&tahun={$tahun}")->assertOk()->getContent();
        if ($ke = getenv('LAPORAN_KE')) {
            file_put_contents("{$ke}/{$jenis}.xlsx", $isi);
        }
        $f = tempnam(sys_get_temp_dir(), 'tes');
        file_put_contents($f, $isi);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($f) === true);
        $hasil = [];
        foreach (simplexml_load_string($zip->getFromName('xl/workbook.xml'))->sheets->sheet as $i => $s) {
            $sel = [];
            foreach (simplexml_load_string($zip->getFromName('xl/worksheets/sheet'.$s['sheetId'].'.xml'))->sheetData->row as $r) {
                foreach ($r->c as $c) {
                    $teks = isset($c->v) ? (string) $c->v : (isset($c->is) ? implode('', array_map('strval', $c->is->xpath('.//*[local-name()="t"]'))) : '');
                    if ($teks !== '') {
                        $sel[(string) $c['r']] = $teks;
                    }
                }
            }
            $hasil[(string) $s['name']] = $sel;
        }
        $zip->close();
        unlink($f);

        return $hasil;
    }

    private function histaminGagal(): Permohonan
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiLab($p, 'organo@lab.local');
        $this->ujiLab($p, 'mikro@lab.local');
        $this->ujiLab($p, 'kimia@lab.local', false, '152,4 mg/kg');

        return $p->fresh();
    }

    public function test_laporan_tahunan_terisi_dari_data(): void
    {
        // Sampel pertama: histamin gagal, diuji ulang, lalu memenuhi dan LHP terbit. Sampel kedua: tetap gagal.
        $p = $this->histaminGagal();
        $this->as('penyelia.kimia@lab.local')->post("/permohonan/{$p->id}/kembalikan", [
            'lab_id' => $this->u('kimia@lab.local')->lab_id, 'jenis' => 'UJI_ULANG', 'catatan' => 'Histamin di atas batas',
        ])->assertSessionHas('success');
        $this->ujiLab($p, 'kimia@lab.local', true, '20,1 mg/kg');
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);
        $p = $p->fresh();
        $q = $this->ajukan();
        $this->verifikasi($q);
        $q->parameter()->where('kode', 'H')->update(['hasil' => '210 mg/kg', 'memenuhi' => false]);

        $th = $p->diterima_at->year;
        $bulan = $p->diterima_at->month;
        $nama = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

        $x = $this->unduh('total', $th);
        $b = $bulan + 2;
        $this->assertSame(['Lab', 'JMLH PERMOHONAN'], array_keys($x));
        $this->assertSame(['Histamin', 'E. coli', 'O', 'TOTAL PENGUJIAN PER BULAN'], [$x['Lab']['F1'], $x['Lab']['P1'], $x['Lab']['Y1'], $x['Lab']['AA1']]);
        $this->assertSame(['2', '2', '2', '0', '6'], [$x['Lab']["F{$b}"], $x['Lab']["P{$b}"], $x['Lab']["Y{$b}"], $x['Lab']["E{$b}"], $x['Lab']["AA{$b}"]]);
        $this->assertSame(['2', '6'], [$x['Lab']['F15'], $x['Lab']['AA15']]);
        $this->assertSame('2', $x['JMLH PERMOHONAN']['C'.($bulan + 5)]);

        $x = $this->unduh('frekuensi', $th);
        $terbit = $p->lhu->validated_at;
        $this->assertCount(now()->month, $x);
        $s = $x[$nama[$terbit->month - 1]];
        $this->assertSame($p->namaPelanggan(), $s['B5']);
        $this->assertSame($p->lhu->nomor, $s['C5']);
        $this->assertSame($terbit->format('d').' '.$nama[$terbit->month - 1].' '.$terbit->year, $s['D5']);
        $this->assertSame(['Mandiri', 'Organoleptik, E.coli, Histamin', '500', 'gram'], [$s['E5'], $s['F5'], $s['G5'], $s['H5']]);
        $this->assertArrayNotHasKey('B6', $s, 'Permohonan yang LHP-nya belum terbit tidak masuk.');

        $x = $this->unduh('melebihi', $th);
        $s = $x["Melebihi Baku Mutu {$th}"];
        $this->assertSame(['1', 'Histamin', 'MRL 100 mg/kg', '152,4 mg/kg', 'Uji Mandiri', 'Sampling ulang', '20,1 mg/kg'], [$s['A5'], $s['D5'], $s['F5'], $s['G5'], $s['I5'], $s['J5'], $s['M5']]);
        $this->assertArrayHasKey('L5', $s);
        $this->assertSame(['2', '210 mg/kg'], [$s['A6'], $s['G6']]);
        $this->assertArrayNotHasKey('M6', $s);
        $this->assertArrayNotHasKey('D7', $s, 'Hasil yang memenuhi tidak dicantumkan.');
        $s = $x["FIX Melebihi Baku Mutu {$th}"];
        $this->assertSame(['1', '210 mg/kg'], [$s['A5'], $s['G5']]);
        $this->assertArrayNotHasKey('D6', $s, 'Yang lolos uji ulang tidak masuk FIX.');

        // Tahun lain kosong.
        $this->assertArrayNotHasKey('D5', $this->unduh('melebihi', $th - 1)['FIX Melebihi Baku Mutu '.($th - 1)]);
    }

    public function test_akses_dan_tampilan(): void
    {
        $this->as('pengguna@lab.local')->get('/laporan/tahunan.xlsx?jenis=total&tahun=2026')->assertForbidden();
        $this->as('admin@lab.local')->get('/laporan/tahunan.xlsx?jenis=lain&tahun=2026')->assertSessionHasErrors('jenis');
        $h = $this->as('admin@lab.local')->get('/laporan')->assertOk()->assertSee('Laporan tahunan')->assertSee('LHP Melebihi Baku Mutu')->getContent();
        if ($ke = getenv('LAPORAN_KE')) {
            file_put_contents("{$ke}/laporan.html", preg_replace(['#https?://localhost/(css|js|img|fonts)/#', '#<meta http-equiv="Content-Security[^>]*>#'], ['file:///C:/Users/asus/Projects/SIPELAB/public/$1/', ''], $h));
        }
    }

    public function test_berat_menjadi_volume_dan_satuan(): void
    {
        $this->assertSame([500, 'gram'], LaporanTahunan::volume('500 g'));
        $this->assertSame([1500, 'gram'], LaporanTahunan::volume('1,5 kg'));
        $this->assertSame([1000, 'gram'], LaporanTahunan::volume('1.000 gram'));
        $this->assertSame([500, 'ml'], LaporanTahunan::volume('500 ml'));
        $this->assertSame(['2 karton', null], LaporanTahunan::volume('2 karton'));
        $this->assertSame([null, null], LaporanTahunan::volume(null));
    }
}
