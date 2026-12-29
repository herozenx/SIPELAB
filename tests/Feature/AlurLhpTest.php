<?php

namespace Tests\Feature;

use App\Enums\JenisBayar;
use App\Enums\Status;
use App\Enums\StatusIzin;
use App\Models\Dokumen;
use App\Models\Pengembalian;
use App\Models\Permohonan;
use App\Models\PermohonanParameter;
use App\Models\Persetujuan;
use App\Models\SuratTugas;
use App\Models\TahapLab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Revisi 2: peran baru, parameter uji, registrasi & surat tugas, periksa-paraf-sah, pengembalian, LHP rahasia + QR. */
class AlurLhpTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_alur_mandiri_lengkap_sampai_lhp_selesai(): void
    {
        Carbon::setTestNow('2026-11-19 09:00:00');
        $p = $this->ajukan();
        $this->assertSame(Status::Diajukan, $p->status);
        $this->assertSame(JenisBayar::Mandiri, $p->jenis_bayar);
        $this->assertSame('PMH-191126-001', $p->kode); // nomor internal permohonan
        $this->assertNull($p->kode_sampel);
        $this->assertSame(['E1', 'H', 'O'], $p->parameter()->pluck('kode')->sort()->values()->all());

        // Administrator: verifikasi -> diterima; Operator: registrasi -> kode sampel SP.M, menunggu billing.
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid'])->assertSessionHas('success');
        $this->assertSame(Status::Diterima, $p->fresh()->status);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('serahkan sampel ke loket');
        $this->registrasi($p);
        $p->refresh();
        $this->assertNull($p->kode_sampel);
        $this->assertSame(Status::MenungguBilling, $p->status);
        $this->assertSame('Beku', $p->bentuk);

        // Bendahara: cukup unggah PDF billing SIMPONI; kode, nama perusahaan, dan total dibaca otomatis (Zoom 3 Des).
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->png('billing.png')])->assertSessionHasErrors('berkas_billing');
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi('820260000000001', 'CV. BAHARI DEMO', 25000)])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(Status::MenungguPembayaran, $p->status);
        $this->assertSame(['820260000000001', 25000], [$p->kode_billing, $p->tagihan]);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('820260000000001')->assertSee('CV. BAHARI DEMO')->assertSee('Berkas dari SIMPONI')->assertDontSee('Bukti Tagihan PNBP')->assertDontSee('name="ntpn"', false);
        $this->as('pengguna@lab.local')->post("/permohonan/{$p->id}/bayar", ['bukti' => $this->png()])->assertSessionHas('success');
        $this->assertSame(Status::MenungguKonfirmasiBayar, $p->fresh()->status);
        $this->as('bendahara@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('Lunas')->assertSee('Bukti tidak valid')->assertSee('alt="Bukti setor"', false)->assertDontSee('name="ntpn"', false)->assertDontSee('name="bank_bayar"', false);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/konfirmasi-bayar", ['keputusan' => 'terima'])->assertSessionHas('success');
        $this->assertSame(Status::SiapUji, $p->fresh()->status);

        // Operator: surat tugas per bidang ke penyelia -> paralel di 3 lab.
        $this->suratTugas($p);
        $p->refresh();
        $this->assertSame(Status::DiLab, $p->status);
        $this->assertNull($p->kode_sampel);
        $this->assertSame(['..................../FPPCU/SUB II/XI/2026'], SuratTugas::query()->where('permohonan_id', $p->id)->pluck('nomor')->unique()->values()->all());
        $this->assertSame('SP.M/191126.01', $this->tangani($p, 'kimia@lab.local'));
        $surat = SuratTugas::query()->where('permohonan_id', $p->id)->with(['lab', 'penyelia'])->get();
        $this->assertEqualsCanonicalizing(['Organoleptik', 'Mikrobiologi', 'Kimia'], $surat->pluck('lab.nama')->all());
        $this->assertEqualsCanonicalizing(['Penyelia Organoleptik', 'Penyelia Mikrobiologi', 'Penyelia Kimia'], $surat->pluck('penyelia.nama')->all());
        $this->assertSame(['SP.M/191126.01/FPPCU/SUB II/XI/2026'], $surat->pluck('nomor')->unique()->values()->all());
        $this->assertSame(3, TahapLab::query()->where('permohonan_id', $p->id)->whereNull('selesai_at')->count());
        $st = $this->as('penyelia.kimia@lab.local')->get("/permohonan/{$p->id}/surat-tugas.pdf");
        $st->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $st->getContent());
        $this->as('radio@lab.local')->get("/permohonan/{$p->id}/surat-tugas.pdf")->assertNotFound();
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/surat-tugas.pdf")->assertNotFound();

        // Analis tiap lab; status baru berpindah setelah lab terakhir selesai.
        $this->ujiLab($p, 'organo@lab.local', true, '7,0');
        $this->assertSame(Status::DiLab, $p->fresh()->status);
        $this->ujiLab($p, 'mikro@lab.local', true, 'Negatif/25 g');
        $this->ujiLab($p, 'kimia@lab.local', true, 'ND');
        $this->assertSame(Status::MenungguParaf, $p->fresh()->status);

        // Penyelia paraf (satu per bidang) -> Administrator validasi -> Admin Lab paraf -> PJ sahkan.
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/paraf", ['paraf' => $this->paraf()])->assertSessionHas('success');
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/paraf", ['paraf' => $this->paraf()])->assertSessionHas('error'); // tidak dobel
        $this->assertSame(Status::MenungguParaf, $p->fresh()->status);
        $this->parafSemua($p, ['penyelia.mikro@lab.local', 'penyelia.kimia@lab.local']);
        $this->assertSame(Status::MenungguPemeriksaan, $p->fresh()->status);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/paraf-admin", ['paraf' => $this->paraf()])->assertForbidden(); // belum divalidasi
        $this->periksa($p);
        $this->assertSame(Status::MenungguParafAdmin, $p->fresh()->status);
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/paraf-admin", ['paraf' => $this->paraf()])->assertForbidden();
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/paraf-admin")->assertSessionHasErrors('paraf');
        $this->parafAdmin($p);
        $this->assertSame(Status::MenungguPengesahan, $p->fresh()->status);
        $this->sahkan($p);

        $p->refresh();
        $this->assertSame(Status::Selesai, $p->status);
        $lhu = $p->lhu;
        $this->assertSame('0001/LAB/BPPMHKP.SBY.II/KI.310/XI/2026', $lhu->nomor);
        $this->assertSame(StatusIzin::Lulus, $lhu->status_izin);
        $this->assertSame(7, $lhu->versi_sidik);
        $this->assertSame(1, $p->no_agenda);
        $this->assertSame(['PARAF', 'PARAF', 'PARAF', 'PARAF_ADM', 'PERIKSA', 'PREPARASI', 'SAH'], Persetujuan::query()->where('permohonan_id', $p->id)->pluck('jenis')->sort()->values()->all());

        // LHP: petugas kantor membuka pratinjau (dengan QR); pengguna jasa hanya melihat status selesai (rapat 19 Nov).
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}/lhp")->assertOk()
            ->assertSee($lhu->nomor)->assertSee('SP.M/191126.01')->assertSee('Jl. Rungkut Madya, Surabaya')
            ->assertSee('Histamin')->assertSee('Pindai untuk cek keaslian')->assertSee('<svg', false)->assertSee('Zaki Muhammad W., S.Pi, M.Si')->assertSee('NIP. 19830813 200912 1 001'); // penanda tangan dipilih saat pengesahan
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('LHP selesai')->assertDontSee('LHP (PDF)')->assertSee('ND')->assertDontSee('Pratinjau')->assertDontSee('Analis Kimia');
        $this->as('mikro@lab.local')->get("/permohonan/{$p->id}/lhp")->assertNotFound();

        // Cek keaslian publik.
        $this->get('/verifikasi/'.$lhu->kode_verifikasi)->assertOk()->assertSee('LHP asli')->assertSee('SP.M/191126.01')->assertSee($p->fresh()->namaPelanggan());
    }

    public function test_eksternal_dan_surveilen_ditetapkan_operator_dan_dibayar_di_belakang(): void
    {
        Carbon::setTestNow('2026-11-19 09:00:00');
        $p = $this->ajukan('eksternal@lab.local', ['E1', 'S']);
        $this->verifikasi($p, 'EKSTERNAL');
        $p->refresh();
        $this->assertNull($p->kode_sampel);
        $this->assertSame(Status::SiapUji, $p->status); // tanpa billing di awal
        $this->assertNull($p->kode_billing);

        $this->suratTugas($p);
        $this->assertSame(1, SuratTugas::query()->where('permohonan_id', $p->id)->count()); // hanya Mikrobiologi
        $this->ujiLab($p, 'mikro@lab.local');
        $this->parafSemua($p, ['penyelia.mikro@lab.local']);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);

        $p->refresh();
        $this->assertSame('SP.PE/191126.01', $p->kode_sampel);
        $this->assertSame(Status::MenungguBilling, $p->status);
        $this->assertNotNull($p->lhu->nomor);
        $this->as('eksternal@lab.local')->get('/permohonan')->assertOk()->assertSee('LHP selesai');

        $this->bayarLunas($p, '820260000000002');
        $this->assertSame(Status::Selesai, $p->fresh()->status);

        $s = $this->ajukan('eksternal@lab.local', ['H']);
        $this->verifikasi($s, 'SURVEILEN');
        $this->assertSame(Status::SiapUji, $s->fresh()->status);
        $this->suratTugas($s);
        $this->assertSame('SP.S/191126.02', $this->tangani($s, 'kimia@lab.local')); // urut harian lanjut dari SP.PE/191126.01
    }

    public function test_pengguna_jasa_hanya_bisa_mandiri(): void
    {
        $this->as('pengguna@lab.local')->get('/permohonan/baru')->assertOk()
            ->assertSee('Mandiri')->assertDontSee('name="jenis_bayar"', false)->assertSee('Histamin')->assertSee('<i>Cesium</i> (Cs-137)', false);
        $p = $this->ajukan('pengguna@lab.local', ['H'], ['jenis_bayar' => 'EKSTERNAL']);
        $this->assertSame(JenisBayar::Mandiri, $p->jenis_bayar);

        // Wajib memilih parameter.
        $this->as('pengguna@lab.local')->post('/permohonan', [
            'nama_sampel' => 'Tuna', 'jenis_komoditas' => 'Ikan', 'jumlah_sampel' => 1, 'asal_sampel' => 'X', 'alamat' => 'Jalan X', 'tujuan' => 'DOMESTIK',
        ])->assertSessionHasErrors('produk.0.parameter');
    }

    public function test_kode_sampel_urut_harian_berlanjut_lintas_jenis_layanan(): void
    {
        Carbon::setTestNow('2026-11-22 09:00:00');
        $kode = [];
        foreach (['EKSTERNAL', 'SURVEILEN', 'MONITORING', 'EKSTERNAL', 'SURVEILEN'] as $jenis) {
            $p = $this->ajukan();
            $this->verifikasi($p, $jenis);
            $this->suratTugas($p);
            $kode[] = $this->tangani($p, 'kimia@lab.local');
        }
        // Seperti buku sampel: SP.E/060126.01–.03 lalu SP.S/060126.04 (nomor urut harian dipakai bersama).
        $this->assertSame(['SP.PE/221126.01', 'SP.S/221126.02', 'SP.MN/221126.03', 'SP.PE/221126.04', 'SP.S/221126.05'], $kode);

        Carbon::setTestNow('2026-11-23 08:00:00');
        $p = $this->ajukan();
        $this->verifikasi($p, 'EKSTERNAL');
        $this->suratTugas($p);
        Carbon::setTestNow('2026-11-24 08:00:00');
        $this->assertNull($p->fresh()->kode_sampel);
        $histamin = $p->parameter()->where('kode', 'H')->value('id');
        $this->as('penyelia.kimia@lab.local')->post("/permohonan/{$p->id}/disposisi", ['analis' => [$histamin => $this->u('kimia@lab.local')->id]])->assertSessionHas('success');
        $this->assertSame('SP.PE/241126.01', $p->fresh()->kode_sampel); // tanggal mulai diuji, bukan tanggal diterima

        // Lab berikutnya mulai di hari lain: kode tidak berubah.
        Carbon::setTestNow('2026-11-25 08:00:00');
        $this->assertSame('SP.PE/241126.01', $this->tangani($p, 'mikro@lab.local'));
        $this->assertSame(['SP.PE/241126.01/FPPCU/SUB II/XI/2026'], $p->suratTugas()->pluck('nomor')->unique()->values()->all());
        $this->assertSame('SP.PE/241126.01', $p->produk()->value('kode'));
    }

    public function test_hak_akses_tiap_peran_dibatasi(): void
    {
        $p = $this->ajukan();
        // Verifikasi hanya Administrator & Admin Lab; registrasi hanya Operator & Admin Lab.
        foreach (['pengguna', 'bendahara', 'operator', 'penyelia.kimia'] as $akun) {
            $this->as("{$akun}@lab.local")->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid'])->assertForbidden();
        }
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid'])->assertSessionHas('success');
        $kaji = ['jenis_bayar' => 'MANDIRI', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]];
        foreach (['pengguna', 'bendahara', 'superadmin', 'pj'] as $akun) {
            $this->as("{$akun}@lab.local")->post("/permohonan/{$p->id}/registrasi", $kaji)->assertForbidden();
        }

        // Kaji ulang permintaan (saat verifikasi) wajib lengkap; Admin Lab boleh memverifikasi.
        $q = $this->ajukan();
        $this->as('admin@lab.local')->post("/permohonan/{$q->id}/verifikasi", ['kesimpulan' => 'dapat', 'kaji' => ['personel' => 1]])
            ->assertSessionHasErrors('kaji.bahan');
        $this->as('admin@lab.local')->post("/permohonan/{$q->id}/verifikasi", ['kesimpulan' => 'dapat', 'lab_uji' => 'eksternal', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]])
            ->assertSessionHasErrors('catatan_eksternal');
        $this->as('admin@lab.local')->post("/permohonan/{$q->id}/verifikasi", ['kesimpulan' => 'dapat', 'lab_uji' => 'eksternal', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1], 'catatan_eksternal' => 'Tidak ada pengujian kadar air'])
            ->assertSessionHas('success');
        $this->assertSame('eksternal', $q->fresh()->kaji_ulang['kesimpulan']);
        $this->registrasi($p, 'MANDIRI', 'admin@lab.local');

        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/billing", ['kode_billing' => '820260000000001', 'tagihan' => 1000])->assertForbidden();
        $this->bayarLunas($p);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/surat-tugas")->assertForbidden();
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/surat-tugas")->assertForbidden();
        $this->suratTugas($p);

        // Analis lab yang tidak terlibat tidak bisa membuka; lab lain tidak bisa input parameter lab lain.
        $this->as('radio@lab.local')->get("/permohonan/{$p->id}")->assertNotFound();
        $this->as('radio@lab.local')->post("/permohonan/{$p->id}/hasil", ['aksi' => 'simpan'])->assertNotFound();
        $histamin = $p->parameter()->where('kode', 'H')->value('id');
        $this->as('mikro@lab.local')->post("/permohonan/{$p->id}/hasil", ['aksi' => 'simpan', 'hasil' => [$histamin => ['hasil' => 'X', 'memenuhi' => '1']]])->assertSessionHas('success');
        $this->assertNull(PermohonanParameter::query()->find($histamin)->hasil); // bukan parameter labnya: diabaikan

        $this->ujiSemua($p);
        $this->as('penyelia.radio@lab.local')->post("/permohonan/{$p->id}/paraf")->assertNotFound();
        $this->as('mikro@lab.local')->post("/permohonan/{$p->id}/paraf")->assertForbidden();
        $this->parafSemua($p);
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/periksa", ['cek' => ['identitas' => 1, 'parameter' => 1, 'hasil' => 1]])->assertForbidden();
        // Zoom 3 Des: Admin Lab juga boleh memvalidasi hasil.
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/periksa", ['cek' => ['identitas' => 1, 'parameter' => 1, 'hasil' => 1]])->assertSessionHas('success');
        $this->as('administrasi@lab.local')->post("/permohonan/{$p->id}/paraf-admin", ['paraf' => $this->paraf()])->assertForbidden();
        $this->parafAdmin($p);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/sahkan")->assertForbidden();
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/sahkan")->assertForbidden();
        $this->sahkan($p);

        // Menu admin hanya untuk Administrator.
        $this->as('admin@lab.local')->get('/admin/parameter')->assertForbidden();
        $this->as('superadmin@lab.local')->get('/admin/parameter')->assertOk()->assertSee('Parameter uji');
    }

    public function test_analis_hanya_melihat_parameter_labnya_tanpa_identitas_pelanggan(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);

        $this->as('kimia@lab.local')->get('/beranda')->assertOk()->assertSee($p->kode_sampel ?? $p->fresh()->kode_sampel);
        $this->as('kimia@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee('Input hasil Lab Kimia')->assertSee('Histamin')
            ->assertDontSee('Escherichia coli')->assertDontSee('CV Bahari Demo')->assertDontSee('820260000000001');

        // Simpan sementara boleh belum lengkap; selesai wajib lengkap.
        $h = $p->parameter()->where('kode', 'H')->value('id');
        $this->as('kimia@lab.local')->post("/permohonan/{$p->id}/hasil", ['aksi' => 'simpan', 'hasil' => [$h => ['hasil' => 'ND']]])->assertSessionHas('success');
        $this->as('kimia@lab.local')->post("/permohonan/{$p->id}/hasil", ['aksi' => 'selesai', 'hasil' => [$h => ['hasil' => 'ND']]])->assertSessionHas('error');
        $this->assertNull(TahapLab::query()->where('permohonan_id', $p->id)->whereHas('lab', fn ($q) => $q->where('nama', 'Kimia'))->value('selesai_at'));
        $this->assertSame('ND', PermohonanParameter::query()->find($h)->hasil);
    }

    public function test_pengembalian_mengikuti_flowchart(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $kimia = $this->u('kimia@lab.local')->lab_id;
        $mikro = $this->u('mikro@lab.local')->lab_id;

        // 0) Paraf penyelia (sebelum validasi): penyelia boleh mengembalikan bidangnya ke pengujian; Admin Lab belum berwenang.
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['lab_id' => $kimia, 'jenis' => 'REVISI', 'catatan' => 'Admin Lab belum berwenang'])->assertForbidden();
        $this->as('penyelia.kimia@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['jenis' => 'PERBAIKAN', 'catatan' => 'bukan pilihan di tahap ini'])->assertSessionHas('error');
        $this->parafSemua($p);
        $this->assertSame(Status::MenungguPemeriksaan, $p->fresh()->status);

        // 1) Validasi hasil (Administrator): data belum benar/lengkap -> kembali ke pengujian (revisi), lalu diparaf ulang.
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['jenis' => 'PERBAIKAN', 'catatan' => 'bukan pilihan di tahap ini'])->assertSessionHas('error');
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['lab_id' => $kimia, 'jenis' => 'REVISI', 'catatan' => 'Satuan histamin salah tulis'])->assertSessionHas('success');
        $p->refresh();
        $this->assertSame(Status::DiLab, $p->status);
        $this->assertSame('Negatif', $p->parameter()->where('kode', 'H')->value('hasil'));
        $this->assertSame(0, Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', '!=', Persetujuan::PREPARASI)->count());
        $this->as('kimia@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Revisi data')->assertSee('Satuan histamin salah tulis');
        $this->ujiLab($p, 'kimia@lab.local', true, 'ND');
        $this->assertSame(Status::MenungguParaf, $p->fresh()->status);
        $this->assertNotNull(Pengembalian::query()->where('permohonan_id', $p->id)->value('selesai_at'));
        $this->parafSemua($p);

        // 2) Paraf Admin Lab / pengesahan tidak disetujui: perbaikan data -> kembali ke validasi Administrator; paraf penyelia tetap.
        $this->periksa($p);
        $this->assertSame(Status::MenungguParafAdmin, $p->fresh()->status);
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['lab_id' => $kimia, 'jenis' => 'REVISI', 'catatan' => 'revisi tidak berlaku di tahap ini'])->assertSessionHas('error');
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['jenis' => 'PERBAIKAN', 'catatan' => 'Nama sampel di LHP salah ketik'])->assertSessionHas('success');
        $this->assertSame(Status::MenungguPemeriksaan, $p->fresh()->status);
        $this->assertSame(['PARAF', 'PARAF', 'PARAF'], Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', '!=', Persetujuan::PREPARASI)->pluck('jenis')->all());
        $this->as('superadmin@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Perlu perbaikan data')->assertSee('Nama sampel di LHP salah ketik');
        $this->periksa($p);
        $this->assertNotNull(Pengembalian::query()->where('jenis', 'PERBAIKAN')->value('selesai_at'));
        $this->parafAdmin($p);
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['jenis' => 'PERBAIKAN', 'catatan' => 'Alamat pemohon perlu dicek'])->assertSessionHas('success');
        $this->assertSame(Status::MenungguPemeriksaan, $p->fresh()->status);
        // 3) Perlu pengujian ulang -> lab: hasil dikosongkan, nilai lama disimpan. Penyelia hanya untuk bidangnya.
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['lab_id' => $mikro, 'jenis' => 'UJI_ULANG', 'catatan' => 'coba lab lain'])->assertSessionHas('error');
        $this->as('penyelia.mikro@lab.local')->post("/permohonan/{$p->id}/kembalikan", ['lab_id' => $mikro, 'jenis' => 'UJI_ULANG', 'catatan' => 'Sampel terkontaminasi, uji ulang'])->assertSessionHas('success');
        $this->assertSame(Status::DiLab, $p->fresh()->status);
        $this->assertNull($p->parameter()->where('kode', 'E1')->value('hasil'));
        $k = Pengembalian::query()->where('permohonan_id', $p->id)->where('jenis', 'UJI_ULANG')->firstOrFail();
        $this->assertSame('Negatif/25 g', $k->data_lama[0]['hasil']);
        // Kode uji ulang di lab mengikuti rekap Balai (kode asli + "-1"); LHP tetap kode asli.
        $kode = $p->fresh()->kode_sampel;
        $this->as('mikro@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee("{$kode}-1");
        $this->assertSame("{$kode}-1", \App\Models\Pengembalian::kodeUjiUlang($kode, $p->pengembalian()->get(), $mikro));
        $this->assertSame($kode, \App\Models\Pengembalian::kodeUjiUlang($kode, $p->pengembalian()->get(), $kimia));
    }

    public function test_bukti_terima_dan_lhp_pdf(): void
    {
        $p = $this->ajukan();
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/bukti-terima.pdf")->assertNotFound(); // belum diregistrasi
        $this->verifikasi($p);
        $res = $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/bukti-terima.pdf");
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $res->getContent());
        $this->as('eksternal@lab.local')->get("/permohonan/{$p->id}/bukti-terima.pdf")->assertNotFound();

        // Zoom 3 Des: Bukti Tagihan PNBP buatan sistem dihapus; berkas billing SIMPONI dilihat langsung (tidak diunduh).
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/bukti-tagihan.pdf")->assertNotFound();
        $kosong = sys_get_temp_dir().'/'.uniqid().'.pdf';
        file_put_contents($kosong, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => new UploadedFile($kosong, 'lain.pdf', 'application/pdf', null, true)])
            ->assertSessionHas('error');
        $this->assertSame(Status::MenungguBilling, $p->fresh()->status);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi('820261118170545', 'CV. BAHARI DEMO', 500000)])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame(['820261118170545', 500000], [$p->kode_billing, $p->tagihan]);
        $billing = Dokumen::query()->where('permohonan_id', $p->id)->where('jenis', Dokumen::BILLING)->firstOrFail();
        $this->assertStringStartsWith('inline', $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/dokumen/{$billing->id}?lihat=1")->assertOk()->headers->get('Content-Disposition'));

        // Pengguna tanpa bukti bayar: bendahara cukup klik Lunas setelah mengecek SIMPONI.
        $this->as('bendahara@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('belum mengirim bukti setor')->assertDontSee('Bukti tidak valid');
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/konfirmasi-bayar", ['keputusan' => 'terima'])->assertSessionHasNoErrors();
        $this->assertSame(Status::SiapUji, $p->fresh()->status);
        $this->assertNotNull($p->fresh()->dibayar_at);

        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);
        // Rapat 19 Nov: pengguna jasa tidak mengunduh LHP; LHP dicetak & diserahkan di kantor.
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/lhp.pdf")->assertNotFound();
        $pdf = $this->as('operator@lab.local')->get("/permohonan/{$p->id}/lhp.pdf");
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->as('pj@lab.local')->get("/permohonan/{$p->id}/lhp.pdf")->assertOk();
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSeeInOrder(['LHP (PDF)', 'Cetak tanpa kop'])->assertSee('lhp.pdf?kop=0', false);
        $isi = [];
        \Illuminate\Support\Facades\View::composer('pdf.lhp', function ($v) use (&$isi) {
            $isi = $v->getData();
        });
        $this->as('operator@lab.local')->get("/permohonan/{$p->id}/lhp.pdf?kop=0")->assertOk()->assertHeader('content-type', 'application/pdf');
        $polos = view('pdf.lhp', $isi)->render();
        $this->assertStringNotContainsString('KEMENTERIAN KELAUTAN DAN PERIKANAN</div>', $polos);
        $this->assertStringContainsString('Hasil Uji</h1>', $polos);
        $this->assertStringContainsString('KEMENTERIAN KELAUTAN DAN PERIKANAN</div>', view('pdf.lhp', ['kop' => true] + $isi)->render());
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}/lhp.pdf?kop=0")->assertNotFound();
        $this->as('kimia@lab.local')->get("/permohonan/{$p->id}/lhp.pdf")->assertNotFound();
    }

    public function test_hasil_berubah_setelah_paraf_menggagalkan_pengesahan_dan_lhp_diubah_terdeteksi(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);

        PermohonanParameter::query()->where('permohonan_id', $p->id)->where('kode', 'H')->update(['hasil' => '150 mg/kg']);
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p3', 'coret' => 'POPULASI', 'ttd' => $this->paraf()])->assertSessionHas('error');
        $this->assertSame(Status::MenungguPengesahan, $p->fresh()->status);

        PermohonanParameter::query()->where('permohonan_id', $p->id)->where('kode', 'H')->update(['hasil' => 'Negatif']);
        $this->sahkan($p);
        $kode = $p->fresh()->lhu->kode_verifikasi;
        $this->get('/verifikasi/'.$kode)->assertOk()->assertSee('LHP asli');

        PermohonanParameter::query()->where('permohonan_id', $p->id)->where('kode', 'H')->update(['hasil' => 'ND']);
        $this->get('/verifikasi/'.$kode)->assertOk()->assertSee('tidak cocok');
    }

    public function test_parameter_tidak_memenuhi_membuat_lhp_tidak_memenuhi(): void
    {
        $p = $this->ajukan('pengguna@lab.local', ['H']);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiLab($p, 'kimia@lab.local', false, '150 mg/kg');
        $this->parafSemua($p, ['penyelia.kimia@lab.local']);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->as('pj@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('tidak memenuhi');
        $this->sahkan($p);
        $this->assertSame(StatusIzin::TidakLulus, $p->fresh()->lhu->status_izin);
    }

    public function test_transisi_ganda_dan_berkas_palsu_ditolak(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->as('operator@lab.local')->post("/permohonan/{$p->id}/registrasi", [
            'jenis_bayar' => 'MANDIRI', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1], 'penerima_nama' => 'Umi Faristin, A.Md.Pi',
        ])->assertSessionHas('error');
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid'])->assertSessionHas('error');

        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi()]);
        $palsu = sys_get_temp_dir().'/'.uniqid().'.png';
        file_put_contents($palsu, '<?php echo "x";');
        $this->as('pengguna@lab.local')->post("/permohonan/{$p->id}/bayar", ['bukti' => new UploadedFile($palsu, 'bukti.png', 'image/png', null, true)])
            ->assertSessionHasErrors('bukti');
        $this->assertSame(Status::MenungguPembayaran, $p->fresh()->status);
        $this->assertSame(0, Dokumen::query()->where('jenis', Dokumen::BUKTI_BAYAR)->count());
    }

    public function test_bukti_bayar_ditolak_lalu_unggah_ulang(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi()]);
        $this->as('pengguna@lab.local')->post("/permohonan/{$p->id}/bayar", ['bukti' => $this->png()]);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/konfirmasi-bayar", ['keputusan' => 'tolak'])->assertSessionHasErrors('catatan');
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/konfirmasi-bayar", ['keputusan' => 'tolak', 'catatan' => 'Dana belum masuk'])->assertSessionHas('success');
        $this->assertSame(Status::MenungguPembayaran, $p->fresh()->status);
        $this->as('pengguna@lab.local')->get("/permohonan/{$p->id}")->assertOk()->assertSee('Dana belum masuk');
    }

    public function test_pengguna_lain_tidak_bisa_melihat_permohonan(): void
    {
        $p = $this->ajukan();
        $this->as('eksternal@lab.local')->get("/permohonan/{$p->id}")->assertNotFound();
        $this->as('eksternal@lab.local')->post("/permohonan/{$p->id}/bayar", ['bukti' => $this->png()])->assertNotFound();
    }

    public function test_bukti_bayar_disimpan_di_database_untuk_hosting_tanpa_disk(): void
    {
        config(['sipelab.berkas_di_database' => true]);
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi('820260000000077')]);
        $this->as('pengguna@lab.local')->post("/permohonan/{$p->id}/bayar", ['bukti' => $this->png('bukti setor.png')])->assertSessionHas('success');

        $dok = Dokumen::query()->where('permohonan_id', $p->id)->where('jenis', Dokumen::BUKTI_BAYAR)->firstOrFail();
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->as('bendahara@lab.local')->get("/permohonan/{$p->id}/dokumen/{$dok->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->as('eksternal@lab.local')->get("/permohonan/{$p->id}/dokumen/{$dok->id}")->assertNotFound();
    }

    public function test_hasil_uji_tersimpan_otomatis_hanya_parameter_yang_diubah(): void
    {
        $p = $this->ajukan('eksternal@lab.local', ['E1', 'S']);
        $this->verifikasi($p, 'EKSTERNAL');
        $this->suratTugas($p);
        [$e, $s] = [$p->parameter()->where('kode', 'E1')->value('id'), $p->parameter()->where('kode', 'S')->value('id')];
        $url = "/permohonan/{$p->id}/hasil/simpan";
        $this->as('kimia@lab.local')->postJson($url, ['hasil' => [$e => ['hasil' => 'x']]])->assertNotFound();
        $this->as('mikro@lab.local')->postJson($url, ['hasil' => [$s => ['hasil' => '', 'memenuhi' => '1', 'keterangan' => 'catatan']]])->assertOk();
        $v = $this->as('mikro@lab.local')->postJson($url, ['hasil' => [$e => ['hasil' => 'Negatif', 'memenuhi' => '1', 'keterangan' => '']], 'lk' => [$e => [1 => []]]])->assertOk()->json('v');
        $this->assertSame($v, $this->as('mikro@lab.local')->getJson("/api/versi?p={$p->id}")->assertOk()->json('v'));
        $this->assertSame('catatan', $p->parameter()->whereKey($s)->value('keterangan'));
        $this->assertStringStartsWith('Negatif', $p->parameter()->whereKey($e)->value('hasil'));
        $this->assertSame(Status::DiLab, $p->fresh()->status);
        $this->assertNotNull($p->fresh()->kode_sampel);
        $this->as('mikro@lab.local')->postJson($url, ['hasil' => [$e => ['hasil' => 'ngawur']]])->assertStatus(409);
    }

    public function test_agenda_coliform_tiga_baris_dan_isian_lama_terlipat(): void
    {
        $d = \App\Support\AgendaMikro::jenis('E2');
        $this->assertSame([['1'], ['2'], ['3']], $d['baris']);
        $this->assertNotContains('r3.lsb1', \App\Support\AgendaMikro::kunciSah($d));

        $p = $this->ajukan('eksternal@lab.local', ['C', 'E2']);
        $this->verifikasi($p, 'EKSTERNAL');
        $this->suratTugas($p);
        $x = $p->parameter()->where('kode', 'C')->firstOrFail();
        $x->forceFill(['lembar_kerja' => ['s1' => ['r0.lsb1' => '+', 'r4.lsb2' => '-', 'r8.bglb3' => 'x']]])->save();
        $isi = \App\Support\AgendaMikro::blok($x->fresh())[0]['isi'];
        $this->assertSame(['+', '-', 'x'], [$isi['r0.lsb1'], $isi['r1.lsb2'], $isi['r2.bglb3']]);
        $this->as('mikro@lab.local')->get("/permohonan/{$p->id}")->assertOk()
            ->assertSee("lk[{$x->id}][1][r2.lsb3]", false)->assertDontSee("lk[{$x->id}][1][r3.lsb1]", false)->assertDontSee('10⁻¹.1');
        $this->as('admin@lab.local')->get('/agenda-mikro.pdf?jenis=E2&bulan='.now()->format('Y-m'))->assertOk();
    }

    public function test_penyelia_di_agenda_dari_pilihan_bukan_akun_yang_login(): void
    {
        $p = $this->ajukan('eksternal@lab.local', ['E1']);
        $this->verifikasi($p, 'EKSTERNAL');
        $this->suratTugas($p);
        $akun = $this->u('penyelia.mikro@lab.local');
        $orang = \App\Models\User::query()->create(['nama' => 'Laminem Uji', 'email' => 'laminem@uji.test', 'password' => 'Lab12345!', 'role' => \App\Enums\Role::Penyelia, 'lab_id' => $akun->lab_id, 'nip' => '198001012005012001', 'aktif' => true]);
        $x = $p->parameter()->firstOrFail();
        $nama = fn () => \App\Support\AgendaMikro::blok($x->fresh())[0]['penyelia'];
        $isi = ['analis' => [$x->id => $this->u('mikro@lab.local')->id]];

        $this->as($akun->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('– Pilih penyelia –');
        $this->as($akun->email)->post("/permohonan/{$p->id}/disposisi", $isi + ['penanda' => ''])->assertSessionHasErrors('penanda');
        $this->assertNull($p->fresh()->kode_sampel);
        $this->ujiLab($p, 'mikro@lab.local');
        $this->assertNull($nama());

        $this->as($akun->email)->post("/permohonan/{$p->id}/paraf", ['paraf' => $this->paraf(), 'penanda' => ''])->assertSessionHasErrors('penanda');
        $this->assertSame(Status::MenungguParaf, $p->fresh()->status);
        $this->as($akun->email)->get("/permohonan/{$p->id}")->assertOk()->assertSee('id="penanda-paraf"', false);
        $this->as($akun->email)->post("/permohonan/{$p->id}/paraf", ['paraf' => $this->paraf(), 'penanda' => $orang->id])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame('Laminem Uji', $nama());
        $this->as('admin@lab.local')->get('/agenda-mikro.pdf?jenis='.\App\Support\AgendaMikro::untukMetode($x->metode)['jenis'].'&bulan='.now()->format('Y-m'))->assertOk();
    }

    public function test_dashboard_tiap_peran_menampilkan_antreannya(): void
    {
        $p = $this->ajukan();
        $this->as('superadmin@lab.local')->get('/beranda')->assertOk()->assertSee('Verifikasi Permohonan')->assertSee($p->kodeTampil());
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['keputusan' => 'valid']);
        $this->as('operator@lab.local')->get('/beranda')->assertOk()->assertSee('Registrasi Sampel')->assertSee($p->kodeTampil());
        $this->registrasi($p);
        $p->refresh();
        $this->as('bendahara@lab.local')->get('/beranda')->assertOk()->assertSee('Terbitkan Billing SIMPONI')->assertSee($p->kode);
        $this->bayarLunas($p);
        $this->as('admin@lab.local')->get('/beranda')->assertOk()->assertSee('Terbitkan Surat Tugas')->assertSee($p->kode);
        $this->suratTugas($p);
        TahapLab::query()->where('permohonan_id', $p->id)->update(['batas_at' => now()->subDays(5)]);
        $this->as('mikro@lab.local')->get('/beranda')->assertOk()->assertSee($p->kode)->assertSee('Lewat');
        $this->as('superadmin@lab.local')->get('/beranda')->assertOk()->assertSee('Sampel Melewati Norma Waktu');
        $this->ujiSemua($p);
        $p->refresh();
        $this->assertNotNull($p->kode_sampel);
        $this->as('penyelia.mikro@lab.local')->get('/beranda')->assertOk()->assertSee('Menunggu Paraf Anda')->assertSee('Periksa &amp; Paraf', false);
        $this->parafSemua($p);
        $this->as('superadmin@lab.local')->get('/beranda')->assertOk()->assertSee('Validasi Hasil Pengujian')->assertSee($p->kode_sampel);
        $this->periksa($p);
        $this->as('admin@lab.local')->get('/beranda')->assertOk()->assertSee('Paraf Admin Laboratorium')->assertSee($p->kode_sampel);
        $this->parafAdmin($p);
        $this->as('pj@lab.local')->get('/beranda')->assertOk()->assertSee('Validasi Akhir LHP')->assertSee($p->kode_sampel);
        $this->sahkan($p);
        $this->as('operator@lab.local')->get('/beranda')->assertOk()->assertSee('LHP Selesai Terbaru')->assertSee('Cetak LHP');
        $this->as('mikro@lab.local')->get('/riwayat-uji')->assertOk()->assertSee($p->kode_sampel);
    }
}
