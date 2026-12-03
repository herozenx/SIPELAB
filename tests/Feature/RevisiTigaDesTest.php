<?php

namespace Tests\Feature;

use App\Enums\JenisBayar;
use App\Enums\Status;
use App\Models\Permohonan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Masukan 3 Des 2026: nama PT operator, Pengujian Eksternal untuk pengguna jasa, kesimpulan dua pilihan. */
class RevisiTigaDesTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    private function isi(array $ganti = []): array
    {
        return $ganti + [
            'jenis_layanan' => 'MANDIRI', 'setuju' => ['metode' => 1, 'biaya' => 1, 'waktu' => 1],
            'produk' => [['komoditas' => 'Krustasea', 'nama' => 'Udang Beku', 'jumlah' => 1, 'berat' => '1 kg', 'parameter' => $this->idParameter('H')]],
        ];
    }

    public function test_satu_akun_mengajukan_untuk_pt_yang_berbeda(): void
    {
        $this->get('/daftar')->assertOk()->assertSee('Nama PT operator');
        $daftar = fn (array $op) => [
            'nama' => 'Budi Santoso', 'instansi' => 'PT Laut Jaya', 'alamat' => 'Jl. Pelabuhan 5, Surabaya',
            'email' => 'budi@lautjaya.test', 'telepon_lokal' => '81234567890', 'password' => 'Rahasia123', 'password_confirmation' => 'Rahasia123',
            'operator' => [$op + ['nama' => 'Siti', 'nik' => '3578010101900001', 'email' => 'siti@lautjaya.test', 'password' => 'Operator123']],
        ];
        $this->post('/daftar', $daftar(['pt' => 'PT Samudra Biru']))->assertSessionHasErrors('operator.0.alamat_pt');
        $this->post('/daftar', $daftar(['pt' => 'PT Samudra Biru', 'alamat_pt' => 'Jl. Rungkut 9, Surabaya']))->assertSessionHasNoErrors();
        $budi = User::query()->where('email', 'budi@lautjaya.test')->firstOrFail();
        $siti = User::query()->where('email', 'siti@lautjaya.test')->firstOrFail();
        $this->assertSame(['PT Samudra Biru', 'Jl. Rungkut 9, Surabaya'], [$siti->instansi, $siti->alamat]);

        $this->as('budi@lautjaya.test')->get('/akun')->assertOk()->assertSee('PT Samudra Biru');
        $this->as('budi@lautjaya.test')->get('/permohonan/baru')->assertOk()->assertSee('PT Laut Jaya')->assertSee('PT Samudra Biru');

        // Tanpa memilih: PT akun sendiri.
        $this->as('budi@lautjaya.test')->post('/permohonan', $this->isi())->assertSessionHasNoErrors();
        $a = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame(['PT Laut Jaya', 'Jl. Pelabuhan 5, Surabaya'], [$a->namaPelanggan(), $a->alamat]);

        // PT lain: nama dan alamatnya yang dicetak; tetap permohonan pengguna jasa.
        $this->as('budi@lautjaya.test')->post('/permohonan', $this->isi(['pt' => $siti->id]))->assertSessionHasNoErrors();
        $b = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame(['PT Samudra Biru', 'Jl. Rungkut 9, Surabaya'], [$b->namaPelanggan(), $b->alamat]);
        $this->assertSame($budi->id, $b->user_id);
        $this->assertFalse($b->diinputPetugas());
        $this->as('budi@lautjaya.test')->get("/permohonan/{$b->id}")->assertOk()->assertSee('PT Samudra Biru');
        $this->as('administrasi@lab.local')->get("/permohonan/{$b->id}")->assertOk()->assertSee('PT Samudra Biru')->assertSee('Penanggung jawab');

        // PT milik perusahaan lain ditolak.
        $lain = User::query()->where('email', 'pengguna@lab.local')->value('id');
        $this->as('budi@lautjaya.test')->post('/permohonan', $this->isi(['pt' => $lain]))->assertSessionHasErrors('pt');
    }

    public function test_pengguna_jasa_mengajukan_pengujian_eksternal_bayar_di_belakang(): void
    {
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Pengujian Eksternal')->assertDontSee('Surveilen');
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['jenis_layanan' => 'EKSTERNAL']))->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame(JenisBayar::Eksternal, $p->jenis_bayar);
        $this->assertStringStartsWith('SP.PE/', $p->kode_sampel);
        $this->verifikasi($p, 'EKSTERNAL');
        $this->assertSame(Status::SiapUji, $p->fresh()->status);
    }

    public function test_kesimpulan_dapat_dilayani_memilih_lab_internal_atau_eksternal(): void
    {
        $kaji = ['personel' => 1, 'bahan' => 1, 'alat' => 1];
        $p = $this->ajukan();
        $this->as('administrasi@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('Lab internal')->assertSee('Lab eksternal')->assertSee('Alasan diuji di lab eksternal')->assertDontSee('Laboratorium eksternal (terlampir)');
        $url = "/permohonan/{$p->id}/verifikasi";
        $this->as('administrasi@lab.local')->post($url, ['kesimpulan' => 'dapat', 'lab_uji' => 'eksternal', 'kaji' => $kaji])->assertSessionHasErrors('catatan_eksternal');
        $this->as('administrasi@lab.local')->post($url, ['kesimpulan' => 'tidak', 'lab_uji' => 'eksternal'])->assertSessionHasErrors('alasan');
        $this->as('administrasi@lab.local')->post($url, ['kesimpulan' => 'dapat', 'lab_uji' => 'internal', 'kaji' => $kaji])->assertSessionHas('success');
        $this->assertSame('dapat', $p->fresh()->kaji_ulang['kesimpulan']);

        $q = $this->ajukan();
        $this->as('administrasi@lab.local')->post("/permohonan/{$q->id}/verifikasi", ['kesimpulan' => 'dapat', 'lab_uji' => 'eksternal', 'kaji' => $kaji, 'catatan_eksternal' => 'Tidak ada pengujian kadar air'])->assertSessionHas('success');
        $this->assertSame(['eksternal', 'Tidak ada pengujian kadar air'], [$q->fresh()->kaji_ulang['kesimpulan'], $q->fresh()->kaji_ulang['catatan']]);
        $this->as('administrasi@lab.local')->get("/permohonan/{$q->id}")->assertOk()->assertSee('Tidak ada pengujian kadar air');
    }
}
