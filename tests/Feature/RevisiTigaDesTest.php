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
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Pengujian Eksternal')->assertSee('Surveilen')->assertDontSee('Uji Profisiensi');
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['jenis_layanan' => 'EKSTERNAL']))->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame(JenisBayar::Eksternal, $p->jenis_bayar);
        $this->assertStringStartsWith('SP.PE/', $p->kode_sampel);
        $this->verifikasi($p, 'EKSTERNAL');
        $this->assertSame(Status::SiapUji, $p->fresh()->status);
    }

    public function test_pengujian_eksternal_nama_pt_diketik_bebas_seperti_bkhit(): void
    {
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Pengujian Eksternal')->assertSee('name="pt_lain"', false);
        // Hanya untuk Pengujian Eksternal, dan alamatnya wajib.
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['pt_lain' => 'PT Kirana Food', 'alamat_lain' => 'Jl. Tambak 1, Sidoarjo']))->assertSessionHasErrors('pt_lain');
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['jenis_layanan' => 'EKSTERNAL', 'pt_lain' => 'PT Kirana Food']))->assertSessionHasErrors('alamat_lain');

        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['jenis_layanan' => 'EKSTERNAL', 'pt_lain' => 'PT Kirana Food', 'alamat_lain' => 'Jl. Tambak 1, Sidoarjo']))->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame(['PT Kirana Food', 'Jl. Tambak 1, Sidoarjo'], [$p->namaPelanggan(), $p->alamat]);
        $this->assertFalse($p->diinputPetugas());
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['jenis_layanan' => 'EKSTERNAL', 'pt_lain' => 'PT Marin Cipta Agung', 'alamat_lain' => 'Jl. Dermaga 2, Surabaya']))->assertSessionHasNoErrors();
        $this->assertSame('PT Marin Cipta Agung', Permohonan::query()->latest('id')->firstOrFail()->namaPelanggan());
        $this->assertNotSame('Jl. Tambak 1, Sidoarjo', User::query()->where('email', 'pengguna@lab.local')->value('alamat'));
    }

    public function test_agenda_preparasi_terisi_otomatis_dari_permohonan(): void
    {
        $belum = $this->ajukan();
        $this->verifikasi($belum); // diterima, surat tugas belum terbit: nomornya tetap terpakai
        $this->as('pengguna@lab.local')->post('/permohonan', $this->isi(['produk' => [
            ['komoditas' => 'Krustasea', 'nama' => 'Udang Beku', 'jumlah' => 1, 'berat' => '1 kg', 'parameter' => $this->idParameter('A', 'H', 'AOZ', 'CM')],
            ['komoditas' => 'Ikan', 'nama' => 'Tuna Loin', 'jumlah' => 1, 'berat' => '1 kg', 'parameter' => $this->idParameter('F', 'CS', 'KA')],
        ]]))->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->verifikasi($p, 'SURVEILEN', 'operator@lab.local');
        $p->parameter()->where('kode', 'H')->update(['jumlah' => 2]);
        $this->suratTugas($p);

        $baris = \App\Support\AgendaPreparasi::baris(Permohonan::query()->with(['produk', 'parameter'])->orderBy('no_agenda')->get());
        $this->assertSame([2, null], array_column($baris, 'no'));
        $this->assertSame(['UDANG BEKU', 'TUNA LOIN'], array_column($baris, 'jenis'));
        $isi = fn (array $b) => array_filter(array_combine(array_map(fn ($k) => $k[0].' '.$k[1], \App\Support\AgendaPreparasi::KOLOM), $b['berat']), fn ($g) => $g !== '');
        $this->assertSame(['KIMIA H' => '10', 'KIMIA AOZ' => '0,5', 'MIKROBIOLOGI MUTU ALT' => '25', 'MEMBRAN FILTER EC' => '500', 'MEMBRAN FILTER CL' => '500'], $isi($baris[0]));
        $this->assertSame(['KIMIA F' => '1', 'RADIO NUKLIDA Cs-137' => '1000'], $isi($baris[1]));
        $k = $p->fresh()->kode_sampel;
        $this->assertSame([$k, $k.'B'], array_column($baris, 'kode'));

        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Agenda preparasi');
        $this->as('admin@lab.local')->get('/agenda-preparasi.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->as('pengguna@lab.local')->get('/agenda-preparasi.pdf')->assertForbidden();
    }

    public function test_alur_lab_zoom_tiga_des(): void
    {
        $p = $this->ajukan('pengguna@lab.local', ['F', 'H']);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        // Penanda tangan surat tugas hanya Bu Dyah dan Pak Rudi Barmara.
        $this->assertSame(['Dyah Setyawati, S.Pi, M.P', 'R Rudi Barmara, S.Pi, M.P.'], array_column(\App\Models\SuratTugas::pilihanPenanda(), 'nama'));
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertDontSee('Ricat Pahlefi Hidayat');
        $this->suratTugas($p);

        // Lampiran opsional di input hasil tidak ada lagi.
        $this->as('kimia@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Input hasil')->assertDontSee('name="lampiran[]"', false);

        // Lembar disposisi menulis nama parameter lengkap.
        $html = view('pdf.disposisi', ['tanggal' => now(), 'rows' => Permohonan::query()->whereKey($p->id)->with(['produk', 'parameter.analis', 'parameter.lab', 'tahap.operator'])->get(),
            'labs' => \App\Models\Lab::query()->with('penyelia')->get(), 'kodeParam' => collect(['Formalin', 'Histamin'])])->render();
        $this->assertStringContainsString('Formalin', $html);
        $this->assertStringNotContainsString('Ket : Kode parameter', $html);
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();

        // Validasi hasil bisa dilakukan Admin Lab.
        $this->ujiLab($p, 'kimia@lab.local');
        $this->parafSemua($p, ['penyelia.kimia@lab.local']);
        $this->assertSame(Status::MenungguPemeriksaan, $p->fresh()->status);
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Validasi hasil pengujian');
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/periksa", ['cek' => ['identitas' => 1, 'parameter' => 1, 'hasil' => 1]])->assertSessionHas('success');
        $this->assertSame(Status::MenungguParafAdmin, $p->fresh()->status);
    }

    public function test_preparasi_setelah_surat_tugas_sebelum_penyelia_lab(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1'])->assertSessionHas('success');
        $this->assertSame(Status::Preparasi, $p->fresh()->status);

        // Belum masuk antrean penyelia lab; muncul di antrean penyelia preparasi tanpa nama pelanggan.
        $this->as('penyelia.kimia@lab.local')->get('/beranda'); // habiskan pesan flash surat tugas
        $this->as('penyelia.kimia@lab.local')->get('/beranda')->assertOk()->assertDontSee($p->kodeTampil());
        $this->as('preparasi@lab.local')->get('/beranda')->assertOk()->assertSee('Preparasi Sampel')->assertSee($p->kodeTampil())->assertDontSee('CV Bahari Demo');
        $this->as('preparasi@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Selesai preparasi')->assertDontSee('CV Bahari Demo')->assertDontSee('Kode billing SIMPONI');
        $this->as('preparasi@lab.local')->get('/agenda-preparasi.pdf')->assertOk();
        $this->as('kimia@lab.local')->post("/permohonan/{$p->id}/preparasi")->assertForbidden();

        $this->preparasi($p);
        $this->assertSame(Status::DiLab, $p->fresh()->status);
        $this->as('penyelia.kimia@lab.local')->get('/beranda')->assertOk()->assertSee($p->kodeTampil());

        // Lembar Disposisi: Petugas Preparasi dan Mengetahui terisi otomatis.
        $this->as('preparasi@lab.local')->get('/disposisi.pdf')->assertOk();
        $html = view('pdf.disposisi', ['tanggal' => now(), 'rows' => Permohonan::query()->whereKey($p->id)->with(['produk', 'parameter.analis', 'parameter.lab', 'tahap.operator'])->get(),
            'labs' => \App\Models\Lab::query()->with('penyelia')->get(), 'kodeParam' => collect(),
            'petugasPreparasi' => 'Penyelia Preparasi', 'mengetahui' => 'Dyah Setyawati, S.Pi, M.P'])->render();
        $this->assertStringContainsString('( Penyelia Preparasi )', $html);
        $this->assertStringContainsString('( Dyah Setyawati, S.Pi, M.P )', $html);
    }

    public function test_satu_billing_simponi_untuk_beberapa_permohonan(): void
    {
        $a = $this->ajukan();
        $this->verifikasi($a);
        $b = $this->ajukan();
        $this->verifikasi($b);
        foreach ([$a, $b] as $p) {
            $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi('820261203451204', 'CV. BAHARI DEMO', 621000)])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
        }
        $this->assertSame(['820261203451204', '820261203451204'], [$a->fresh()->kode_billing, $b->fresh()->kode_billing]);
        $this->assertSame(Status::MenungguPembayaran, $b->fresh()->status);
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
