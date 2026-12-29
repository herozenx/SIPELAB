<?php

namespace Tests\Feature\Concerns;

use App\Enums\Status;
use App\Models\ParameterUji;
use App\Models\Permohonan;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/** Langkah-langkah alur permohonan revisi 2 untuk dipakai bersama di tes fitur. */
trait AlurUji
{
    protected function u(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    protected function as(string $email): static
    {
        $u = $this->u($email);

        return $this->actingAs($u)->withSession(['auth_version' => $u->auth_version, 'login_at' => time()]);
    }

    protected function png(string $nama = 'bukti.png'): UploadedFile
    {
        $copy = sys_get_temp_dir().'/'.uniqid().'.png';
        file_put_contents($copy, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        return new UploadedFile($copy, $nama, 'image/png', null, true);
    }

    /** Paraf penyelia yang "digambar" (PNG 1x1 sebagai data URL, seperti hasil kanvas). */
    protected function paraf(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    }

    /**
     * Pengajuan, registrasi, dan preparasi wajib bertanda tangan (16 Des). Tes yang tidak menguji tanda tangan
     * memakai gambar tiruan; kirim 'paraf' => '' untuk menguji tanpa tanda tangan.
     */
    public function post($uri, array $data = [], array $headers = [])
    {
        if (preg_match('#^/permohonan(/\d+/(registrasi|preparasi))?$#', (string) $uri)) {
            $data += ['paraf' => $this->paraf()];
        }
        if (preg_match('#^/permohonan/(\d+)/(disposisi|paraf)$#', (string) $uri, $m) && ($lab = auth()->user()?->lab_id)) {
            $data += ['penanda' => \App\Models\TtdPejabat::pilihanPenyelia(Permohonan::query()->findOrFail($m[1]), $lab)->first()?->id];
        }

        return parent::post($uri, $data, $headers);
    }

    /** 6 akun Panelis Standar Organoleptik. @return int[] */
    protected function panelis(): array
    {
        foreach (range(1, 6) as $i) {
            User::query()->firstOrCreate(['email' => "panelis{$i}@lab.local"], [
                'nama' => "Panelis {$i}", 'password' => 'Lab12345!', 'role' => \App\Enums\Role::PetugasLab,
                'lab_id' => $this->u('kimia@lab.local')->lab_id, 'panelis_organoleptik' => true, 'aktif' => true,
            ]);
        }

        return User::query()->where('email', 'like', 'panelis%@lab.local')->orderBy('id')->pluck('id')->all();
    }

    /** Penyelia memilih 6 panelis; analis mengisi nilai $skor untuk kolom kenampakan, bau, dan tekstur (sampel beku). */
    protected function pilihPanelis(Permohonan $p, string $skor = '7'): array
    {
        $id = $this->panelis();
        $organo = $p->parameter()->where('bidang', 'Organoleptik')->pluck('id');
        $this->as('penyelia.organo@lab.local')->post("/permohonan/{$p->id}/disposisi", ['panelis' => $organo->mapWithKeys(fn ($x) => [$x => $id])->all()])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        return $organo->mapWithKeys(fn ($x) => [$x => ['jenis' => 'beku',
            'skor' => array_fill_keys($id, ['kenampakan' => $skor, 'bau' => $skor, 'tekstur' => $skor])]])->all();
    }

    protected function idParameter(string ...$kode): array
    {
        return ParameterUji::query()->whereIn('kode', $kode)->pluck('id')->all();
    }

    /** Pengguna jasa mengajukan; bawaan: Organoleptik (O), E. coli (E1), Histamin (H). */
    protected function ajukan(string $email = 'pengguna@lab.local', array $kode = ['O', 'E1', 'H'], array $tambahan = []): Permohonan
    {
        $this->as($email)->post('/permohonan', $tambahan + [
            'jenis_layanan' => 'MANDIRI',
            'nama_sampel' => 'Udang Frozen', 'jenis_komoditas' => 'Krustasea', 'jumlah_sampel' => 1, 'berat' => '500 g',
            'alamat' => 'Jalan Rungkut Madya',
            'setuju' => ['metode' => 1, 'biaya' => 1, 'waktu' => 1],
            'parameter' => $this->idParameter(...$kode),
        ])->assertRedirect()->assertSessionHasNoErrors();

        return Permohonan::query()->latest('id')->firstOrFail();
    }

    /** Administrator memverifikasi permohonan, lalu Operator/Admin Lab meregistrasi sampel. */
    protected function verifikasi(Permohonan $p, string $jenis = 'MANDIRI', string $oleh = 'operator@lab.local'): void
    {
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/verifikasi", ['kesimpulan' => 'dapat', 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->registrasi($p, $jenis, $oleh);
    }

    protected function registrasi(Permohonan $p, string $jenis = 'MANDIRI', string $oleh = 'operator@lab.local'): void
    {
        $this->as($oleh)->post("/permohonan/{$p->id}/registrasi", [
            'jenis_bayar' => $jenis, 'kaji' => ['personel' => 1, 'bahan' => 1, 'alat' => 1], 'bentuk' => 'Beku', 'suhu' => '-18', 'penerima_nama' => 'Umi Faristin, A.Md.Pi',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** PDF tiruan berformat billing SIMPONI (mPDF: teks 2 byte per huruf dalam stream terkompresi). */
    protected function pdfSimponi(string $kode = '820260000000001', string $nama = 'CV. BAHARI DEMO', int $total = 25000): UploadedFile
    {
        $u = fn (string $t) => '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], mb_convert_encoding($t, 'UTF-16BE', 'UTF-8')).')';
        $baris = ['BUKTI TAGIHAN', 'Kode Billing' => ': '.$kode, 'Nama Perusahaan' => ': '.$nama, 'Total Setoran' => ': Rp. '.number_format($total, 0, ',', '.')];
        $isi = '';
        $y = 700;
        foreach ($baris as $label => $nilai) {
            $isi .= is_int($label) ? "BT 250 {$y} Td {$u($nilai)} Tj ET\n" : "BT 48 {$y} Td {$u($label)} Tj ET\nBT 198 {$y} Td {$u($nilai)} Tj ET\n";
            $y -= 17;
        }
        $z = gzcompress($isi);
        $pdf = "%PDF-1.4\n1 0 obj\n<</Type /Catalog /Pages 2 0 R>>\nendobj\n2 0 obj\n<</Type /Pages /Kids [3 0 R] /Count 1>>\nendobj\n"
            ."3 0 obj\n<</Type /Page /Parent 2 0 R /Contents 4 0 R>>\nendobj\n4 0 obj\n<</Filter /FlateDecode /Length ".strlen($z).">>\nstream\n{$z}\nendstream\nendobj\ntrailer\n<</Root 1 0 R>>\n%%EOF";
        $f = sys_get_temp_dir().'/'.uniqid().'.pdf';
        file_put_contents($f, $pdf);

        return new UploadedFile($f, 'billing.pdf', 'application/pdf', null, true);
    }

    /** Billing -> unggah bukti -> konfirmasi bendahara. */
    protected function bayarLunas(Permohonan $p, string $kodeBilling = '820260000000001'): void
    {
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/billing", ['berkas_billing' => $this->pdfSimponi($kodeBilling)])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->as($p->pemohon()->value('email'))->post("/permohonan/{$p->id}/bayar", ['bukti' => $this->png()])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->as('bendahara@lab.local')->post("/permohonan/{$p->id}/konfirmasi-bayar", ['keputusan' => 'terima'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    protected function suratTugas(Permohonan $p): void
    {
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/surat-tugas", ['penanda' => 's1'])->assertSessionHas('success');
        $this->preparasi($p);
    }

    /** Penyelia preparasi menyelesaikan preparasi; sampel masuk ke lab. */
    protected function preparasi(Permohonan $p): void
    {
        $this->as('preparasi@lab.local')->post("/permohonan/{$p->id}/preparasi", ['petugas_preparasi' => 'Mokmin Preparasi'])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** Analis pertama menangani sampel: kode sampel baru diberikan di sini. */
    protected function tangani(Permohonan $p, string $email): string
    {
        $this->as($email)->post("/permohonan/{$p->id}/tangani")->assertSessionHas('success');

        return (string) $p->fresh()->kode_sampel;
    }

    /** Analis lab mengisi semua parameter lab-nya lalu menyelesaikan. */
    protected function ujiLab(Permohonan $p, string $email, bool $memenuhi = true, string $hasil = 'Negatif'): void
    {
        $u = $this->u($email);
        $lk = $u->lab->nama === 'Organoleptik' ? $this->pilihPanelis($p) : [];
        $isi = $p->parameter()->where('lab_id', $u->lab_id)->get()
            ->mapWithKeys(fn ($x) => [$x->id => ['hasil' => $x->pilihanHasil() ? 'Negatif' : $hasil, 'memenuhi' => $memenuhi ? '1' : '0', 'keterangan' => '']])->all();
        $this->as($email)->post("/permohonan/{$p->id}/hasil", ['aksi' => 'selesai', 'hasil' => $isi, 'lk' => $lk])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    protected function ujiSemua(Permohonan $p): void
    {
        foreach (['organo@lab.local', 'mikro@lab.local', 'kimia@lab.local'] as $e) {
            $this->ujiLab($p, $e);
        }
        $this->assertSame(Status::MenungguParaf, $p->fresh()->status);
    }

    protected function periksa(Permohonan $p): void
    {
        $this->as('superadmin@lab.local')->post("/permohonan/{$p->id}/periksa", ['cek' => ['identitas' => 1, 'parameter' => 1, 'hasil' => 1]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    protected function parafSemua(Permohonan $p, array $penyelia = ['penyelia.organo@lab.local', 'penyelia.mikro@lab.local', 'penyelia.kimia@lab.local']): void
    {
        foreach ($penyelia as $e) {
            $this->as($e)->post("/permohonan/{$p->id}/paraf", ['paraf' => $this->paraf()])->assertSessionHasNoErrors()->assertSessionHas('success');
        }
    }

    protected function parafAdmin(Permohonan $p): void
    {
        $this->as('admin@lab.local')->post("/permohonan/{$p->id}/paraf-admin", ['paraf' => $this->paraf()])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    protected function sahkan(Permohonan $p): void
    {
        $this->as('pj@lab.local')->post("/permohonan/{$p->id}/sahkan", ['jabatan' => 'PJ', 'penanda' => 'p3', 'coret' => 'POPULASI'])->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    /** Mandiri dari pengajuan sampai LHP selesai. */
    protected function sampaiSelesai(string $email = 'pengguna@lab.local'): Permohonan
    {
        $p = $this->ajukan($email);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);

        return $p->fresh();
    }
}
