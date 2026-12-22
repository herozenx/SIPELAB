<?php

namespace Tests\Feature;

use App\Console\Commands\ImporPersonel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/**
 * 16 Des: Panelis Standar Organoleptik disamakan dengan SK KEP.80. Penyelia Organoleptik memilih 6 panelis, termasuk
 * dari tim lain; yang bukan panelis ditolak, dan lab lain tidak ikut berubah.
 */
class PanelisOrganoleptikTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_panelis_lab_lain_bisa_dipilih_di_disposisi_organoleptik(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $panelis = $this->panelis();
        $bukan = $this->u('mikro@lab.local');

        $p = $this->ajukan('pengguna@lab.local', ['O', 'H']);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $organo = $p->parameter()->where('kode', 'O')->value('id');

        $this->as('penyelia.organo@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Pilih panelis')->assertSee('Panelis 6')->assertDontSee($bukan->nama);
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/disposisi", ['panelis' => [$organo => [...array_slice($panelis, 0, 5), $bukan->id]]])->assertSessionHas('error');
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/disposisi", ['panelis' => [$organo => array_slice($panelis, 0, 5)]])->assertSessionHas('error');
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/disposisi", ['panelis' => [$organo => $panelis]])->assertSessionHas('success');
        $this->assertSame($panelis, array_column($p->parameter()->find($organo)->panelis, 'id'));

        // Lab Kimia tetap hanya analis Kimia: tanda panelis tidak membuat analis Mikro muncul di sana.
        $this->as('penyelia.kimia@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertDontSee($bukan->nama);
    }

    public function test_tanda_panelis_diatur_di_tim_lab_dan_impor_sesuai_sk(): void
    {
        $u = $this->u('mikro@lab.local');
        $this->as('admin@lab.local')->get('/tim?edit='.$u->id)->assertOk()->assertSee('Panelis Organoleptik');
        $this->as('admin@lab.local')->put("/tim/{$u->id}", [
            'nama' => $u->nama, 'email' => $u->email, 'lab_id' => $u->lab_id, 'role' => $u->role->value, 'aktif' => 1, 'panelis_organoleptik' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertTrue($u->fresh()->panelis_organoleptik);
        $this->as('admin@lab.local')->get('/tim')->assertOk()->assertSee('Panelis Standar dari tim lain');

        $this->assertCount(20, ImporPersonel::PANELIS);
        $this->artisan('sipelab:personel', ['--simpan' => true])->assertSuccessful();
        $this->assertSame(20, \App\Models\User::query()->where('panelis_organoleptik', true)->whereNotNull('nip')->count());
        // Imam Basuki di SK: Administrasi, bukan panelis.
        $imam = \App\Models\User::query()->where('nama', 'like', 'Imam Basuki%')->firstOrFail();
        $this->assertSame('Administrasi Organoleptik', $imam->jabatan());
        $this->assertFalse(\App\Models\User::pilihanPanelis()->whereKey($imam->id)->exists());
        $this->assertSame('Panelis Organoleptik', \App\Models\User::query()->where('nama', 'like', 'Imaduddin%')->firstOrFail()->jabatan());
        // Panelis yang terdaftar di lab lain tetap di labnya, hanya ditandai panelis.
        $yuli = \App\Models\User::query()->where('nama', 'like', 'Yuli Pancawati%')->firstOrFail();
        $this->assertSame('Kimia', $yuli->lab->nama);
        $this->assertTrue($yuli->panelis_organoleptik);
    }
}
