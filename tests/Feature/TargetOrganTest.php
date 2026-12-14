<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/**
 * Zoom 10 Des: Target Organ di Agenda Preparasi dicentang Penyelia Preparasi (Jar. Otot, Utuh, satu kotak kosong
 * yang diisi sendiri). 14 Des: tanda tangan unggahan penanda tangan tidak dicetak di LHP, hanya paraf Admin Lab.
 */
class TargetOrganTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    private function render(string $url, string $view, string $as = 'admin@lab.local'): string
    {
        $data = null;
        View::composer($view, function ($v) use (&$data) { $data = $v->getData(); });
        $this->as($as)->get($url)->assertOk();

        return view($view, $data)->render();
    }

    public function test_target_organ_dicentang_saat_preparasi_dan_dicetak_di_agenda(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1'])->assertSessionHas('success');
        $pr = $p->produk()->firstOrFail();

        $halaman = $this->as('preparasi@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('Target Organ')->assertSee('Jaringan Otot')->assertSee('Utuh')
            ->assertSee('name="organ['.$pr->id.'][lain]"', false)->getContent();
        $this->assertStringNotContainsStringIgnoringCase('opsional', $halaman);
        $this->assertStringNotContainsString('Ginjal', $halaman);

        // Kotak ketiga tidak wajib: preparasi tetap bisa selesai tanpa isian Target Organ.
        $this->as('preparasi@lab.local')->post("/permohonan/{$p->id}/preparasi", [
            'petugas_preparasi' => 'Mokmin', 'organ' => [$pr->id => ['otot' => '1', 'lain' => '  Hati  ']],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $pr->refresh();
        $this->assertTrue($pr->organ_otot);
        $this->assertFalse($pr->organ_utuh);
        $this->assertSame('Hati', $pr->organ_lain);

        $html = $this->render('/agenda-preparasi.pdf?bulan='.$p->fresh()->diterima_at->format('Y-m'), 'pdf.agenda-preparasi');
        $this->assertStringContainsString('☑ Jar. Otot<br>□ Utuh<br>☑ Hati', $html);
        $this->assertStringNotContainsString('Ginjal', $html);
        $this->assertStringNotContainsString('Mata, Otak', $html);
    }

    public function test_kotak_kosong_tetap_kosong_bila_tidak_diisi(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p); // preparasi tanpa centang apa pun

        $pr = $p->produk()->firstOrFail();
        $this->assertNull($pr->organ_lain);
        $html = $this->render('/agenda-preparasi.pdf?bulan='.$p->fresh()->diterima_at->format('Y-m'), 'pdf.agenda-preparasi');
        $this->assertStringContainsString('□ Jar. Otot<br>□ Utuh<br>□ </td>', $html);
    }

    public function test_lhp_hanya_paraf_admin_tanpa_tanda_tangan_unggahan(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        // Pengesahan tidak lagi meminta unggah PDF tanda tangan.
        $form = $this->as('pj@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Sahkan LHP')->getContent();
        $this->assertStringNotContainsString('PDF tanda tangan', $form);
        $this->assertStringNotContainsString('name="ttd"', $form);
        $this->sahkan($p);
        $html = $this->render("/permohonan/{$p->id}/lhp.pdf", 'pdf.lhp', 'operator@lab.local');
        $this->assertStringContainsString('Ditandatangani<br>Secara Elektronik', $html);
        // Paraf Admin dan tanda tangan unggahan memakai gambar uji yang sama: hanya boleh tercetak sekali.
        $this->assertSame(1, substr_count($html, $this->paraf()));
    }
}
