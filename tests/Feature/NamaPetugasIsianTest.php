<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\Permohonan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Zoom 10 Des: nama petugas yang tercantum di surat diambil dari isian, bukan dari akun yang login. */
class NamaPetugasIsianTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    private function render(string $url, string $view, string $as = 'operator@lab.local'): string
    {
        $data = null;
        View::composer($view, function ($v) use (&$data) { $data = $v->getData(); });
        $this->as($as)->get($url)->assertOk();

        return view($view, $data)->render();
    }

    public function test_petugas_penerima_bentuk_dan_kemasan_boleh_diketik_di_luar_daftar(): void
    {
        $p = $this->ajukan();
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['kesimpulan' => 'dapat', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]]);
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/registrasi", ['jenis_bayar' => 'MANDIRI', 'penerima_nama' => 'Petugas Pengganti, S.Pi', 'bentuk' => 'Bubuk', 'kemasan' => 'Styrofoam'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(['Petugas Pengganti, S.Pi', 'Bubuk', 'Styrofoam'], [$p->penerima_nama, $p->bentuk, $p->kemasan]);
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}/fppcu.pdf")->assertOk();
    }

    public function test_petugas_penerima_diisi_saat_registrasi_dan_dicetak(): void
    {
        $p = $this->ajukan();
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['kesimpulan' => 'dapat', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]]);
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Petugas Penerima Contoh Uji')->assertSee('list="pilihan-penerima"', false)->assertSee('list="pilihan-bentuk"', false)->assertSee('list="pilihan-kemasan"', false)
            ->assertSeeInOrder(['Bimantyo Brojo Negoro, S.Pi', 'Umi Faristin, A.Md.Pi', 'Wildan Herlambang, S.M']);

        // Wajib diisi.
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/registrasi", ['jenis_bayar' => 'MANDIRI'])->assertSessionHasErrors('penerima_nama');


        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/registrasi", ['jenis_bayar' => 'MANDIRI', 'penerima_nama' => '  Umi Faristin, A.Md.Pi  '])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $p->refresh();
        $this->assertSame('Umi Faristin, A.Md.Pi', $p->penerima_nama);
        $operator = $this->u('operator@lab.local')->nama;

        foreach (["/permohonan/{$p->id}/fppcu.pdf" => 'pdf.fppcu', "/permohonan/{$p->id}/bukti-terima.pdf" => 'pdf.bukti-terima'] as $url => $view) {
            $html = $this->render($url, $view);
            $this->assertStringContainsString('( Umi Faristin, A.Md.Pi )', $html, $view);
            $this->assertStringNotContainsString('( '.$operator.' )', $html, $view);
        }
        // 16 Des: No. agenda dan penjelasan tujuan permohonan dalam kurung tidak dicetak di bukti terima sampel;
        // penjelasannya hanya tampil untuk petugas.
        $bukti = $this->render("/permohonan/{$p->id}/bukti-terima.pdf", 'pdf.bukti-terima');
        $this->assertStringNotContainsString('No. agenda', $bukti);
        $this->assertStringNotContainsString('(Bayar di awal', $bukti);
        $this->assertStringNotContainsString(' (Krustasea)', $bukti);
        $this->assertStringContainsString('Uji Mandiri', $bukti);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Uji Mandiri')->assertDontSee('Bayar di awal');
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Bayar di awal, sebelum sampel diuji');
    }

    public function test_petugas_preparasi_dan_penyelia_disposisi_dari_isian(): void
    {
        $kimia = Lab::query()->where('nama', 'Kimia')->firstOrFail();
        $pertama = $kimia->penyelia()->firstOrFail();
        $dipilih = User::query()->create(['nama' => 'Nanang Kurniawan', 'email' => 'nanang@lab.local', 'password' => 'Rahasia#2026x',
            'role' => Role::Penyelia, 'lab_id' => $kimia->id]);

        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1', 'penyelia' => [$kimia->id => $dipilih->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->as('preparasi@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('name="petugas_preparasi"', false);
        $this->as('preparasi@lab.local')->post("/permohonan/{$p->id}/preparasi")->assertSessionHasErrors('petugas_preparasi');
        $this->as('preparasi@lab.local')->post("/permohonan/{$p->id}/preparasi", ['petugas_preparasi' => 'Mokmin'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('Mokmin', $p->fresh()->petugas_preparasi);

        $html = $this->render('/disposisi.pdf', 'pdf.disposisi', 'admin@lab.local');
        $this->assertStringContainsString('( Mokmin )', $html);
        $this->assertStringNotContainsString('( '.$this->u('preparasi@lab.local')->nama.' )', $html);
        $this->assertStringContainsString('( Nanang Kurniawan )', $html);
        $this->assertStringNotContainsString('( '.$pertama->nama.' )', $html);
    }
}
