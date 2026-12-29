<?php

namespace Tests\Feature;

use App\Models\Permohonan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** 10 Des: formulir FPPCU (FL/OK/SUB II/8.5.2.a) terisi dari isian pengguna jasa, termasuk Titik Uji. */
class FppcuTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    private function isi(array $titik): array
    {
        return [
            'jenis_layanan' => 'MANDIRI', 'setuju' => ['metode' => 1, 'biaya' => 1, 'waktu' => 1],
            'produk' => [['komoditas' => 'Krustasea', 'nama' => 'Udang Beku', 'jumlah' => 1, 'berat' => '2000 gram',
                'parameter' => $this->idParameter('CS', 'E1', 'S'), 'titik_uji' => $titik]],
        ];
    }

    public function test_titik_uji_diisi_pengguna_dan_fppcu_tercetak(): void
    {
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Titik Uji')->assertSee('name="produk[0][titik_uji][]"', false);
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['2']))->assertSessionHasErrors('produk.0.titik_uji.0');

        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['5', '1']))->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame('1,5', $p->produk->first()->titik_uji);

        // Sebelum registrasi belum ada kode sampel resmi: formulir belum tersedia.
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertNotFound();
        $this->verifikasi($p);

        $data = null;
        View::composer('pdf.fppcu', function ($v) use (&$data) { $data = $v->getData(); });
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $html = view('pdf.fppcu', $data)->render();
        $p->refresh();
        $this->assertStringContainsString('FORMULIR PERMOHONAN PENGUJIAN CONTOH UJI (FPPCU) DAN KAJI ULANG PERMINTAAN PENGUJIAN', $html);
        $this->assertStringContainsString('NO: '.$p->kode_sampel.'/FPPCU/SUB II/', $html);
        $this->assertStringContainsString('CV Bahari Demo', $html);
        $this->assertStringContainsString('Rini Hapsari', $html);
        $this->assertStringContainsString('Udang Beku', $html);
        $this->assertStringContainsString('2000 gram', $html);
        $this->assertStringContainsString('FL/OK/SUB II/8.5.2.a', $html);
        // 16 Des: titik uji hanya angkanya; bentuk & kemasan ditulis langsung; tanpa kode dan legenda.
        $this->assertStringContainsString('<td class="c">1, 5</td>', $html);
        foreach (['Accredited Scope', 'CHEMICAL TEST', 'Samples Condition</i>', '<sup>'] as $hilang) {
            $this->assertStringNotContainsString($hilang, $html);
        }
        // Tercentang: 3 kaji ulang + 3 persetujuan pemohon + 1 kesimpulan "dapat dilayani".
        $this->assertSame(7, substr_count($html, '&#9745;'));
        $this->assertMatchesRegularExpression('#<td class="c">Beku</td>#', $html);
        // 16 Des: parameter uji ditulis lengkap ke bawah, bukan kode singkatan; nama ilmiah dicetak miring.
        $this->assertStringContainsString('<td><i>Cesium</i> (Cs-137)<br><i>Escherichia coli</i><br><i>Salmonella</i> spp.</td>', $html);
        $this->assertStringNotContainsString('<td>CS', $html);

        $this->as('operator@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Formulir FPPCU (PDF)');
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertOk();
        $this->as('eksternal@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertNotFound();
        $this->as('radio@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertNotFound();
    }
}
