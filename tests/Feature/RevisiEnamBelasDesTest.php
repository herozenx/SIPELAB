<?php

namespace Tests\Feature;

use App\Enums\JenisBayar;
use App\Models\Permohonan;
use App\Models\TandaTangan;
use App\Models\TtdPejabat;
use App\Models\User;
use App\Services\Workflow;
use App\Support\Organoleptik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Revisi hasil Zoom dengan Balai, 16 Desember. */
class RevisiEnamBelasDesTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function html(string $view, array $data): string
    {
        return view($view, $data)->render();
    }

    private function sampaiDiLab(array $kode): Permohonan
    {
        $p = $this->ajukan('pengguna@lab.local', $kode);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);

        return $p->fresh();
    }

    public function test_pengguna_memilih_surveilen_monitoring_uji_ulang_dan_petugas_bisa_mengganti(): void
    {
        foreach (['SURVEILEN' => 'SP.S', 'MONITORING' => 'SP.MN', 'UJI_ULANG' => 'SP.UU'] as $jenis => $awalan) {
            $p = $this->ajukan(tambahan: ['jenis_layanan' => $jenis]);
            $this->assertSame($jenis, $p->jenis_bayar->value);
            $this->assertSame($awalan, $p->jenis_bayar->kodeSurat());
            $this->assertNull($p->kode_sampel);
        }
        $this->verifikasi($p, 'SURVEILEN', 'admin@lab.local');
        $this->assertSame(JenisBayar::Surveilen, $p->fresh()->jenis_bayar);
        $this->suratTugas($p);
        $this->assertStringStartsWith('SP.S/', $this->tangani($p, 'kimia@lab.local'));
    }

    public function test_lab_internal_dan_eksternal_bisa_dicentang_dua_duanya(): void
    {
        $kaji = ['kesimpulan' => 'dapat', 'pilih_lab' => 1, 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]];
        $p = $this->ajukan();
        $url = "/permohonan/{$p->id}/verifikasi";
        $this->as('admin@lab.local')->post($url, $kaji)->assertSessionHasErrors('lab_uji');
        $this->as('admin@lab.local')->post($url, $kaji + ['lab_uji' => ['internal', 'eksternal']])->assertSessionHasErrors('catatan_eksternal');
        $this->as('admin@lab.local')->post($url, $kaji + ['lab_uji' => ['internal', 'eksternal'], 'catatan_eksternal' => 'Kadar air diuji di luar'])->assertSessionHas('success');
        $this->assertSame(['dapat', 'eksternal'], $p->fresh()->kesimpulanKaji());

        // Kedua kotak tercentang di FPPCU.
        $this->registrasi($p);
        $html = $this->html('pdf.fppcu', ['p' => $p->fresh(), 'nomor' => 'X', 'mengetahui' => '']);
        $this->assertMatchesRegularExpression('/&#9745;<\/span> Permintaan dapat dilayani/', $html);
        $this->assertMatchesRegularExpression('/&#9744;<\/span> Permintaan tidak dapat dilayani/', $html);
        $this->assertMatchesRegularExpression('/&#9745;<\/span> Laboratorium eksternal/', $html);

        // Metabolit nitrofuran ditulis nama lengkapnya di FPPCU.
        $n = $this->ajukan(kode: ['AHD', 'SEM']);
        $html = $this->html('pdf.fppcu', ['p' => $n->fresh(), 'nomor' => 'X', 'mengetahui' => '']);
        $this->assertStringContainsString('Metabolit Nitrofurantoin (AHD)<br>Metabolit Nitrofurazone (SEM)', $html);
        $n = $this->ajukan(kode: ['AOZ', 'AMOZ']);
        $html = $this->html('pdf.fppcu', ['p' => $n->fresh(), 'nomor' => 'X', 'mengetahui' => '']);
        $this->assertStringContainsString('Residu AOZ 3-amino-2-oxazolidinone (furazolidone)', $html);
        $this->assertStringContainsString('Residu AMOZ 3-amino-5-morpholinomethyl-2-oxazolidinone (furaltadone)', $html);

        // Data lama tanpa lab_uji tetap terbaca.
        $this->assertSame(['eksternal'], (new Permohonan(['kaji_ulang' => ['kesimpulan' => 'eksternal']]))->kesimpulanKaji());
    }

    public function test_tanda_tangan_pemohon_penerima_dan_preparasi_wajib_lalu_tercetak(): void
    {
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Tanda tangan pemohon');
        $isi = ['jenis_layanan' => 'MANDIRI', 'nama_sampel' => 'Udang', 'jenis_komoditas' => 'Krustasea', 'jumlah_sampel' => 1, 'berat' => '500 g',
            'alamat' => 'Jalan Rungkut', 'setuju' => ['metode' => 1, 'biaya' => 1, 'waktu' => 1], 'parameter' => $this->idParameter('H')];
        $this->as('pengguna@lab.local')->post('/permohonan', $isi + ['paraf' => ''])->assertSessionHasErrors('paraf');
        $this->as('pengguna@lab.local')->post('/permohonan', $isi + ['paraf' => 'data:image/png;base64,'.base64_encode('<svg onload=x>')])->assertSessionHasErrors('paraf');

        $p = $this->ajukan(kode: ['H']);
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid'])->assertSessionHas('success');
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSeeInOrder(['Tanda tangan Petugas Penerima Contoh Uji', 'id="penerima_nama"'], false);
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/registrasi", ['jenis_bayar' => 'MANDIRI', 'penerima_nama' => 'Umi Faristin, A.Md.Pi', 'paraf' => ''])->assertSessionHasErrors('paraf');
        $this->registrasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1'])->assertSessionHas('success');
        $this->as('preparasi@lab.local')->post("/permohonan/{$p->id}/preparasi", ['petugas_preparasi' => 'Mokmin', 'paraf' => ''])->assertSessionHasErrors('paraf');
        $this->preparasi($p);
        $this->assertSame(['PEMOHON', 'PENERIMA', 'PREPARASI'], TandaTangan::query()->where('permohonan_id', $p->id)->orderBy('id')->pluck('jenis')->all());

        $this->assertSame(2, substr_count($this->html('pdf.bukti-terima', ['p' => $p->fresh()]), $this->paraf()));
        $this->assertSame(2, substr_count($this->html('pdf.fppcu', ['p' => $p->fresh(), 'nomor' => 'X', 'mengetahui' => '']), $this->paraf()));
        foreach (['bukti-terima.pdf', 'fppcu.pdf', 'surat-tugas.pdf'] as $f) {
            $this->as('admin@lab.local')->get("/permohonan/{$p->id}/{$f}")->assertOk();
        }
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
    }

    public function test_tanda_tangan_pejabat_otomatis_di_fppcu_dan_surat_tugas(): void
    {
        $this->as('admin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1', 'gambar' => $this->png()])->assertForbidden();
        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1'])->assertSessionHasErrors('gambar');
        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1', 'gambar' => $this->png()])->assertSessionHas('success');
        $dyah = TtdPejabat::gambar('Dyah Setyawati, S.Pi, M.P');
        $this->assertStringStartsWith('data:image/png;base64,', $dyah);
        $this->as('superadmin@lab.local')->get('/admin/pengaturan')->assertOk()->assertSee('alt="Tanda tangan Dyah', false);

        $p = $this->sampaiDiLab(['H']);
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}/surat-tugas.pdf")->assertOk();
        $surat = $p->suratTugas()->with(['lab', 'penyelia'])->get();
        $html = $this->html('pdf.surat-tugas', ['p' => $p, 'surat' => $surat, 'parameter' => $p->parameter, 'labs' => $surat->pluck('lab'),
            'penandaTangan' => ['nama' => 'Dyah', 'nip' => '', 'ttd' => $dyah]]);
        $this->assertStringContainsString($dyah, $html);
        $this->assertStringContainsString($surat[0]->penyelia->nama, $html);
        $this->assertStringNotContainsString('(Penyelia', $html);

        // Lembar Disposisi: tanda tangan Bu Dyah di bagian Mengetahui.
        $lembar = '';
        \Illuminate\Support\Facades\View::composer('pdf.disposisi', function ($v) use (&$lembar) {
            $lembar = $v->getData();
        });
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame($dyah, $lembar['ttdMengetahui']);
        $this->assertStringContainsString($dyah, $this->html('pdf.disposisi', $lembar));

        // Nama ilmiah di Lembar Disposisi miring (Zoom 16 Des).
        $this->assertStringContainsString('<i>Escherichia coli</i>', $this->html('pdf.disposisi', ['kodeParam' => collect(['Escherichia coli'])] + $lembar));

        // Penyelia yang menerima surat tugas ikut bertanda tangan.
        $penyelia = $surat[0]->penyelia;
        $penyelia->forceFill(['nip' => '19820303 200912 1 001'])->save();
        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 'u'.$penyelia->id, 'gambar' => $this->png()])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertTrue($lembar['ttdPenyelia']->has($penyelia->nama));
        $this->assertSame(2, substr_count($this->html('pdf.disposisi', ['ttdPreparasi' => null] + $lembar), '<img src="data:image/png') - substr_count($this->html('pdf.disposisi', ['ttdPreparasi' => null, 'ttdMengetahui' => null, 'ttdPenyelia' => collect()] + $lembar), '<img src="data:image/png'));

        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1', 'hapus' => 1])->assertSessionHas('success');
        $this->assertNull(TtdPejabat::gambar('Dyah Setyawati, S.Pi, M.P'));
    }

    public function test_penyelia_tanda_tangan_dengan_mouse_di_disposisi_dan_pengaturan(): void
    {
        $p = $this->sampaiDiLab(['H']);
        $penyelia = $p->suratTugas()->first()->penyelia;
        $url = "/permohonan/{$p->id}/disposisi";
        $isi = ['analis' => [$p->parameter()->value('id') => '']];
        $this->as($penyelia->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('id="ttd-penyelia"', false);
        $this->as($penyelia->email)->post($url, $isi + ['paraf' => 'data:text/html;base64,AAAA'])->assertSessionHasErrors('paraf');
        // Boleh dikosongkan.
        $this->as($penyelia->email)->post($url, $isi + ['paraf' => ''])->assertSessionHasNoErrors();
        $this->assertNull(TtdPejabat::penyelia($penyelia));
        $this->as($penyelia->email)->post($url, $isi + ['gambar' => \Illuminate\Http\UploadedFile::fake()->create('ttd.pdf', 5, 'application/pdf')])->assertSessionHasErrors('gambar');

        $lembar = [];
        \Illuminate\Support\Facades\View::composer('pdf.disposisi', function ($v) use (&$lembar) {
            $lembar = $v->getData();
        });
        // Gambar dari Pengaturan dipakai bila penyelia belum tanda tangan sendiri.
        TtdPejabat::query()->create(['nama' => $penyelia->nama, 'gambar' => 'data:image/png;base64,LAMA']);
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame('data:image/png;base64,LAMA', $lembar['ttdPenyelia'][$penyelia->nama]);
        $this->as($penyelia->email)->post($url, $isi + ['paraf' => $this->paraf()])->assertSessionHasNoErrors()->assertSessionHas('success', 'Disposisi disimpan.');
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame($this->paraf(), $lembar['ttdPenyelia'][$penyelia->nama]);
        $this->as($penyelia->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('Otomatis dicetak di Lembar Disposisi');
        // Sampel lain dengan penyelia yang sama: tanda tangannya langsung ikut, tanpa menggambar lagi.
        $lain = $this->sampaiDiLab(['H']);
        $this->as($penyelia->email)->get("/permohonan/{$lain->id}")->assertOk()->assertSee('Otomatis dicetak di Lembar Disposisi')->assertSee($this->paraf(), false);
        $p->forceFill(['masuk_lab_at' => now()->subDays(3)])->save();
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame([$lain->id], $lembar['rows']->pluck('id')->all());
        $this->assertSame($this->paraf(), $lembar['ttdPenyelia'][$penyelia->nama]);
        // Unggah berkas di form yang sama menggantikan yang lama.
        TtdPejabat::query()->where('nama', $penyelia->nama)->update(['gambar' => 'data:image/png;base64,LAMA']);
        $this->as($penyelia->email)->post("/permohonan/{$lain->id}/disposisi", ['analis' => [$lain->parameter()->value('id') => ''], 'gambar' => $this->png()])->assertSessionHasNoErrors();
        $this->assertSame($this->paraf(), TtdPejabat::penyelia($penyelia));

        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1', 'paraf' => 'data:text/html;base64,AAAA'])->assertSessionHasErrors('paraf');
        $this->as('superadmin@lab.local')->post('/admin/pengaturan/tanda-tangan', ['penanda' => 's1', 'paraf' => $this->paraf()])->assertSessionHasNoErrors();
        $this->assertSame($this->paraf(), TtdPejabat::gambar('Dyah Setyawati, S.Pi, M.P'));
    }

    public function test_penyelia_yang_tanda_tangan_bebas_dipilih_tidak_terikat_akun(): void
    {
        $p = $this->sampaiDiLab(['H']);
        $akun = $p->suratTugas()->first()->penyelia;
        $akun->forceFill(['nip' => null])->save();
        $buat = fn (string $nama, string $email, string $nip, int $lab) => User::query()->create(['nama' => $nama, 'email' => $email, 'password' => 'Lab12345!',
            'role' => 'penyelia', 'lab_id' => $lab, 'nip' => $nip, 'aktif' => true]);
        $laminem = $buat('Laminem, S.Pi, M.P', 'laminem@lab.local', '19700101 200001 2 001', $akun->lab_id);
        $zaki = $buat('Penyelia Lab Lain, S.Pi', 'lain@lab.local', '19700102 200001 2 002', \App\Models\Lab::query()->where('id', '!=', $akun->lab_id)->value('id'));
        $p->suratTugas()->update(['penyelia_id' => $laminem->id]);
        $lembar = [];
        \Illuminate\Support\Facades\View::composer('pdf.disposisi', function ($v) use (&$lembar) {
            $lembar = $v->getData();
        });
        $url = "/permohonan/{$p->id}/disposisi";
        $isi = ['analis' => [$p->parameter()->value('id') => '']];

        // Penyelia tidak terpilih otomatis: harus dipilih dulu.
        $this->as($akun->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('– Pilih penyelia –')
            ->assertDontSee('<option value="'.$laminem->id.'" selected>', false)->assertSee($zaki->nama);
        $this->as($akun->email)->post($url, $isi + ['penanda' => $laminem->id, 'paraf' => $this->paraf()])->assertSessionHasNoErrors();
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame($laminem->nama, $lembar['penyelia'][$akun->lab_id]);
        $this->assertStringContainsString($this->paraf(), $this->html('pdf.disposisi', $lembar));

        // Pilih orang lain, juga dari lab lain: nama dan tanda tangannya ikut; Surat Tugas tidak berubah.
        TtdPejabat::query()->create(['nama' => $zaki->nama, 'gambar' => 'data:image/png;base64,ZAKI']);
        $this->as($akun->email)->post($url, $isi + ['penanda' => $zaki->id])->assertSessionHasNoErrors()->assertSessionHas('success', 'Disposisi disimpan.');
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
        $this->assertSame($zaki->nama, $lembar['penyelia'][$akun->lab_id]);
        $this->assertSame('data:image/png;base64,ZAKI', $lembar['ttdPenyelia'][$zaki->nama]);
        $this->assertSame($laminem->id, $p->suratTugas()->value('penyelia_id'));
        $this->assertSame($this->paraf(), TtdPejabat::gambar($laminem->nama));
        $this->as($akun->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('<option value="'.$zaki->id.'" selected>', false);

        // Hanya penyelia di daftar.
        $this->as($akun->email)->post($url, $isi + ['penanda' => $this->u('pengguna@lab.local')->id])->assertSessionHasErrors('penanda');
    }

    public function test_pengguna_jasa_memperbarui_alamat_dan_telepon(): void
    {
        $lama = $this->ajukan('pengguna@lab.local', ['H']);
        $alamatLama = $lama->alamat;
        $admin = $this->u('pengguna@lab.local');
        $buat = fn (string $email, string $pt) => User::query()->create(['nama' => 'Operator', 'email' => $email, 'password' => 'Lab12345!', 'role' => 'pengguna_jasa',
            'induk_id' => $admin->id, 'instansi' => $pt, 'alamat' => 'Jl. Operator 1', 'telepon' => '+6281200000000', 'aktif' => true]);
        $satuPt = $buat('op1@lab.local', $admin->instansi);
        $ptLain = $buat('op2@lab.local', 'PT Lain');

        $this->as('pengguna@lab.local')->get('/akun')->assertOk()->assertSee('Perbarui data');
        $this->as('pengguna@lab.local')->put('/akun/profil', ['alamat' => '', 'telepon' => '12'])->assertSessionHasErrors(['alamat', 'telepon']);
        $this->as('pengguna@lab.local')->put('/akun/profil', ['alamat' => 'Jl. Baru No. 9, Sukolilo, Surabaya', 'telepon' => '0812-3456-7890', 'instansi' => 'PT Palsu', 'role' => 'superadmin'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $admin->refresh();
        $this->assertSame(['Jl. Baru No. 9, Sukolilo, Surabaya', '+6281234567890'], [$admin->alamat, $admin->telepon]);
        $this->assertNotSame('PT Palsu', $admin->instansi);
        $this->assertSame('pengguna_jasa', $admin->role->value);
        $this->assertSame('Jl. Baru No. 9, Sukolilo, Surabaya', $satuPt->fresh()->alamat);
        $this->assertSame('Jl. Operator 1', $ptLain->fresh()->alamat);
        $this->assertSame($alamatLama, $lama->fresh()->alamat);

        // Operator satu PT hanya mengubah teleponnya; operator PT lain juga alamat PT-nya.
        $this->as('op1@lab.local')->put('/akun/profil', ['alamat' => 'Jl. Tidak Boleh', 'telepon' => '081211112222'])->assertSessionHasNoErrors();
        $this->assertSame(['Jl. Baru No. 9, Sukolilo, Surabaya', '+6281211112222'], [$satuPt->fresh()->alamat, $satuPt->fresh()->telepon]);
        $this->as('op2@lab.local')->put('/akun/profil', ['alamat' => 'Jl. PT Lain 2', 'telepon' => '081211113333'])->assertSessionHasNoErrors();
        $this->assertSame('Jl. PT Lain 2', $ptLain->fresh()->alamat);
        $this->as('admin@lab.local')->put('/akun/profil', ['telepon' => '081211113333'])->assertForbidden();
        $this->as('admin@lab.local')->get('/akun')->assertOk()->assertDontSee('Perbarui data');
    }

    public function test_hasil_ecoli_dan_salmonella_dipilih_negatif_atau_positif(): void
    {
        $p = $this->sampaiDiLab(['E1', 'S', 'E2']);
        [$e, $s, $apm] = array_map(fn ($k) => $p->parameter()->where('kode', $k)->value('id'), ['E1', 'S', 'E2']);
        $this->as('mikro@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('type="radio" name="hasil['.$e.'][hasil]" value="Positif/25 g"', false)
            ->assertSee('type="radio" name="hasil['.$s.'][hasil]" value="Negatif/25 g"', false)
            ->assertDontSee('type="radio" name="hasil['.$apm.'][hasil]"', false);
        $url = "/permohonan/{$p->id}/hasil";
        $this->as('mikro@lab.local')->post($url, ['aksi' => 'simpan', 'hasil' => [$e => ['hasil' => 'ND']]])->assertSessionHas('error');
        $this->as('mikro@lab.local')->post($url, ['aksi' => 'simpan', 'hasil' => [
            $e => ['hasil' => 'Positif/25 g'], $s => ['hasil' => 'Negatif'], $apm => ['hasil' => '< 3 APM/g'],
        ]])->assertSessionHas('success');
        $this->assertSame(['Positif/25 g', 'Negatif/25 g', '< 3 APM/g'], array_map(fn ($id) => $p->parameter()->whereKey($id)->value('hasil'), [$e, $s, $apm]));
    }

    public function test_organoleptik_dinilai_enam_panelis_dan_lhp_memuat_kolom_terisi(): void
    {
        $p = $this->sampaiDiLab(['O']);
        $o = $p->parameter()->value('id');
        $url = "/permohonan/{$p->id}/hasil";
        $isi = fn (array $lk, string $aksi = 'selesai') => $this->as('organo@lab.local')
            ->post($url, ['aksi' => $aksi, 'hasil' => [$o => ['memenuhi' => '1', 'hasil' => 'diketik']], 'lk' => $lk]);
        $isi([])->assertSessionHas('error');

        $lk = $this->pilihPanelis($p);
        $id = $this->panelis();
        $this->as('organo@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Panelis 1')->assertSee('Rata-rata')->assertDontSee('hasil['.$o.'][hasil]', false);
        // Nilai di luar 1 sampai 9 ditolak; kolom yang baru diisi sebagian panelis belum bisa diselesaikan.
        $salah = $lk;
        $salah[$o]['skor'][$id[0]]['bau'] = '10';
        $isi($salah)->assertSessionHas('error');
        $kurang = $lk;
        unset($kurang[$o]['skor'][$id[0]]['bau']);
        $isi($kurang)->assertSessionHas('error');

        // Lima panelis 7, satu panelis 9: rata-rata 7,3. Kolom kosong tidak ikut.
        $lk[$o]['skor'][$id[0]]['kenampakan'] = '9';
        $isi($lk)->assertSessionHas('success');
        $this->assertSame('Kenampakan 7,3; Bau 7; Tekstur 7', $p->parameter()->value('hasil'));
        $this->as('admin@lab.local')->get('/disposisi.pdf')->assertOk();
    }

    public function test_hitungan_organoleptik(): void
    {
        $panelis = array_map(fn ($i) => ['id' => $i, 'nama' => "P{$i}"], range(1, 6));
        $l = Organoleptik::rapikan(['jenis' => 'segar', 'skor' => array_fill_keys(range(1, 7), ['insang' => '8,5', 'rasa' => '9', 'bau' => ''])], $panelis);
        $this->assertCount(6, $l['skor']); // panelis di luar pilihan dibuang
        $this->assertSame(['Insang' => '8,5'], Organoleptik::rata($l)); // "rasa" bukan kolom produk segar
        $this->assertNull(Organoleptik::teks(['jenis' => 'segar', 'skor' => []]));
        $this->assertNull(Organoleptik::teks(null));
        // Kolom tambahan dari form LHPS Balai (22 Des).
        $isi = fn (string $jenis, array $nilai) => Organoleptik::teks(Organoleptik::rapikan(['jenis' => $jenis, 'skor' => array_fill_keys(range(1, 6), $nilai)], $panelis));
        $this->assertSame('Tekstur 7; Daging 8; Rasa 7', $isi('beku', ['tekstur' => '7', 'daging' => '8', 'rasa' => '7']));
        $this->assertSame('Konsistensi 8', $isi('kaleng', ['konsistensi' => '8', 'daging' => '7']));
        $this->assertSame('kaleng', Organoleptik::jenisBawaan('Lainnya', 'Kaleng'));
        $this->assertSame('kaleng', Organoleptik::jenisBawaan(null, 'kaleng'));
        $this->assertSame('kering', Organoleptik::jenisBawaan(' kering ', null));
    }

    public function test_catatan_validasi_tercetak_di_lhp_dan_ikut_disidik(): void
    {
        $p = $this->sampaiDiLab(['H']);
        $this->ujiLab($p, 'kimia@lab.local', hasil: 'ND');
        $this->parafSemua($p, ['penyelia.kimia@lab.local']);
        $this->as('superadmin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('catatan ini dicetak di LHP');
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/periksa", ['cek' => ['identitas' => 1, 'parameter' => 1, 'hasil' => 1], 'catatan' => 'Sampel diterima dalam kondisi mencair'])->assertSessionHas('success');
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertSee('Catatan yang dicetak di LHP');
        $this->parafAdmin($p);
        $this->sahkan($p);
        $lhu = $p->fresh()->lhu;
        $wf = app(Workflow::class);
        $this->assertTrue($wf->lhuUtuh($lhu));
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}/lhp")->assertOk()->assertSee('Sampel diterima dalam kondisi mencair');
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}/lhp.pdf")->assertOk();

        $p->persetujuan()->where('jenis', 'PERIKSA')->update(['catatan' => 'diubah']);
        $this->assertFalse($wf->lhuUtuh($lhu->fresh()));
        // LHP versi lama tidak menampilkan catatan internal.
        $lhu->versi_sidik = 6;
        $this->assertNull($lhu->catatanValidasi());
    }

    public function test_admin_lab_mengecek_dan_membetulkan_data_pengguna_jasa(): void
    {
        $p = $this->ajukan();
        $u = $this->u('pengguna@lab.local');
        $pr = $p->produk()->first();
        $isi = ['pelanggan' => 'CV Bahari Jaya', 'alamat' => (string) $p->alamat, 'kontak_nama' => 'Rini Hapsari S.', 'pelanggan_telepon' => $u->telepon,
            'produk' => [$pr->id => ['nama' => 'Udang Beku', 'komoditas' => 'Krustasea', 'jumlah' => 2, 'berat' => '1 kg']]];
        foreach (['pengguna', 'kimia', 'bendahara', 'operator'] as $akun) {
            $this->as("{$akun}@lab.local")->post("/permohonan/{$p->id}/cek-data", $isi)->assertForbidden();
        }
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Cek data pengguna jasa')->assertSee('Belum dicek');
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/cek-data", ['alamat' => ''] + $isi)->assertSessionHasErrors('alamat');
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/cek-data", $isi)->assertSessionHasNoErrors()->assertSessionHas('success');
        $q = $p->fresh();
        $this->assertSame(['CV Bahari Jaya', 'Rini Hapsari S.', 'Udang Beku', 2], [$q->namaPelanggan(), $q->namaKontak(), $q->nama_sampel, $q->jumlah_sampel]);
        $this->assertNotNull($q->data_dicek_at);
        $this->assertFalse($q->diinputPetugas());
        // Tanpa centang, akun pengguna jasa tidak berubah.
        $this->assertSame(['CV Bahari Demo', 'Rini Hapsari'], [$u->fresh()->instansi, $u->fresh()->nama]);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('CV Bahari Jaya')->assertDontSee('Cek data pengguna jasa');

        // Dengan centang, akun ikut dibetulkan.
        $r = $this->ajukan();
        $pr = $r->produk()->first();
        $isi['produk'] = [$pr->id => ['nama' => $pr->nama, 'komoditas' => $pr->komoditas, 'jumlah' => 1, 'berat' => $pr->berat]];
        $this->as('admin@lab.local')->post("/permohonan/{$r->id}/cek-data", $isi + ['ke_akun' => 1])->assertSessionHas('success');
        $this->assertSame(['CV Bahari Jaya', 'Rini Hapsari S.'], [$u->fresh()->instansi, $u->fresh()->nama]);

        // Produk milik permohonan lain tidak bisa diubah lewat sini.
        $this->as('admin@lab.local')->post("/permohonan/{$r->id}/cek-data", ['produk' => [$p->produk()->value('id') => ['nama' => 'Bajakan', 'komoditas' => 'xx', 'jumlah' => 1, 'berat' => '1']]] + $isi);
        $this->assertSame('Udang Beku', $p->produk()->value('nama'));
    }

    public function test_data_tidak_bisa_diubah_setelah_lhp_disahkan(): void
    {
        $p = $this->sampaiSelesai();
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertDontSee('Cek data pengguna jasa');
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/cek-data", ['pelanggan' => 'X Y'])->assertForbidden();
    }

    public function test_catatan_balai_bukti_terima_pilihan_hasil_dan_sebutan_panelis(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p, 'TEST_RESULT');
        $p->refresh()->forceFill(['kemasan' => 'Karton (MC)', 'kaji_ulang' => ['kesimpulan' => 'dapat', 'lab_uji' => ['internal', 'eksternal']]])->save();
        $html = $this->html('pdf.bukti-terima', ['p' => $p->fresh()]);
        foreach (['(Test Result)', '(terlampir)', '(MC)'] as $kurung) {
            $this->assertStringNotContainsString($kurung, $html);
        }
        $this->assertStringContainsString('Karton', $html);

        foreach (['E1' => true, 'S' => true, 'VC' => true, 'LM' => true, 'E2' => false, 'A' => false] as $kode => $pilih) {
            $this->assertSame($pilih, (new \App\Models\PermohonanParameter(['kode' => $kode]))->pilihanHasil() !== [], $kode);
        }

        $this->assertSame('Administrasi Organoleptik', $this->u('organo@lab.local')->jabatan()); // bukan Panelis Standar di SK
        $this->assertSame('Panelis Organoleptik', $this->u('organo@lab.local')->forceFill(['panelis_organoleptik' => true])->jabatan());
        $this->assertSame('Analis/Laboran', $this->u('mikro@lab.local')->labelPeran());
    }
}
