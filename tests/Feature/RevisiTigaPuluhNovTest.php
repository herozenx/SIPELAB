<?php

namespace Tests\Feature;

use App\Enums\Status;
use App\Models\Lab;
use App\Models\Permohonan;
use App\Models\TahapLab;
use App\Models\User;
use App\Services\Workflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/**
 * Masukan 27-30 Nov 2026: bug tabel agenda, norma waktu per parameter (Pak Zaki), permohonan dimasukkan petugas
 * (Amidya), penandatangan LHP dipilih, dan akun personel sesuai Struktur SMMI 2026.
 */
class RevisiTigaPuluhNovTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    public function test_norma_waktu_mengikuti_lama_uji_parameter_terpanjang(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 09:00', config('app.timezone'))); // Senin
        $p = $this->ajukan('pengguna@lab.local', ['O', 'E1', 'H']); // 1, 4, 3 hari kerja
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);

        $norma = TahapLab::query()->where('permohonan_id', $p->id)->with('lab')->get()->mapWithKeys(fn ($t) => [$t->lab->nama => $t->norma_hari]);
        $this->assertSame(['Kimia' => 3, 'Mikrobiologi' => 4, 'Organoleptik' => 1], $norma->sortKeys()->all());
        // Mulai Senin 30 Nov + 4 hari kerja = Jumat 4 Des.
        $this->assertSame('2026-12-04', $p->fresh()->target_selesai_at->setTimezone(config('app.timezone'))->format('Y-m-d'));

        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('4 hari kerja sejak pengujian dimulai');
        $this->as('mikro@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Lama uji 4 hari kerja');
        $this->get('/panduan')->assertOk()->assertSee('sejak tanggal pengujian');
        Carbon::setTestNow();
    }

    /** Zoom 16 Des: sampel masuk Sabtu, penyelia menugaskan Senin, jadi tanggal pengujian di LHP Senin dan target ikut bergeser. */
    public function test_tanggal_pengujian_sejak_penyelia_menugaskan_analis(): void
    {
        $tgl = fn ($d) => $d->setTimezone(config('app.timezone'))->format('Y-m-d');
        Carbon::setTestNow(Carbon::parse('2026-12-12 13:00', config('app.timezone'))); // Sabtu
        $p = $this->ajukan('pengguna@lab.local', ['O', 'E1', 'H']);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->assertSame('2026-12-12', $tgl($p->fresh()->mulaiUji()));

        $tugas = function (string $lab, string $analis) use ($p) {
            $u = $this->u($analis);
            $id = $p->parameter()->where('lab_id', $u->lab_id)->pluck('id');
            $this->as("penyelia.{$lab}@lab.local")->post("/permohonan/{$p->id}/disposisi", ['analis' => $id->mapWithKeys(fn ($x) => [$x => $u->id])->all()])->assertSessionHas('success');
        };
        Carbon::setTestNow(Carbon::parse('2026-12-14 08:00', config('app.timezone'))); // Senin
        $tugas('mikro', 'mikro@lab.local');
        $p = $p->fresh();
        $this->assertSame('2026-12-14', $tgl($p->mulaiUji()));
        $this->assertSame('2026-12-12', $tgl($p->masuk_lab_at), 'Lembar Disposisi dan agenda tetap memakai tanggal masuk lab.');
        $this->assertSame('2026-12-18', $tgl($p->target_selesai_at)); // Senin + 4 hari kerja
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('4 hari kerja sejak pengujian dimulai');

        // Mengganti analis besoknya tidak menggeser tanggal; lab lain yang menyusul tidak memajukan atau memundurkan awalnya.
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00', config('app.timezone')));
        $tugas('mikro', 'mikro2@lab.local');
        $tugas('kimia', 'kimia@lab.local');
        $p = $p->fresh();
        $this->assertSame('2026-12-14', $tgl($p->mulaiUji()));
        $this->assertSame('2026-12-18', $tgl($p->target_selesai_at));

        foreach (['organo@lab.local', 'mikro2@lab.local', 'kimia@lab.local'] as $e) {
            $this->ujiLab($p, $e);
        }
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);
        $html = '';
        view()->composer('pdf.lhp', function ($v) use (&$html) {
            $html = $html ?: view()->file($v->getPath(), $v->getData())->render();
        });
        $r = $this->as('operator@lab.local')->get("/permohonan/{$p->id}/lhp.pdf")->assertOk();
        $this->assertStringContainsString('14 Desember 2026 – 15 Desember 2026', $html);
        if ($ke = getenv('LAPORAN_KE')) {
            file_put_contents($ke.'/lhp.pdf', $r->getContent());
        }
        Carbon::setTestNow();
    }

    public function test_parameter_tanpa_lama_uji_memakai_norma_lab_dan_bisa_diatur_admin(): void
    {
        $kimia = Lab::query()->where('nama', 'Kimia')->firstOrFail();
        $this->assertSame(2, app(Workflow::class)->normaHari((new Permohonan)->forceFill(['id' => 0]), $kimia->id, $kimia->norma_hari)); // tanpa parameter -> cadangan

        $ka = \App\Models\ParameterUji::query()->where('kode', 'KA')->firstOrFail();
        $this->assertNull($ka->lama_uji_hari);
        $this->as('superadmin@lab.local')->put("/admin/parameter/{$ka->id}", [
            'kode' => 'KA', 'nama' => $ka->nama, 'bidang' => $ka->bidang, 'lab_id' => $ka->lab_id, 'metode' => $ka->metode,
            'tarif' => 0, 'urutan' => $ka->urutan, 'akreditasi' => 0, 'aktif' => 1, 'lama_uji_hari' => 2,
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $ka->fresh()->lama_uji_hari);
    }

    public function test_petugas_memasukkan_permohonan_surveilen_atas_nama_pelanggan(): void
    {
        $this->as('admin@lab.local')->get('/permohonan/baru')->assertOk()
            ->assertSee('Masukkan permohonan')->assertSee('Surveilen')->assertDontSee('Uji Banding');
        $this->as('operator@lab.local')->get('/permohonan/baru')->assertOk()->assertSee('Pengujian Eksternal');

        $isi = [
            'pelanggan' => 'PT Samudra Jaya', 'alamat' => 'Jl. Tambak Oso 12, Sidoarjo', 'pelanggan_telepon' => '031 7654321',
            'produk' => [['komoditas' => 'Krustasea', 'nama' => 'Udang Beku', 'jumlah' => 1, 'berat' => '500 g', 'parameter' => $this->idParameter('O', 'E1', 'H')]],
        ];
        // Hanya Admin Lab dan Operator (Pak Eka 25 Nov); peran lain tidak melihat menunya dan ditolak.
        foreach (['superadmin', 'administrasi', 'bendahara', 'pj', 'mikro'] as $akun) {
            $this->as("{$akun}@lab.local")->get('/permohonan/baru')->assertForbidden();
            $this->as("{$akun}@lab.local")->post('/permohonan', $isi + ['jenis_layanan' => 'EKSTERNAL'])->assertForbidden();
            $this->as("{$akun}@lab.local")->get('/permohonan')->assertOk()->assertDontSee('Masukkan permohonan')->assertDontSee('Masukkan Permohonan');
        }
        // Pengujian Eksternal: kode SP.PE.
        $this->as('admin@lab.local')->post('/permohonan', $isi + ['jenis_layanan' => 'EKSTERNAL'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringStartsWith('SP.PE/', Permohonan::query()->latest('id')->firstOrFail()->kode_sampel);
        // Jenis layanan pengguna jasa tidak bisa dipilih petugas; pelanggan wajib diisi.
        $this->as('admin@lab.local')->post('/permohonan', $isi + ['jenis_layanan' => 'MANDIRI'])->assertSessionHasErrors('jenis_layanan');
        $this->as('admin@lab.local')->post('/permohonan', ['pelanggan' => ''] + $isi + ['jenis_layanan' => 'SURVEILEN'])->assertSessionHasErrors('pelanggan');

        $this->as('operator@lab.local')->post('/permohonan', $isi + ['jenis_layanan' => 'SURVEILEN'])->assertRedirect()->assertSessionHasNoErrors();
        $p = Permohonan::query()->latest('id')->firstOrFail();
        $this->assertSame('PT Samudra Jaya', $p->pelanggan);
        $this->assertSame('PT Samudra Jaya', $p->namaPelanggan());
        $this->assertStringStartsWith('SP.S/', $p->kode_sampel);
        $this->assertSame(Status::Diajukan, $p->status);
        $this->assertNull($p->pemohon_setuju_at);
        $this->as('administrasi@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertDontSee('Pemohon menyetujui');
        $this->assertNull(User::query()->where('email', 'operator@lab.local')->value('alamat')); // alamat akun petugas tidak diubah
        $this->as('operator@lab.local')->get('/permohonan?cari=Samudra')->assertOk()->assertSee($p->kode_sampel);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertNotFound();

        // Alur selanjutnya sama; layanan petugas dibayar di belakang.
        $this->verifikasi($p, 'SURVEILEN');
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);
        $p->refresh();
        $this->assertSame(Status::MenungguBilling, $p->status);
        $this->as('administrasi@lab.local')->get("/permohonan/{$p->id}/lhp")->assertOk()->assertSee('PT Samudra Jaya')->assertSee('Jl. Tambak Oso 12, Sidoarjo');
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}/bukti-terima.pdf")->assertOk();
        $this->assertTrue(app(Workflow::class)->lhuUtuh($p->lhu));
    }

    public function test_bu_dyah_bisa_dipilih_sebagai_penanda_surat_tugas(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSeeInOrder(['Dyah Setyawati, S.Pi, M.P', 'R Rudi Barmara, S.Pi, M.P.'])->assertDontSee('Ricat Pahlefi Hidayat');

        $penyelia = User::query()->where('role', 'penyelia')->get()->unique('lab_id')->pluck('id', 'lab_id')->all();
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penyelia' => $penyelia, 'penanda' => 's1'])->assertSessionHasNoErrors();
        $surat = \App\Models\SuratTugas::query()->where('permohonan_id', $p->id)->firstOrFail();
        $this->assertSame('Dyah Setyawati, S.Pi, M.P', $surat->penanda_nama);
        $this->assertSame('19780207 200212 2 001', $surat->penanda_nip);
        $this->as('admin@lab.local')->get("/permohonan/{$p->id}/surat-tugas.pdf")->assertOk();
    }

    public function test_penanda_tangan_lhp_dipilih_dan_dicetak(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);

        $this->as('pj@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Nama penanda tangan')->assertSee('Wiryadi, A.Md');
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ'])->assertSessionHasErrors('penanda');
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p99'])->assertSessionHasErrors('penanda');
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p2'])->assertSessionHasErrors('coret');
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p2', 'coret' => 'X'])->assertSessionHasErrors('coret');
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p2', 'coret' => 'POPULASI'])->assertSessionHasNoErrors();

        $lhu = $p->fresh()->lhu;
        $this->assertSame('Dyah Setyawati, S.Pi, M.P', $lhu->penanda_nama);
        $this->assertSame('19780207 200212 2 001', $lhu->penanda_nip);
        $this->assertSame(7, $lhu->versi_sidik);
        $this->assertTrue(app(Workflow::class)->lhuUtuh($lhu));
        $this->as('pj@lab.local')->get("/permohonan/{$p->id}/lhp")->assertOk()
            ->assertSee('Dyah Setyawati, S.Pi, M.P')->assertSee('NIP. 19780207 200212 2 001')->assertDontSee('Penanggung Jawab Lab</p>', false)
            ->assertSee('Ditandatangani<br>Secara Elektronik', false)
            // 14 Des: tanda tangan unggahan tidak dicetak; yang tampil di samping nama hanya paraf Admin Lab.
            ->assertDontSee('alt="Tanda tangan', false)->assertSee('alt="Paraf ', false)
            ->assertSee('<p class="font-bold">NIP. 19780207 200212 2 001</p>', false);

        // Yang tidak sesuai dicoret seperti LHP asli; pilihannya ikut disidik.
        $this->as('pj@lab.local')->get("/permohonan/{$p->id}/lhp")->assertOk()
            ->assertSee('<s>Kepala UPT</s>/Penanggung jawab Laboratorium**)', false)
            ->assertSee('<s>Hasil uji ini mewakili populasi yang diambil</s>/ Hasil uji ini hanya berlaku', false);
        $this->as('pj@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Dicoret di catatan nomor 1: Hasil uji ini mewakili populasi yang diambil');
        $sah = \App\Models\Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', 'SAH');
        (clone $sah)->update(['catatan' => 'CONTOH']);
        $this->assertFalse(app(Workflow::class)->lhuUtuh($lhu->fresh()));
        (clone $sah)->update(['catatan' => 'POPULASI']);
        $this->assertTrue(app(Workflow::class)->lhuUtuh($lhu->fresh()));

        // Nama penanda tangan ikut disidik: diubah di database -> LHP tidak lagi utuh.
        $lhu->forceFill(['penanda_nama' => 'Orang Lain'])->save();
        $this->assertFalse(app(Workflow::class)->lhuUtuh($lhu->fresh()));
    }

    public function test_daftar_penanda_lhp_diatur_di_pengaturan(): void
    {
        $s = $this->as('superadmin@lab.local')->get('/admin/pengaturan')->assertOk()->assertSee('Penandatangan LHP');
        $form = collect(\App\Models\Setting::DEFAULTS)->keys()->mapWithKeys(fn ($k) => [$k => \App\Models\Setting::get($k)])->all();
        $this->as('superadmin@lab.local')->put('/admin/pengaturan', ['penanda_lhp' => "Budi | 12ab"] + $form)->assertSessionHasErrors('penanda_lhp');
        $this->as('superadmin@lab.local')->put('/admin/pengaturan', ['penanda_lhp' => "  Budi Utomo | 19800101 200501 1 001 \n\n Sari "] + $form)->assertSessionHasNoErrors();
        $this->assertSame([
            'p1' => ['nama' => 'Budi Utomo', 'nip' => '19800101 200501 1 001'],
            'p2' => ['nama' => 'Sari', 'nip' => ''],
        ], \App\Models\Lhu::pilihanPenanda());
    }

    public function test_impor_personel_struktur_smmi(): void
    {
        $sebelum = User::query()->count();
        $this->artisan('sipelab:personel')->assertSuccessful();
        $this->assertSame($sebelum, User::query()->count()); // tanpa --simpan tidak menyimpan apa pun

        $this->artisan('sipelab:personel', ['--simpan' => true])->assertSuccessful();
        $this->assertSame($sebelum + 25, User::query()->count()); // 17 akun lab + 8 Panelis Standar yang belum punya akun (SK KEP.80, 16 Des)
        $zaki = User::query()->where('email', 'zaki.muhammad@lab.local')->firstOrFail();
        $this->assertSame('penyelia', $zaki->role->value);
        $this->assertSame('Mikrobiologi', $zaki->lab->nama);
        $this->assertTrue($zaki->wajib_ganti_password);
        $this->assertSame('Radionuklida', User::query()->where('email', 'iik.muslihul@lab.local')->firstOrFail()->lab->nama);

        $this->artisan('sipelab:personel', ['--simpan' => true])->assertSuccessful();
        $this->assertSame($sebelum + 25, User::query()->count()); // dijalankan ulang tidak membuat ganda
    }

    public function test_tabel_agenda_tidak_mendorong_form_keluar_panel(): void
    {
        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('fieldset{min-width:0}', $css);
    }
}
