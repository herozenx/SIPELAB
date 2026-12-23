<?php

namespace Tests\Feature;

use App\Enums\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/**
 * Balai 16 Des: Monitoring, Uji Profisiensi, dan Uji Banding gratis. Tanpa billing di awal maupun pelunasan;
 * LHP langsung selesai setelah disahkan. Surveilen tetap dibayar di belakang.
 */
class LayananGratisTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function sampaiSah(string $jenis)
    {
        $p = $this->ajukan();
        $this->verifikasi($p, $jenis);
        $this->assertSame(Status::SiapUji, $p->fresh()->status);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);

        return $p->fresh();
    }

    public function test_monitoring_dan_uji_profisiensi_tanpa_bayar(): void
    {
        foreach (['MONITORING' => 'SP.MN/', 'UJI_PROFISIENSI' => 'SP.UP/', 'UJI_BANDING' => 'SP.UB/'] as $jenis => $awalan) {
            $p = $this->sampaiSah($jenis);
            $this->assertStringStartsWith($awalan, $p->kode_sampel);
            $this->assertSame(0, (int) $p->tagihan);
            $this->assertSame(Status::Selesai, $p->status, $jenis);
            $this->assertNull($p->kode_billing);

            $hal = $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()
                ->assertSee('Gratis, tanpa pembayaran')->getContent();
            $this->assertStringNotContainsString('Pelunasan', $hal);
            $this->assertStringNotContainsString('Kode billing SIMPONI', $hal);
            $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Tanpa biaya');
        }
    }

    /** Zoom 16 Des: penjelasan layanan dan cara bayar hanya untuk petugas, tidak tampil di halaman pengguna jasa. */
    public function test_pengguna_jasa_tidak_melihat_penjelasan_layanan(): void
    {
        $bersih = function (string $url): void {
            $h = strtolower(strip_tags((string) $this->as('pengguna@lab.local')->get($url)->assertOk()->getContent()));
            foreach (['di belakang', 'bayar di awal', 'gratis, tanpa', 'tanpa pembayaran', 'kemauan sendiri', 'keperluan ekspor', 'laboratorium lain', 'setelah lhp disahkan', 'setelah lhp terbit'] as $x) {
                $this->assertStringNotContainsString($x, $h, "{$url}: {$x}");
            }
        };
        $bersih('/permohonan/baru');
        $bersih('/panduan');
        // Tahap preparasi: catatan internal Balai tidak tampil.
        $p = $this->ajukan('pengguna@lab.local');
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1'])->assertSessionHas('success');
        $this->assertSame(Status::Preparasi, $p->fresh()->status);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('sedang diuji di laboratorium Balai')
            ->assertDontSee('Surat tugas sudah terbit')->assertDontSee('penyelia');
        foreach (['MONITORING', 'SURVEILEN'] as $jenis) {
            $p = $this->sampaiSah($jenis);
            $bersih("/permohonan/{$p->id}");
        }
        $this->as('operator@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Dibayar di belakang, setelah LHP disahkan');
    }

    public function test_surveilen_tetap_dibayar_di_belakang(): void
    {
        $p = $this->sampaiSah('SURVEILEN');
        $this->assertGreaterThan(0, (int) $p->tagihan);
        $this->assertSame(Status::MenungguBilling, $p->status);
    }
}
