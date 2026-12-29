<?php

namespace App\Services;

use App\Enums\JenisBayar;
use App\Enums\Role;
use App\Enums\Status;
use App\Enums\StatusIzin;
use App\Models\Dokumen;
use App\Models\HasilUji;
use App\Models\Lab;
use App\Models\Lhu;
use App\Models\ParameterUji;
use App\Models\Pengembalian;
use App\Models\Permohonan;
use App\Models\PermohonanParameter;
use App\Models\PermohonanProduk;
use App\Models\Persetujuan;
use App\Models\Setting;
use App\Models\StatusLog;
use App\Models\SuratTugas;
use App\Models\TahapLab;
use App\Models\TandaTangan;
use App\Models\User;
use App\Support\AgendaMikro;
use App\Support\BillingSimponi;
use App\Support\HariKerja;
use App\Support\Organoleptik;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Seluruh aturan alur permohonan ada di sini, bukan di controller:
 * transisi status atomik, tagihan, registrasi sampel, surat tugas, hasil per parameter,
 * pemeriksaan-paraf-pengesahan LHP, pengembalian ke lab, dan penyimpanan berkas.
 */
class Workflow
{
    public const MAX_UPLOAD = 5 * 1024 * 1024;
    /** Produk per permohonan: akhiran kode A sampai J. */
    public const MAKS_PRODUK = 10;

    public const KODE_KOSONG = '....................';
    public const DISK = 'local';
    public const DIR = 'dokumen';

    /** @var string[] berkas yang sudah ditulis dalam transaksi berjalan */
    private array $written = [];

    /** @return Collection<int, Lab> */
    public function labAktif()
    {
        return Lab::query()->aktif()->get();
    }

    /** @return Collection<int, ParameterUji> */
    public function parameterAktif()
    {
        return ParameterUji::query()->aktif()->with('lab')->get();
    }

    /** Perkiraan tagihan: tarif tiap parameter × jumlah pengujian, ditambah biaya administrasi. */
    public function tagihan(Permohonan $p): int
    {
        $p->loadMissing('parameter');

        return (int) $p->parameter->sum(fn (PermohonanParameter $x) => $x->subtotal()) + (int) Setting::get('biaya_admin');
    }

    /** Jalankan dalam transaksi; berkas yang telanjur ditulis dihapus bila gagal. */
    public function tx(callable $fn): mixed
    {
        $this->written = [];
        try {
            return DB::transaction($fn);
        } catch (\Throwable $e) {
            foreach ($this->written as $path) {
                Storage::disk(self::DISK)->delete($path);
            }
            if ($e instanceof QueryException && $this->isDuplicate($e)) {
                throw new WorkflowException('Data ini sudah tercatat sebelumnya. Muat ulang halaman.');
            }
            throw $e;
        }
    }

    /**
     * Transisi atomik: hanya berhasil jika status di database masih $from.
     * Mencegah klik ganda dan dua petugas memproses data yang sama bersamaan.
     */
    public function transisi(Permohonan $p, Status $from, array $set, string $keterangan, User $oleh): void
    {
        $affected = Permohonan::query()
            ->whereKey($p->getKey())
            ->where('status', $from->value)
            ->update($set + ['updated_at' => now()]);

        if ($affected !== 1) {
            throw new WorkflowException('Status permohonan sudah berubah. Muat ulang halaman untuk melihat kondisi terbaru.');
        }

        $p->refresh();
        $this->catat($p, $p->status, $keterangan, $oleh);
    }

    public function catat(Permohonan $p, Status $status, string $keterangan, ?User $oleh): void
    {
        StatusLog::query()->create([
            'permohonan_id' => $p->id,
            'status' => $status,
            'keterangan' => mb_substr($keterangan, 0, 500),
            'user_id' => $oleh?->id,
        ]);
    }

    /** Kunci baris permohonan selama transaksi (dua lab/penyelia menyelesaikan bersamaan). */
    private function kunci(Permohonan $p): Permohonan
    {
        $fresh = Permohonan::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
        $p->setRawAttributes($fresh->getAttributes(), true);

        return $p;
    }

    private function pastikanStatus(Permohonan $p, Status ...$boleh): void
    {
        if (! in_array($p->status, $boleh, true)) {
            throw new WorkflowException('Status permohonan sudah berubah. Muat ulang halaman untuk melihat kondisi terbaru.');
        }
    }

    // =====================================================================================
    // 1. Pengajuan (pengguna jasa: Ekspor/Test Result, Uji Mandiri, Uji Banding, Pengujian Eksternal)
    // =====================================================================================

    /**
     * Ajukan permohonan berisi satu atau beberapa produk (satu perusahaan, hari yang sama, beda produk).
     * Nomor permohonan sementara (PMH-DDMMYY-NNN); kode sampel SP baru diberikan saat sampel mulai diuji.
     *
     * @param  array<int, array{nama:string, jumlah:int, parameter:array<int,int>}>  $produk  [ [nama, jumlah, [parameter_id => jumlah pengujian]] ]
     * @param  UploadedFile[]  $files
     */
    public function ajukan(User $u, array $data, array $produk, array $files, JenisBayar $jenis = JenisBayar::Mandiri, ?string $ttd = null): Permohonan
    {
        $produk = array_values(array_filter($produk, fn ($x) => ! empty($x['parameter'])));
        if ($produk === []) {
            throw new WorkflowException('Pilih minimal satu parameter uji.');
        }
        if (count($produk) > self::MAKS_PRODUK) {
            throw new WorkflowException('Satu permohonan paling banyak '.self::MAKS_PRODUK.' produk.');
        }
        $idDiminta = collect($produk)->flatMap(fn ($x) => array_keys($x['parameter']))->unique()->all();
        $master = ParameterUji::query()->aktif()->whereIn('parameter_uji.id', $idDiminta)->get()->keyBy('id');
        if ($master->isEmpty()) {
            throw new WorkflowException('Pilih minimal satu parameter uji.');
        }

        return $this->tx(function () use ($u, $data, $produk, $files, $master, $jenis, $ttd) {
            $komoditas = collect($produk)->pluck('komoditas')->map(fn ($k) => trim((string) $k))->filter()->unique()->join(', ');
            $p = Permohonan::query()->create([
                'nama_sampel' => mb_substr(collect($produk)->pluck('nama')->join(', '), 0, 120),
                'jumlah_sampel' => min(65535, collect($produk)->sum(fn ($x) => max(1, (int) $x['jumlah']))),
                'jenis_komoditas' => mb_substr($komoditas !== '' ? $komoditas : (string) ($data['jenis_komoditas'] ?? '-'), 0, 80),
                'tujuan' => $jenis->tujuan(),
            ] + $data + [
                'user_id' => $u->id, 'status' => Status::Diajukan, 'jenis_bayar' => $jenis,
                'pemohon_setuju_at' => now(),
            ]);
            $tgl = now()->format('dmy');
            $this->beriNomor($p, 'kode', fn () => $this->nomorPermohonanBaru($tgl));
            foreach ($produk as $i => $x) {
                $pr = PermohonanProduk::query()->create([
                    'permohonan_id' => $p->id, 'urut' => $i + 1, 'nama' => mb_substr(trim((string) $x['nama']), 0, 120),
                    'jumlah' => max(1, min(500, (int) $x['jumlah'])),
                    'komoditas' => ($x['komoditas'] ?? '') !== '' ? mb_substr(trim((string) $x['komoditas']), 0, 80) : null,
                    'berat' => ($x['berat'] ?? '') !== '' ? mb_substr(trim((string) $x['berat']), 0, 30) : null,
                    'titik_uji' => ($x['titik_uji'] ?? '') !== '' ? (string) $x['titik_uji'] : null,
                ]);
                foreach ($x['parameter'] as $id => $jumlah) {
                    $m = $master->get($id);
                    if (! $m) {
                        continue;
                    }
                    PermohonanParameter::query()->create([
                        'permohonan_id' => $p->id, 'produk_id' => $pr->id, 'parameter_id' => $m->id, 'lab_id' => $m->lab_id,
                        'kode' => $m->kode, 'nama' => $m->nama, 'bidang' => $m->bidang, 'metode' => $m->metode,
                        'persyaratan' => $m->persyaratan, 'satuan' => $m->satuan, 'akreditasi' => $m->akreditasi,
                        'jumlah' => max(1, min(500, (int) $jumlah)), 'tarif' => $m->tarif, 'keterangan' => $m->keterangan,
                        'lama_uji_hari' => $m->lama_uji_hari,
                    ]);
                }
            }
            if (! PermohonanParameter::query()->where('permohonan_id', $p->id)->exists()) {
                throw new WorkflowException('Pilih minimal satu parameter uji.');
            }
            if (! empty($data['alamat']) && empty($data['pelanggan']) && ! $u->alamat && $u->role === Role::PenggunaJasa) {
                $u->forceFill(['alamat' => $data['alamat']])->save();
            }
            $this->simpanBerkas($files, $p, Dokumen::PENDUKUNG, $u);
            TandaTangan::simpan($p, TandaTangan::PEMOHON, $ttd);
            $this->catat($p, Status::Diajukan, $p->diinputPetugas()
                ? "Permohonan {$p->kode} ({$jenis->label()}) dimasukkan {$u->role->label()} {$u->nama} atas nama {$p->pelanggan}"
                : "Permohonan {$p->kode} diajukan secara online ({$jenis->label()})".($p->pelanggan ? " atas nama {$p->pelanggan}" : '').". Pemohon menyetujui metode, biaya, dan waktu pengujian", $u);

            return $p;
        });
    }

    // =====================================================================================
    // 2. Verifikasi permohonan (Administrator) & registrasi sampel (Operator/Admin Lab)
    // =====================================================================================

    /** Kesimpulan kaji ulang permintaan (FPPCU FL/OK/SUB II/8.5.2.a). */
    public const KESIMPULAN = [
        'dapat' => 'Permintaan dapat dilayani',
        'tidak' => 'Permintaan tidak dapat dilayani',
        'eksternal' => 'Laboratorium eksternal (terlampir)',
    ];

    /**
     * Verifikasi + kaji ulang permintaan: personel, bahan uji, dan alat uji siap; kesimpulan dapat dilayani
     * atau dirujuk ke laboratorium eksternal. Permohonan lalu diterima dan menunggu sampel diregistrasi.
     *
     * @param  string[]  $labUji  internal dan/atau eksternal, boleh keduanya (Zoom 16 Des)
     */
    public function verifikasi(Permohonan $p, User $admin, string $kesimpulan = 'dapat', ?string $catatan = null, array $labUji = []): void
    {
        $labUji = $labUji ?: [$kesimpulan === 'eksternal' ? 'eksternal' : 'internal'];
        $kaji = ['personel' => true, 'bahan' => true, 'alat' => true, 'kesimpulan' => $kesimpulan, 'lab_uji' => array_values($labUji),
            'catatan' => $catatan ? mb_substr($catatan, 0, 500) : null, 'oleh' => $admin->id, 'at' => now()->toIso8601String()];
        $teks = $kesimpulan === 'eksternal'
            ? 'Permohonan diterima; '.(in_array('internal', $labUji, true) ? 'diuji di lab internal dan laboratorium eksternal' : 'pengujian dirujuk ke laboratorium eksternal').($catatan ? " ({$catatan})" : '').'.'
            : 'Permohonan diterima: kaji ulang permintaan selesai (personel, bahan, dan alat uji siap).';
        $this->tx(fn () => $this->transisi($p, Status::Diajukan, ['status' => Status::Diterima->value, 'kaji_ulang' => json_encode($kaji)],
            $teks.' Silakan serahkan sampel ke loket untuk diregistrasi', $admin));
    }

    /**
     * Sampel fisik diterima: Operator/Admin Lab menetapkan jenis layanan, sistem meregistrasi sampel. Mandiri menunggu billing; lainnya langsung siap diuji (bayar di belakang).
     *
     * @param  array{bentuk?:?string, kemasan?:?string, suhu?:?string, berat?:?string, penerima_nama?:?string}  $kondisi
     */
    public function registrasi(Permohonan $p, User $operator, JenisBayar $jenis, array $kondisi = [], ?string $ttd = null): string
    {
        return $this->tx(function () use ($p, $operator, $jenis, $kondisi, $ttd) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::Diterima);
            $tagihan = $jenis->gratis() ? 0 : $this->tagihan($p);
            $ke = $jenis->bayarDiAwal() ? Status::MenungguBilling : Status::SiapUji;
            $this->beriAgenda($p);
            PermohonanProduk::query()->where('permohonan_id', $p->id)->update(['kode' => null]);
            TandaTangan::simpan($p, TandaTangan::PENERIMA, $ttd);

            $this->transisi($p, Status::Diterima, [
                'status' => $ke->value, 'jenis_bayar' => $jenis->value, 'tujuan' => $jenis->tujuan()->value,
                'tagihan' => $tagihan, 'diterima_at' => now(), 'diterima_oleh' => $operator->id, 'kode_sampel' => null,
            ] + array_map(fn ($v) => ($v = is_string($v) ? trim($v) : $v) === '' ? null : $v, $kondisi),
                'Sampel diterima dan diregistrasi (No. agenda '.$p->no_agenda.')'
                .(trim((string) ($kondisi['penerima_nama'] ?? '')) !== '' ? ', petugas penerima '.trim($kondisi['penerima_nama']) : '').'. '
                ."Tujuan permohonan: {$jenis->label()}. "
                .(match (true) { $jenis->gratis() => 'Tanpa pembayaran; siap dibuatkan surat tugas.', $jenis->bayarDiAwal() => 'Menunggu penerbitan kode billing SIMPONI.', default => 'Dibayar di belakang; siap dibuatkan surat tugas.' }), $operator);

            return (string) $p->kode;
        });
    }

    private function beriKodeSampel(Permohonan $p): void
    {
        $this->kunci($p);
        if ($p->kode_sampel) {
            return;
        }
        $this->beriNomor($p, 'kode_sampel', fn () => $this->kodeSampelBaru($p->jenis_bayar, now()->format('dmy')));
        $kode = (string) $p->kode_sampel;
        $this->kodeProduk($p, $kode);
        foreach (SuratTugas::query()->where('permohonan_id', $p->id)->get() as $s) {
            $s->update(['nomor' => str_replace(self::KODE_KOSONG, $kode, (string) $s->nomor)]);
        }
    }

    /**
     * Isi kolom bernomor urut ($kolom unik di database). Bila dua proses mendapat nomor yang sama,
     * unique index menolak salah satunya dan nomor dihitung ulang (savepoint, transaksi luar tetap utuh).
     */
    private function beriNomor(Permohonan $p, string $kolom, callable $nomorBaru): void
    {
        for ($coba = 1; ; $coba++) {
            try {
                DB::transaction(fn () => Permohonan::query()->whereKey($p->id)->update([$kolom => $nomorBaru()]));
                $p->{$kolom} = Permohonan::query()->whereKey($p->id)->value($kolom);

                return;
            } catch (QueryException $e) {
                if ($coba >= 5 || ! $this->isDuplicate($e)) {
                    throw $e;
                }
            }
        }
    }

    /** Nomor permohonan online sebelum sampel diregistrasi: PMH-DDMMYY-NNN (urut harian). */
    public function nomorPermohonanBaru(string $tgl): string
    {
        $awalan = "PMH-{$tgl}-";
        $terakhir = Permohonan::query()->where('kode', 'like', $awalan.'%')->pluck('kode')
            ->map(fn (string $k) => (int) substr($k, strlen($awalan)))->max() ?? 0;

        return sprintf('%s%03d', $awalan, $terakhir + 1);
    }

    /**
     * Kode sampel mengikuti buku sampel: {SP.M|SP.PE|SP.S}/DDMMYY.NN.
     * Nomor urut NN per hari dan berlanjut lintas jenis layanan, mis. SP.E/060126.01–.03 lalu SP.S/060126.04.
     */
    public function kodeSampelBaru(JenisBayar $jenis, string $tgl): string
    {
        // Periksa kode & kode_sampel: data versi sebelumnya menyimpan kode SP di kolom kode.
        $pola = 'SP.%/'.$tgl.'.%';
        $terakhir = Permohonan::query()->where('kode', 'like', $pola)->pluck('kode')
            ->merge(Permohonan::query()->where('kode_sampel', 'like', $pola)->pluck('kode_sampel'))
            ->map(fn (string $k) => preg_match('#^SP\.[A-Z]+/'.$tgl.'\.(\d+)#', $k, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;

        return sprintf('%s/%s.%02d', $jenis->kodeSurat(), $tgl, $terakhir + 1);
    }

    /**
     * Nomor agenda ("NO. surat" buku sampel), urut per tahun sejak registrasi. Nomor ini menjadi nomor urut LHP.
     * Dimulai setelah nomor LHP terbesar tahun itu supaya tidak bentrok dengan LHP yang terbit sebelum revisi ini.
     */
    private function beriAgenda(Permohonan $p): void
    {
        if ($p->no_agenda) {
            return;
        }
        $tahun = (int) now()->format('Y');
        Permohonan::query()->whereKey($p->id)->update(['tahun_agenda' => $tahun]);
        $this->beriNomor($p, 'no_agenda', fn () => max(
            (int) Permohonan::query()->where('tahun_agenda', $tahun)->max('no_agenda'),
            (int) Lhu::query()->where('tahun', $tahun)->max('nomor_urut'),
        ) + 1);
        $p->tahun_agenda = $tahun;
    }

    /** Kode tiap produk: satu produk = kode sampel; beberapa produk = kode sampel + A, B, C, ... (seperti di LHP). */
    private function kodeProduk(Permohonan $p, string $kode): void
    {
        $produk = PermohonanProduk::query()->where('permohonan_id', $p->id)->orderBy('urut')->get();
        foreach ($produk as $x) {
            $x->update(['kode' => $produk->count() > 1 ? $kode.PermohonanProduk::akhiran($x->urut) : $kode]);
        }
    }

    /**
     * Admin Lab mengecek isian pengguna jasa dan membetulkan salah ketik (Zoom 16 Des). Yang diubah hanya data
     * permohonan ini; akun pengguna jasa ikut dibetulkan bila $keAkun. Berlaku sampai LHP disahkan.
     *
     * @param  array{pelanggan:string, alamat:string, kontak_nama:?string, pelanggan_telepon:?string, keterangan:?string}  $data
     * @param  array<int, array{nama:string, komoditas:string, jumlah:int, berat:string}>  $produk  [produk_id => isian]
     * @return string[] nama isian yang berubah
     */
    public function cekData(Permohonan $p, User $admin, array $data, array $produk, bool $keAkun = false): array
    {
        return $this->tx(function () use ($p, $admin, $data, $produk, $keAkun) {
            $this->kunci($p);
            if ($p->lhpTerbit() || $p->status === Status::Ditolak) {
                throw new WorkflowException('Data tidak bisa diubah lagi karena LHP sudah disahkan atau permohonan ditolak.');
            }
            $lama = ['pelanggan' => $p->namaPelanggan(), 'alamat' => (string) ($p->alamat ?: $p->pemohon?->alamat),
                'kontak_nama' => $p->namaKontak(), 'pelanggan_telepon' => $p->teleponKontak(), 'keterangan' => (string) $p->keterangan];
            $label = ['pelanggan' => 'nama pelanggan', 'alamat' => 'alamat', 'kontak_nama' => 'personel yang dihubungi',
                'pelanggan_telepon' => 'telepon', 'keterangan' => 'catatan tambahan'];
            $ubah = array_filter($lama, fn ($v, $k) => trim((string) ($data[$k] ?? '')) !== $v, ARRAY_FILTER_USE_BOTH);
            $berubah = array_values(array_intersect_key($label, $ubah));
            $set = array_map(fn ($k) => trim((string) ($data[$k] ?? '')) ?: null, array_combine(array_keys($ubah), array_keys($ubah)));

            $baris = PermohonanProduk::query()->where('permohonan_id', $p->id)->orderBy('urut')->get();
            foreach ($baris as $x) {
                if (! isset($produk[$x->id])) {
                    continue;
                }
                $x->fill(array_intersect_key($produk[$x->id], array_flip(['nama', 'komoditas', 'jumlah', 'berat'])));
                if ($x->isDirty()) {
                    $berubah[] = 'data sampel '.($baris->count() > 1 ? $x->urut : '');
                    $x->save();
                }
            }
            if ($baris->isNotEmpty()) {
                // Ringkasan di permohonan mengikuti produknya, sama seperti saat diajukan.
                $set['nama_sampel'] = mb_substr($baris->pluck('nama')->join(', '), 0, 120);
                $set['jumlah_sampel'] = min(65535, $baris->sum('jumlah'));
                $komoditas = $baris->pluck('komoditas')->filter()->unique()->join(', ');
                if ($komoditas !== '') {
                    $set['jenis_komoditas'] = mb_substr($komoditas, 0, 80);
                }
            }
            if ($keAkun && $p->pemohon?->role === Role::PenggunaJasa) {
                $this->betulkanAkun($p->pemohon, $lama, $data, array_keys($ubah));
            }
            $berubah = array_map('trim', $berubah);
            Permohonan::query()->whereKey($p->id)->update($set + ['data_dicek_at' => now(), 'data_dicek_oleh' => $admin->id, 'updated_at' => now()]);
            $p->refresh();
            $this->catat($p, $p->status, 'Data permohonan dicek '.$admin->role->label()
                .($berubah ? '; diperbaiki: '.implode(', ', $berubah) : '; sudah benar'), $admin);

            return $berubah;
        });
    }

    /** Pembetulan ikut disimpan di akun supaya permohonan berikutnya tidak salah lagi. */
    private function betulkanAkun(User $pemohon, array $lama, array $data, array $ubah): void
    {
        $isi = fn (string $k) => trim((string) ($data[$k] ?? ''));
        if (in_array('kontak_nama', $ubah, true) && $pemohon->nama === $lama['kontak_nama'] && $isi('kontak_nama') !== '') {
            $pemohon->nama = $isi('kontak_nama');
        }
        if (in_array('pelanggan_telepon', $ubah, true) && (string) $pemohon->telepon === $lama['pelanggan_telepon'] && $isi('pelanggan_telepon') !== '') {
            $pemohon->telepon = $isi('pelanggan_telepon');
        }
        $pemohon->save();
        // Nama PT dan alamat dipakai bersama admin perusahaan dan operatornya.
        foreach (['pelanggan' => 'instansi', 'alamat' => 'alamat'] as $k => $kolom) {
            if (in_array($k, $ubah, true) && $isi($k) !== '') {
                User::query()->sePerusahaan($pemohon)->where($kolom, $lama[$k])->update([$kolom => $isi($k)]);
            }
        }
    }

    public function tolak(Permohonan $p, string $alasan, User $admin): void
    {
        $kaji = json_encode(['kesimpulan' => 'tidak', 'catatan' => $alasan, 'oleh' => $admin->id, 'at' => now()->toIso8601String()]);
        $this->tx(function () use ($p, $alasan, $admin, $kaji) {
            // Kode SP dilepas agar nomor urut buku sampel bisa dipakai permohonan berikutnya.
            $this->transisi($p, Status::Diajukan,
                ['status' => Status::Ditolak->value, 'alasan_tolak' => $alasan, 'kaji_ulang' => $kaji, 'kode_sampel' => null],
                "Ditolak (permintaan tidak dapat dilayani): {$alasan}", $admin);
            PermohonanProduk::query()->where('permohonan_id', $p->id)->update(['kode' => null]);
        });
    }

    // =====================================================================================
    // 3. Billing & pembayaran (Operator Bendahara)
    // =====================================================================================

    /** Bendahara menerbitkan billing SIMPONI resmi (Mandiri di awal; lainnya setelah LHP disahkan). */
    /**
     * Bendahara mengunggah PDF billing dari SIMPONI (Zoom 3 Des). Kode billing, nama perusahaan, dan total setoran
     * dibaca otomatis dari PDF, tanpa diketik. Satu kode billing boleh dipakai beberapa permohonan.
     *
     * @return array{kode: string, nama: string, total: int}
     */
    public function terbitkanBilling(Permohonan $p, UploadedFile $berkas, User $bendahara): array
    {
        $data = BillingSimponi::baca((string) file_get_contents($berkas->getRealPath()));
        if (! $data) {
            throw new WorkflowException('Kode billing dan total setoran tidak terbaca. Unggah PDF billing yang diunduh langsung dari SIMPONI.');
        }
        try {
            $this->tx(function () use ($p, $berkas, $bendahara, $data) {
                $this->transisi($p, Status::MenungguBilling,
                    ['status' => Status::MenungguPembayaran->value, 'kode_billing' => $data['kode'], 'tagihan' => $data['total'],
                        'billing_at' => now(), 'billing_kedaluwarsa_at' => null, 'nomor_aju' => null, 'nomor_pnbp' => null,
                        'dibayar_at' => null, 'bank_bayar' => null, 'channel_bayar' => null, 'ntb' => null, 'ntpn' => null],
                    ($p->lhpTerbit() ? 'LHP sudah disahkan. ' : '').'Billing SIMPONI '.$data['kode'].' diunggah'
                    .($data['nama'] !== '' ? ' atas nama '.$data['nama'] : '').', total setoran '.rupiah($data['total']), $bendahara);
                $this->simpanBerkas([$berkas], $p, Dokumen::BILLING, $bendahara);
            });
        } catch (WorkflowException $e) {
            if (Permohonan::query()->where('kode_billing', $data['kode'])->whereKeyNot($p->id)->exists()) {
                throw new WorkflowException("Kode billing {$data['kode']} sudah dipakai permohonan lain. Satu billing untuk beberapa permohonan bisa dipakai setelah database diperbarui.");
            }
            throw $e;
        }

        return $data;
    }

    /** Pengguna jasa mengunggah bukti setor. */
    public function bayar(Permohonan $p, UploadedFile $bukti, User $u): void
    {
        $this->tx(function () use ($p, $bukti, $u) {
            $this->transisi($p, Status::MenungguPembayaran,
                ['status' => Status::MenungguKonfirmasiBayar->value], 'Bukti pembayaran SIMPONI diunggah pengguna jasa', $u);
            $this->simpanBerkas([$bukti], $p, Dokumen::BUKTI_BAYAR, $u);
        });
    }

    /**
     * Bendahara menyatakan lunas (Zoom 3 Des: cukup Lunas, tanpa bank/NTB/NTPN). Boleh tanpa bukti setor dari
     * pengguna jasa, karena bendahara mengecek dana masuk di SIMPONI (mis. pengguna yang tidak pernah mengirim bukti bayar).
     * Sebelum diuji => siap dibuatkan surat tugas. Setelah LHP disahkan (bayar di belakang) => selesai.
     */
    public function terimaPembayaran(Permohonan $p, User $bendahara): Status
    {
        $this->pastikanStatus($p, Status::MenungguPembayaran, Status::MenungguKonfirmasiBayar);
        $ke = $p->lhpTerbit() ? Status::Selesai : Status::SiapUji;
        $this->tx(fn () => $this->transisi($p, $p->status,
            ['status' => $ke->value, 'dibayar_at' => now(), 'ntpn' => null, 'bank_bayar' => null, 'channel_bayar' => null, 'ntb' => null],
            'Pembayaran SIMPONI lunas. '
            .($ke === Status::Selesai ? 'LHP selesai dan dapat diambil di kantor Balai' : 'Sampel siap dibuatkan surat tugas pengujian'), $bendahara));

        return $ke;
    }

    public function tolakPembayaran(Permohonan $p, string $catatan, User $bendahara): void
    {
        $this->tx(fn () => $this->transisi($p, Status::MenungguKonfirmasiBayar,
            ['status' => Status::MenungguPembayaran->value, 'ntpn' => null],
            'Bukti pembayaran ditolak'.($catatan !== '' ? ": {$catatan}" : ''), $bendahara));
    }

    // =====================================================================================
    // 4. Surat tugas (Admin Laboratorium) & pengujian (Analis/Penyelia)
    // =====================================================================================

    /**
     * Terbitkan surat tugas pengujian (template FL/OK/SUB II/8.5.3.d): satu surat per sampel dengan
     * No. FPPC dari kode sampel, menugaskan penyelia setiap bidang yang parameternya diminta.
     * Sampel lalu masuk ke lab-lab itu bersamaan (paralel).
     *
     * @param  array<int, int|null>  $penyelia  [lab_id => user_id penyelia]
     * @return Collection<int, SuratTugas>
     */
    public function buatSuratTugas(Permohonan $p, User $operator, array $penyelia = [], ?string $catatan = null, ?array $penanda = null): Collection
    {
        return $this->tx(function () use ($p, $operator, $penyelia, $catatan, $penanda) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::SiapUji);
            $p->load('parameter');
            $labs = Lab::query()->whereIn('id', $p->labTerlibat())->orderBy('urutan')->get();
            if ($labs->isEmpty()) {
                throw new WorkflowException('Permohonan ini belum punya parameter uji.');
            }

            $surat = collect();
            $nomor = $this->nomorSuratTugas($p);
            $catatan = $catatan !== null && trim($catatan) !== '' ? mb_substr(trim($catatan), 0, 1000) : null;
            foreach ($labs as $lab) {
                $pid = $penyelia[$lab->id] ?? null;
                $pj = $pid ? User::query()->whereKey($pid)->where('role', Role::Penyelia->value)->where('lab_id', $lab->id)->where('aktif', true)->first() : null;
                if ($pid && ! $pj) {
                    throw new WorkflowException("Penyelia yang dipilih untuk Lab {$lab->nama} tidak valid.");
                }
                $pj ??= $lab->penyelia()->first();
                $surat->push(SuratTugas::query()->create([
                    'permohonan_id' => $p->id, 'lab_id' => $lab->id, 'nomor' => $nomor,
                    'penyelia_id' => $pj?->id, 'dibuat_oleh' => $operator->id, 'catatan' => $catatan,
                    'penanda_nama' => $penanda['nama'] ?? null, 'penanda_nip' => ($penanda['nip'] ?? '') ?: null,
                ]));
                $this->masukLab($p, $lab);
            }
            // Zoom 3 Des: setelah surat tugas, sampel ke preparasi dulu baru ke penyelia tiap lab.
            $this->transisi($p, Status::SiapUji, ['status' => Status::Preparasi->value],
                'Surat tugas pengujian '.($p->kode_sampel ? $nomor.' ' : '').'diterbitkan untuk bidang '.$labs->pluck('nama')->join(', ', ' dan ').'. Sampel menuju preparasi', $operator);

            return $surat;
        });
    }

    /** Penyelia preparasi selesai menyiapkan sampel; sampel diteruskan ke penyelia tiap lab. Nama Petugas Preparasi di Lembar Disposisi diambil dari isian, bukan akun yang login (Zoom 10 Des). */
    /** @param  array<int|string, array{otot?:mixed, utuh?:mixed, lain?:?string}>  $targetOrgan  [produk_id => centang Target Organ] */
    public function selesaiPreparasi(Permohonan $p, User $petugas, ?string $namaPetugas = null, array $targetOrgan = [], ?string $ttd = null): void
    {
        $namaPetugas = trim((string) $namaPetugas) ?: $petugas->nama;
        $this->tx(function () use ($p, $petugas, $namaPetugas, $targetOrgan, $ttd) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::Preparasi);
            $this->isiTargetOrgan($p, $targetOrgan);
            $this->setujui($p, Persetujuan::PREPARASI, null, $petugas);
            TandaTangan::simpan($p, TandaTangan::PREPARASI, $ttd);
            $labs = Lab::query()->whereIn('id', $p->suratTugas()->pluck('lab_id'))->orderBy('urutan')->pluck('nama');
            $this->transisi($p, Status::Preparasi, ['status' => Status::DiLab->value, 'petugas_preparasi' => mb_substr($namaPetugas, 0, 150)],
                "Preparasi selesai oleh {$namaPetugas}. Sampel diteruskan ke penyelia bidang ".$labs->join(', ', ' dan '), $petugas);
        });
    }

    public function simpanPreparasi(Permohonan $p, ?string $namaPetugas, array $targetOrgan, ?string $ttd): void
    {
        $this->tx(function () use ($p, $namaPetugas, $targetOrgan, $ttd) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::Preparasi);
            $this->isiTargetOrgan($p, $targetOrgan);
            Permohonan::query()->whereKey($p->id)->toBase()->update(['petugas_preparasi' => mb_substr(trim((string) $namaPetugas), 0, 150) ?: null]);
            if ($ttd) {
                TandaTangan::simpan($p, TandaTangan::PREPARASI, $ttd);
            } else {
                TandaTangan::query()->where('permohonan_id', $p->id)->where('jenis', TandaTangan::PREPARASI)->delete();
            }
        });
    }

    private function isiTargetOrgan(Permohonan $p, array $targetOrgan): void
    {
        foreach ($p->produk()->get() as $pr) {
            $o = $targetOrgan[$pr->id] ?? [];
            $pr->update([
                'organ_otot' => (bool) ($o['otot'] ?? false),
                'organ_utuh' => (bool) ($o['utuh'] ?? false),
                'organ_lain' => mb_substr(trim((string) ($o['lain'] ?? '')), 0, 60) ?: null,
            ]);
        }
    }

    /** No. FPPC surat tugas, mis. SP.S/050126.02/FPPCU/SUB II/I/2026 (format di Pengaturan). */
    private function nomorSuratTugas(Permohonan $p): string
    {
        $urut = SuratTugas::query()->whereYear('created_at', now()->year)->distinct()->count('permohonan_id') + 1;

        return $this->formatNomor(Setting::get('format_nomor_surat_tugas'), $urut, now(), ['{kode_sampel}' => $p->kode_sampel ?: self::KODE_KOSONG]);
    }

    /** Ganti {urut} (4 digit), {bulan} (Romawi), {tahun}, dan tambahan lain pada format nomor dari Pengaturan. */
    public function formatNomor(string $format, int $urut, \DateTimeInterface $tgl, array $tambahan = []): string
    {
        $romawi = ['I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][(int) $tgl->format('n') - 1];

        return strtr($format, $tambahan + ['{urut}' => sprintf('%04d', $urut), '{bulan}' => $romawi, '{tahun}' => $tgl->format('Y')]);
    }

    /**
     * Norma (hari kerja) sebuah permohonan: lama uji parameter terpanjang (Pak Zaki 27 Nov), per lab bila $labId
     * diisi. Parameter tanpa lama uji memakai norma lab-nya; tanpa parameter sama sekali memakai $cadangan.
     */
    public function normaHari(Permohonan $p, ?int $labId, int $cadangan): int
    {
        $hari = PermohonanParameter::query()->where('permohonan_id', $p->id)
            ->when($labId, fn ($q) => $q->where('lab_id', $labId))
            ->with('lab:id,norma_hari')->get(['lab_id', 'lama_uji_hari'])
            ->map(fn ($x) => $x->lama_uji_hari ?? $x->lab?->norma_hari ?? $cadangan);

        return (int) ($hari->max() ?? $cadangan);
    }

    /** Catat sampel masuk sebuah lab beserta batas norma waktunya (dibuka ulang bila sudah ada). */
    public function masukLab(Permohonan $p, Lab $lab): TahapLab
    {
        $now = now();
        $norma = $this->normaHari($p, $lab->id, $lab->norma_hari);
        $tahap = TahapLab::query()->updateOrCreate(['permohonan_id' => $p->id, 'lab_id' => $lab->id], [
            'norma_hari' => $norma, 'masuk_at' => $now,
            'batas_at' => HariKerja::batas($now, $norma), 'selesai_at' => null,
        ]);
        if (! $p->masuk_lab_at) {
            // Semua lab mulai menguji bersamaan, jadi target sampel jadi = lama uji parameter terpanjang.
            Permohonan::query()->whereKey($p->id)->update([
                'masuk_lab_at' => $now,
                'target_selesai_at' => HariKerja::batas($now, $this->normaHari($p, null, (int) Setting::get('norma_total_hari'))),
            ]);
            $p->masuk_lab_at = $now;
        }

        return $tahap;
    }

    /** Pengujian sebuah lab dimulai: batas norma lab dan target sampel jadi dihitung dari sekarang (Zoom 16 Des). */
    private function mulaiUji(Permohonan $p, TahapLab $tahap): void
    {
        $now = now();
        $tahap->update(['mulai_uji_at' => $now, 'batas_at' => HariKerja::batas($now, $tahap->norma_hari)]);
        // Sampel jadi setelah lab terakhir selesai; lab yang belum menugaskan analis masih memakai batas sejak masuk lab.
        $target = TahapLab::query()->where('permohonan_id', $p->id)->get()->max('batas_at');
        Permohonan::query()->whereKey($p->id)->update(['target_selesai_at' => $target]);
    }

    /** Tahap lab yang sedang berjalan untuk lab petugas ini, atau null. */
    public function tahapTerbuka(Permohonan $p, ?int $labId): ?TahapLab
    {
        if ($p->status !== Status::DiLab || ! $labId) {
            return null;
        }

        return TahapLab::query()->where('permohonan_id', $p->id)->where('lab_id', $labId)->whereNull('selesai_at')->first();
    }

    /** Analis menyatakan ikut menangani sampel di lab-nya; namanya tampil di detail permohonan. */
    public function tangani(Permohonan $p, User $petugas): void
    {
        $tahap = $this->tahapTerbuka($p, $petugas->lab_id) ?? throw new WorkflowException('Sampel ini tidak ada di antrean lab Anda.');
        $this->tx(function () use ($p, $petugas, $tahap) {
            if ($tahap->operator()->whereKey($petugas->id)->exists()) {
                throw new WorkflowException('Anda sudah tercatat menangani sampel ini.');
            }
            $tahap->operator()->attach($petugas->id, ['created_at' => now()]);
            $this->beriKodeSampel($p);
            Permohonan::query()->whereKey($p->id)->update(['updated_at' => now()]);
            $this->catat($p, Status::DiLab, "Sampel ditangani {$petugas->nama} (Lab {$petugas->lab?->nama})", $petugas);
        });
    }

    /**
     * Disposisi: penyelia menugaskan analis lab-nya untuk tiap parameter (Lembar Disposisi).
     * Analis yang ditugaskan ikut tercatat menangani sampel.
     *
     * Parameter organoleptik dinilai 6 panelis yang dipilih penyelia dari Panelis Standar (Zoom 16 Des).
     *
     * @param  array<int, int|null>  $analis  [permohonan_parameter_id => user_id analis | null]
     * @param  array<int, int[]>  $panelis  [permohonan_parameter_id => user_id panelis]
     */
    public function disposisi(Permohonan $p, User $penyelia, array $analis, array $panelis = []): int
    {
        if ($penyelia->role !== Role::Penyelia) {
            throw new WorkflowException('Hanya penyelia yang dapat membuat disposisi analis.');
        }
        $tahap = $this->tahapTerbuka($p, $penyelia->lab_id) ?? throw new WorkflowException('Sampel ini tidak ada di antrean lab Anda.');

        return $this->tx(function () use ($p, $penyelia, $analis, $panelis, $tahap) {
            $boleh = User::pilihanAnalis($penyelia->lab_id)->pluck('nama', 'id');
            $baris = PermohonanParameter::query()->where('permohonan_id', $p->id)->where('lab_id', $penyelia->lab_id)->get();
            // Hanya penugasan pertama yang memulai pengujian; mengganti analis tidak menggeser tanggalnya.
            $mulai = ! $tahap->mulai_uji_at && ! $baris->contains(fn ($b) => $b->analis_id || $b->panelis);
            $ubah = 0;
            $namaPanelis = collect();
            foreach ($baris as $b) {
                if ($b->organoleptik()) {
                    if (array_key_exists($b->id, $panelis)) {
                        $ubah += (int) $this->pilihPanelis($b, (array) $panelis[$b->id]);
                    }
                    $namaPanelis = $namaPanelis->merge(array_column($b->panelis ?? [], 'nama'));

                    continue;
                }
                if (! array_key_exists($b->id, $analis)) {
                    continue;
                }
                $id = $analis[$b->id] ? (int) $analis[$b->id] : null;
                if ($id !== null && ! $boleh->has($id)) {
                    throw new WorkflowException('Analis yang dipilih bukan analis aktif di lab Anda.');
                }
                if ($b->analis_id !== $id) {
                    $b->update(['analis_id' => $id]);
                    $ubah++;
                }
            }
            $dipakai = $baris->fresh()->pluck('analis_id')->filter()->unique();
            if ($dipakai->isNotEmpty()) {
                $tahap->operator()->syncWithoutDetaching($dipakai->mapWithKeys(fn ($id) => [$id => ['created_at' => now()]])->all());
            }
            Permohonan::query()->whereKey($p->id)->update(['updated_at' => now()]);
            if ($ubah > 0) {
                if ($mulai) {
                    $this->mulaiUji($p, $tahap);
                }
                $this->beriKodeSampel($p);
                $this->catat($p, Status::DiLab, "Disposisi Lab {$penyelia->lab?->nama} oleh {$penyelia->nama}: "
                    .$dipakai->map(fn ($id) => $boleh[$id] ?? '?')->merge($namaPanelis->unique())->join(', '), $penyelia);
            }

            return $ubah;
        });
    }

    /** Tepat 6 panelis dari daftar Panelis Standar. Nilai panelis yang diganti ikut dilepas. */
    private function pilihPanelis(PermohonanParameter $b, array $id): bool
    {
        $id = array_values(array_unique(array_map('intval', array_filter($id, 'is_scalar'))));
        if (count($id) !== Organoleptik::JUMLAH_PANELIS) {
            throw new WorkflowException('Pilih tepat '.Organoleptik::JUMLAH_PANELIS.' panelis organoleptik.');
        }
        $baru = User::pilihanPanelis()->whereKey($id)->get(['id', 'nama'])->map(fn ($u) => ['id' => $u->id, 'nama' => $u->nama])->all();
        if (count($baru) !== count($id)) {
            throw new WorkflowException('Panelis yang dipilih bukan Panelis Standar Organoleptik yang aktif.');
        }
        if (array_column($b->panelis ?? [], 'id') === array_column($baru, 'id')) {
            return false;
        }
        $lembar = $b->lembar_kerja;
        if ($lembar) {
            $lembar['skor'] = array_intersect_key($lembar['skor'] ?? [], array_flip($id));
        }
        $b->update(['panelis' => $baru, 'analis_id' => null, 'lembar_kerja' => $lembar, 'hasil' => Organoleptik::teks($lembar)]);

        return true;
    }

    /**
     * Simpan hasil parameter lab petugas. Bila $selesai, semua parameter lab itu wajib terisi,
     * tahap lab ditutup, dan bila seluruh lab sudah selesai sampel menunggu paraf penyelia.
     *
     * @param  array<int, array{hasil?:?string, memenuhi?:mixed, keterangan?:?string}>  $hasil  [permohonan_parameter_id => ...]
     * @param  UploadedFile[]  $files
     * @return bool true bila seluruh pengujian selesai (masuk pemeriksaan)
     */
    public function simpanHasil(Permohonan $p, User $petugas, array $hasil, array $files, bool $selesai, array $lembar = []): bool
    {
        if (! $petugas->isLab()) {
            throw new WorkflowException('Hanya analis atau penyelia lab yang dapat menginput hasil.');
        }

        return $this->tx(function () use ($p, $petugas, $hasil, $files, $selesai, $lembar) {
            $this->kunci($p);
            $lab = $petugas->lab ?? throw new WorkflowException('Akun Anda belum ditempatkan di lab.');
            $tahap = $this->tahapTerbuka($p, $lab->id) ?? throw new WorkflowException('Sampel ini tidak ada di antrean lab Anda.');

            $baris = PermohonanParameter::query()->where('permohonan_id', $p->id)->where('lab_id', $lab->id)->get();
            foreach ($baris as $b) {
                $in = $hasil[$b->id] ?? null;
                // Parameter yang didisposisikan ke analis lain hanya diisi analis itu (atau penyelia).
                if ($petugas->role === Role::PetugasLab && $b->analis_id && $b->analis_id !== $petugas->id) {
                    continue;
                }
                if ($b->organoleptik()) {
                    // Hasil organoleptik dihitung dari nilai panelis, tidak diketik.
                    if ($b->panelis && is_array($lembar[$b->id] ?? null)) {
                        try {
                            $isi = Organoleptik::rapikan($lembar[$b->id], $b->panelis);
                        } catch (\InvalidArgumentException $e) {
                            throw new WorkflowException($e->getMessage());
                        }
                        if ($isi != $b->lembar_kerja) {
                            $b->fill(['lembar_kerja' => $isi, 'diinput_oleh' => $petugas->id, 'diinput_at' => now()])->save();
                        }
                        $in = (is_array($in) ? $in : []) + ['memenuhi' => $b->memenuhi === null ? '' : (string) (int) $b->memenuhi, 'keterangan' => $b->keterangan];
                        $in['hasil'] = Organoleptik::teks($isi);
                    } elseif (is_array($in)) {
                        $in['hasil'] = $b->hasil;
                    }
                } elseif (is_array($lembar[$b->id] ?? null) && ($def = AgendaMikro::untukMetode($b->metode))) {
                    $isi = $this->isiLembar($def, $lembar[$b->id], max(1, (int) $b->jumlah));
                    if ($isi !== $b->lembar_kerja) {
                        $b->fill(['lembar_kerja' => $isi, 'diinput_oleh' => $petugas->id, 'diinput_at' => now()])->save();
                    }
                }
                if (! is_array($in)) {
                    continue;
                }
                $nilai = trim((string) ($in['hasil'] ?? ''));
                if ($nilai !== '' && ($pilihan = $b->pilihanHasil())) {
                    // Isian lama "Negatif" tanpa satuan disamakan dengan pilihannya.
                    $nilai = collect($pilihan)->first(fn ($x) => in_array($nilai, [$x, strstr($x, '/', true)], true))
                        ?? throw new WorkflowException("Pilih hasil {$b->nama}: ".implode(' atau ', $pilihan).'.');
                }
                $memenuhi = match ((string) ($in['memenuhi'] ?? '')) {
                    '1' => true, '0' => false, default => null,
                };
                $ket = trim((string) ($in['keterangan'] ?? ''));
                $nilai = $nilai !== '' ? mb_substr($nilai, 0, 150) : null;
                $ket = $ket !== '' ? mb_substr($ket, 0, 300) : null;
                if ($b->hasil !== $nilai || $b->memenuhi !== $memenuhi || $b->keterangan !== $ket) {
                    $b->fill(['hasil' => $nilai, 'memenuhi' => $memenuhi, 'keterangan' => $ket,
                        'diinput_oleh' => $petugas->id, 'diinput_at' => now()])->save();
                }
            }
            $this->beriKodeSampel($p);
            $this->simpanBerkas($files, $p, Dokumen::LAMPIRAN_LAB, $petugas, $lab->id);
            $tahap->operator()->syncWithoutDetaching([$petugas->id => ['created_at' => now()]]);
            Permohonan::query()->whereKey($p->id)->update(['updated_at' => now()]);

            if (! $selesai) {
                return false;
            }
            foreach ($baris->fresh()->filter->organoleptik() as $b) {
                if (count($b->panelis ?? []) !== Organoleptik::JUMLAH_PANELIS) {
                    throw new WorkflowException('Penyelia belum memilih '.Organoleptik::JUMLAH_PANELIS." panelis untuk {$b->nama}.");
                }
                if ($belum = Organoleptik::belumLengkap($b->lembar_kerja)) {
                    throw new WorkflowException("Lengkapi nilai {$b->nama} dari ".Organoleptik::JUMLAH_PANELIS.' panelis untuk kolom: '.implode(', ', $belum).'.');
                }
            }
            $kurang = $baris->fresh()->reject->sudahDiisi();
            if ($kurang->isNotEmpty()) {
                throw new WorkflowException('Lengkapi hasil dan kesesuaian persyaratan untuk: '.$kurang->pluck('nama')->join(', ').'.');
            }
            $tahap->update(['selesai_at' => now()]);
            Pengembalian::query()->where('permohonan_id', $p->id)->where('lab_id', $lab->id)->whereNull('selesai_at')->update(['selesai_at' => now()]);

            $masihBuka = TahapLab::query()->where('permohonan_id', $p->id)->whereNull('selesai_at')->exists();
            if ($masihBuka) {
                $this->catat($p, Status::DiLab, "Pengujian Lab {$lab->nama} selesai", $petugas);

                return false;
            }
            $this->transisi($p, Status::DiLab, ['status' => Status::MenungguParaf->value, 'current_lab_id' => null],
                "Pengujian Lab {$lab->nama} selesai. Seluruh hasil lengkap, menunggu paraf penyelia", $petugas);

            return true;
        });
    }

    /** Isian lembar Agenda Pemeriksaan: hanya sel yang ada di formulir, maks. 30 karakter, kosong dibuang. */
    private function isiLembar(array $def, array $masuk, int $jumlah): ?array
    {
        $sah = AgendaMikro::kunciSah($def);
        $hasil = [];
        for ($s = 1; $s <= $jumlah; $s++) {
            $sel = is_array($masuk[$s] ?? null) ? $masuk[$s] : [];
            foreach ($sah as $k) {
                // Satu sampel: kolom Hasil lembar adalah hasil LHP (disimpan di kolom hasil parameter).
                if ($k === 'hasil' && $jumlah === 1) {
                    continue;
                }
                $v = trim((string) ($sel[$k] ?? ''));
                if ($v !== '') {
                    $hasil["s{$s}"][$k] = mb_substr($v, 0, $k === 'hasil' ? 60 : 30);
                }
            }
        }

        return $hasil ?: null;
    }

    // =====================================================================================
    // 5. Paraf (Penyelia) -> Validasi (Administrator) -> Paraf (Admin Lab) -> Pengesahan (Penanggung Jawab)
    // =====================================================================================

    /** Administrator memvalidasi: seluruh data LHP sesuai permohonan dan lengkap (setelah diparaf penyelia). */
    public function periksa(Permohonan $p, User $admin, ?string $catatan = null): void
    {
        $this->tx(function () use ($p, $admin, $catatan) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::MenungguPemeriksaan);
            $this->setujui($p, Persetujuan::PERIKSA, null, $admin, $catatan);
            Pengembalian::query()->where('permohonan_id', $p->id)->where('jenis', Pengembalian::PERBAIKAN)->whereNull('selesai_at')->update(['selesai_at' => now()]);
            $this->transisi($p, Status::MenungguPemeriksaan, ['status' => Status::MenungguParafAdmin->value],
                'Hasil pengujian divalidasi Administrator: sesuai permohonan dan lengkap. Menunggu paraf Admin Laboratorium', $admin);
        });
    }

    /** Penyelia memaraf hasil bidangnya. Bila semua bidang sudah diparaf, hasil menunggu validasi Administrator. */
    /** @param string|null $gambar paraf yang digambar penyelia (data URL PNG), dicetak di LHP */
    public function paraf(Permohonan $p, User $penyelia, ?string $gambar = null): bool
    {
        return $this->tx(function () use ($p, $penyelia, $gambar) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::MenungguParaf);
            $p->load('parameter');
            $labs = $p->labTerlibat();
            if ($penyelia->role !== Role::Penyelia || ! $labs->contains($penyelia->lab_id)) {
                throw new WorkflowException('Anda bukan penyelia bidang yang menguji sampel ini.');
            }
            if (Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', Persetujuan::PARAF)->where('lab_id', $penyelia->lab_id)->exists()) {
                throw new WorkflowException('Hasil bidang Anda sudah diparaf.');
            }
            $this->setujui($p, Persetujuan::PARAF, $penyelia->lab_id, $penyelia, null, $gambar);
            $sudah = Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', Persetujuan::PARAF)->pluck('lab_id');
            if ($labs->diff($sudah)->isEmpty()) {
                $this->transisi($p, Status::MenungguParaf, ['status' => Status::MenungguPemeriksaan->value],
                    "Diparaf {$penyelia->nama} (Penyelia {$penyelia->lab?->nama}). Semua bidang sudah diparaf, menunggu validasi Administrator", $penyelia);

                return true;
            }
            Permohonan::query()->whereKey($p->id)->update(['updated_at' => now()]);
            $this->catat($p, Status::MenungguParaf, "Diparaf {$penyelia->nama} (Penyelia {$penyelia->lab?->nama})", $penyelia);

            return false;
        });
    }

    /** Admin Laboratorium memaraf LHP setelah divalidasi Administrator; lalu LHP menunggu pengesahan. */
    public function parafAdmin(Permohonan $p, User $admin, ?string $gambar = null): void
    {
        if ($admin->role !== Role::AdminLab) {
            throw new WorkflowException('Hanya Admin Laboratorium yang memaraf pada tahap ini.');
        }
        $this->tx(function () use ($p, $admin, $gambar) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::MenungguParafAdmin);
            $this->setujui($p, Persetujuan::PARAF_ADMIN, null, $admin, null, $gambar);
            $this->transisi($p, Status::MenungguParafAdmin, ['status' => Status::MenungguPengesahan->value],
                "Diparaf {$admin->nama} (Admin Laboratorium). Menunggu pengesahan", $admin);
        });
    }

    /**
     * Penanggung Jawab mengesahkan: LHP bernomor (urut agenda per tahun), kode verifikasi + QR.
     * Mandiri => selesai. Lainnya => menunggu billing (bayar di belakang).
     */
    /** @param array{nama:string, nip:string}|null $penanda penandatangan LHP yang dipilih (Lhu::pilihanPenanda) */
    public function sahkan(Permohonan $p, User $pj, ?string $jabatan = null, ?array $penanda = null, ?string $coret = null, ?string $paraf = null): Lhu
    {
        if ($pj->role !== Role::PenanggungJawab) {
            throw new WorkflowException('Hanya Penanggung Jawab Laboratorium yang dapat mengesahkan LHP.');
        }
        if ($jabatan !== null && ! isset(Lhu::JABATAN[$jabatan])) {
            throw new WorkflowException('Jabatan penanda tangan tidak dikenal.');
        }
        if ($coret !== null && ! isset(Lhu::CORET[$coret])) {
            throw new WorkflowException('Pilihan coretan catatan LHP tidak dikenal.');
        }

        return $this->tx(function () use ($p, $pj, $jabatan, $penanda, $coret, $paraf) {
            $this->kunci($p);
            $this->pastikanStatus($p, Status::MenungguPengesahan);
            $sidik = $this->sidikHasil($p);
            $kadaluarsa = Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', '!=', Persetujuan::PREPARASI)->where('sidik', '!=', $sidik)->exists();
            if ($kadaluarsa) {
                throw new WorkflowException('Hasil uji berubah setelah diperiksa/diparaf. Kembalikan ke lab untuk diperiksa ulang.');
            }
            // Pilihan coretan disimpan di kolom catatan yang sudah ada, tanpa migrasi baru.
            // Tanda tangan penanda tangan dari PDF yang diunggah, dicetak di kiri namanya di LHP.
            $this->setujui($p, Persetujuan::SAH, null, $pj, $coret, $paraf ?: null);

            // Nomor LHP = nomor agenda buku sampel; bulan Romawi = bulan sampel diterima (bukan bulan pengesahan).
            // Contoh dokumen Balai: SP.E/290626.02, No. agenda 437, disahkan 1 Juli -> 0437/.../VI/2026.
            if ($p->no_agenda) {
                $tahun = (int) $p->tahun_agenda;
                $urut = (int) $p->no_agenda;
            } else {
                // Diregistrasi sebelum ada nomor agenda: ambil nomor berikutnya.
                $tahun = (int) ($p->diterima_at ?? now())->format('Y');
                $urut = max(
                    (int) Lhu::query()->where('tahun', $tahun)->max('nomor_urut'),
                    (int) Permohonan::query()->where('tahun_agenda', $tahun)->max('no_agenda'),
                ) + 1;
            }
            $nomor = $this->formatNomor(Setting::get('format_nomor_lhp'), $urut, $p->diterima_at ?? now());
            $memenuhi = PermohonanParameter::query()->where('permohonan_id', $p->id)->where('memenuhi', false)->doesntExist();
            $lhu = Lhu::query()->firstOrNew(['permohonan_id' => $p->id]);
            $lhu->fill([
                'nomor' => $nomor, 'tahun' => $tahun, 'nomor_urut' => $urut, 'versi_sidik' => 7,
                'status_izin' => $memenuhi ? StatusIzin::Lulus : StatusIzin::TidakLulus,
                'kode_verifikasi' => strtoupper(bin2hex(random_bytes(6))), 'validated_by' => $pj->id, 'validated_at' => now(),
                'jabatan_penanda' => $jabatan,
                'penanda_nama' => $penanda['nama'] ?? null, 'penanda_nip' => ($penanda['nip'] ?? '') !== '' ? $penanda['nip'] : null,
            ]);
            $lhu->setRelation('permohonan', $p);
            [$hash, $sig] = $this->sidik($p, $lhu);
            $lhu->fill(['hash' => $hash, 'signature' => $sig])->save();
            $p->setRelation('lhu', $lhu);

            $ke = $p->mandiri() || $p->gratis() ? Status::Selesai : Status::MenungguBilling;
            $this->transisi($p, Status::MenungguPengesahan, ['status' => $ke->value],
                "LHP {$nomor} disahkan oleh {$pj->nama}. "
                .($ke === Status::Selesai ? 'LHP selesai dan dapat diambil di kantor Balai' : 'Menunggu billing SIMPONI (dibayar di belakang)'), $pj);

            return $lhu;
        });
    }

    private function setujui(Permohonan $p, string $jenis, ?int $labId, User $u, ?string $catatan = null, ?string $gambar = null): void
    {
        Persetujuan::query()->create([
            'permohonan_id' => $p->id, 'jenis' => $jenis, 'lab_id' => $labId, 'user_id' => $u->id,
            'catatan' => $catatan ? mb_substr($catatan, 0, 500) : null, 'sidik' => $this->sidikHasil($p), 'created_at' => now(),
            'paraf_gambar' => $gambar,
        ]);
    }

    /** Jenis pengembalian yang boleh dipilih pada status tertentu (sesuai flowchart). */
    public static function pilihanKembali(Status $status): array
    {
        return match (true) {
            // Validasi hasil (Administrator): data belum benar/lengkap -> kembali ke pengujian.
            // Paraf penyelia / validasi hasil (Administrator): data belum benar/lengkap -> kembali ke pengujian.
            in_array($status, [Status::MenungguParaf, Status::MenungguPemeriksaan], true) => [Pengembalian::REVISI, Pengembalian::UJI_ULANG],
            // Paraf Admin Lab / pengesahan tidak disetujui: perbaikan data -> Administrator; pengujian ulang -> lab.
            in_array($status, [Status::MenungguParafAdmin, Status::MenungguPengesahan], true) => [Pengembalian::PERBAIKAN, Pengembalian::UJI_ULANG],
            default => [],
        };
    }

    /**
     * Kembalikan proses sebelum LHP disahkan. Pemeriksaan & paraf sebelumnya gugur.
     * - REVISI / UJI_ULANG: kembali ke lab yang bersangkutan, lalu divalidasi ulang.
     * - PERBAIKAN: kembali ke validasi hasil oleh Administrator.
     */
    public function kembalikan(Permohonan $p, User $oleh, ?int $labId, string $jenis, string $catatan): void
    {
        $this->tx(function () use ($p, $oleh, $labId, $jenis, $catatan) {
            $this->kunci($p);
            if (! in_array($jenis, self::pilihanKembali($p->status), true)) {
                throw new WorkflowException('Pilihan pengembalian ini tidak berlaku pada tahap sekarang. Muat ulang halaman.');
            }
            if ($jenis === Pengembalian::PERBAIKAN) {
                Pengembalian::query()->create([
                    'permohonan_id' => $p->id, 'lab_id' => null, 'jenis' => $jenis, 'catatan' => mb_substr($catatan, 0, 1000),
                    'oleh' => $oleh->id, 'dari_status' => $p->status->value, 'created_at' => now(),
                ]);
                // Paraf penyelia tetap berlaku (hasil uji tidak berubah); validasi dan paraf sesudahnya diulang.
                Persetujuan::query()->where('permohonan_id', $p->id)->whereNotIn('jenis', [Persetujuan::PARAF, Persetujuan::PREPARASI])->delete();
                $this->transisi($p, $p->status, ['status' => Status::MenungguPemeriksaan->value],
                    "Hasil belum disetujui, perlu perbaikan data. Dikembalikan ke validasi hasil (Administrator) oleh {$oleh->nama}: {$catatan}", $oleh);

                return;
            }
            $p->load('parameter');
            $labId = (int) $labId;
            if (! $p->labTerlibat()->contains($labId)) {
                throw new WorkflowException('Lab tersebut tidak menguji sampel ini.');
            }
            if ($oleh->role === Role::Penyelia && $oleh->lab_id !== $labId) {
                throw new WorkflowException('Penyelia hanya dapat mengembalikan ke lab bidangnya sendiri.');
            }
            $lab = Lab::query()->findOrFail($labId);
            $baris = PermohonanParameter::query()->where('permohonan_id', $p->id)->where('lab_id', $labId)->get();

            $lama = null;
            if ($jenis === Pengembalian::UJI_ULANG) {
                $lama = $baris->map->only(['id', 'nama', 'hasil', 'memenuhi', 'keterangan', 'diinput_oleh', 'diinput_at', 'lembar_kerja'])->values()->all();
                PermohonanParameter::query()->whereIn('id', $baris->pluck('id'))
                    ->update(['hasil' => null, 'memenuhi' => null, 'diinput_oleh' => null, 'diinput_at' => null, 'lembar_kerja' => null]);
                $this->masukLab($p, $lab)->update(['mulai_uji_at' => now()]); // norma waktu dihitung ulang
            } else {
                TahapLab::query()->where('permohonan_id', $p->id)->where('lab_id', $labId)->update(['selesai_at' => null]);
            }
            Pengembalian::query()->create([
                'permohonan_id' => $p->id, 'lab_id' => $labId, 'jenis' => $jenis, 'catatan' => mb_substr($catatan, 0, 1000),
                'oleh' => $oleh->id, 'dari_status' => $p->status->value, 'data_lama' => $lama, 'created_at' => now(),
            ]);
            Persetujuan::query()->where('permohonan_id', $p->id)->where('jenis', '!=', Persetujuan::PREPARASI)->delete();

            $label = $jenis === Pengembalian::UJI_ULANG ? 'uji ulang sampel' : 'revisi data';
            $this->transisi($p, $p->status, ['status' => Status::DiLab->value],
                "Dikembalikan ke Lab {$lab->nama} untuk {$label} oleh {$oleh->nama}: {$catatan}", $oleh);
        });
    }

    // =====================================================================================
    // Sidik & keaslian LHP
    // =====================================================================================

    /** Sidik seluruh hasil parameter: berubah bila ada nilai yang diubah setelah diperiksa/diparaf. */
    public function sidikHasil(Permohonan $p): string
    {
        $rows = PermohonanParameter::query()->where('permohonan_id', $p->id)->orderBy('id')
            ->get(['id', 'lab_id', 'nama', 'metode', 'persyaratan', 'jumlah', 'hasil', 'memenuhi', 'keterangan'])
            ->map(fn ($r) => [$r->id, $r->lab_id, $r->nama, $r->metode, $r->persyaratan, $r->jumlah, $r->hasil, $r->memenuhi, $r->keterangan])->all();

        return hash('sha256', json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Sidik isi LHP: SHA-256 atas isi kanonik + HMAC dengan APP_KEY.
     * Hash bisa dicocokkan siapa pun; HMAC membuktikan dokumen dibuat oleh server ini
     * sehingga perubahan langsung di database pun terdeteksi di halaman verifikasi.
     *
     * @return array{0:string,1:string}
     */
    public function sidik(Permohonan $p, Lhu $lhu): array
    {
        if ((int) $lhu->versi_sidik === 3) {
            return $this->sidikSistem($p, $lhu);
        }
        if ((int) $lhu->versi_sidik < 2) {
            // Format LHU sebelum revisi 2: satu hasil per lab.
            $hasil = HasilUji::query()->where('permohonan_id', $p->id)->orderBy('lab_id')
                ->get(['lab_id', 'hasil'])->map(fn ($h) => [$h->lab_id, $h->hasil])->all();
            $isi = json_encode([
                'nomor' => $lhu->nomor, 'kode' => $p->kode, 'verifikasi' => $lhu->kode_verifikasi,
                'sampel' => $p->nama_sampel, 'komoditas' => $p->jenis_komoditas, 'jumlah' => $p->jumlah_sampel,
                'tujuan' => $p->tujuan->value, 'status' => $lhu->status_izin->value, 'hasil' => $hasil,
                'validated_at' => $lhu->validated_at?->format('Y-m-d H:i:s'),
            ], JSON_UNESCAPED_UNICODE);
        } else {
            $isi = [
                'v' => 2, 'nomor' => $lhu->nomor, 'kode' => $p->kode, 'kode_sampel' => $p->kode_sampel,
                'verifikasi' => $lhu->kode_verifikasi, 'sampel' => $p->nama_sampel, 'komoditas' => $p->jenis_komoditas,
                'jumlah' => $p->jumlah_sampel, 'tujuan' => $p->tujuan->value, 'status' => $lhu->status_izin->value,
                'hasil' => $this->sidikHasil($p), 'oleh' => $lhu->validated_by,
                'validated_at' => $lhu->validated_at?->format('Y-m-d H:i:s'),
            ];
            if ((int) $lhu->versi_sidik >= 4) {
                // Revisi 3: produk (kode & nama per halaman LHP) dan parameter milik tiap produk ikut disidik.
                $isi['v'] = 4;
                $isi['produk'] = PermohonanProduk::query()->where('permohonan_id', $p->id)->orderBy('urut')->get()
                    ->map(fn ($x) => [$x->id, $x->kode, $x->nama, $x->jumlah,
                        PermohonanParameter::query()->where('produk_id', $x->id)->orderBy('id')->pluck('id')->all()])->all();
            }
            if ((int) $lhu->versi_sidik >= 5) {
                // Penandatangan dipilih saat pengesahan (27 Nov): nama, NIP, dan pelanggan yang dicetak ikut disidik.
                $isi['v'] = 5;
                $isi['penanda'] = [$lhu->penanda_nama, $lhu->penanda_nip, $lhu->jabatan_penanda];
                $isi['pelanggan'] = $p->namaPelanggan();
            }
            if ((int) $lhu->versi_sidik >= 6) {
                // Bagian catatan nomor 1 yang dicoret (3 Des) ikut disidik.
                $isi['v'] = 6;
                $isi['coret'] = $lhu->coret();
            }
            if ((int) $lhu->versi_sidik >= 7) {
                // Catatan validasi yang dicetak di LHP (16 Des) ikut disidik.
                $isi['v'] = 7;
                $isi['catatan'] = $lhu->catatanValidasi();
            }
            $isi = json_encode($isi, JSON_UNESCAPED_UNICODE);
        }
        $hash = hash('sha256', $isi);

        return [$hash, hash_hmac('sha256', $hash, (string) config('app.key'))];
    }

    /**
     * Sidik LHP yang diterbitkan versi sebelumnya (branch "sistem": satu LHP per sampel, tabel sampel & hasil_parameter).
     * Dihitung persis seperti saat diterbitkan agar dokumen lama tetap terverifikasi asli.
     *
     * @return array{0:string,1:string}
     */
    private function sidikSistem(Permohonan $p, Lhu $lhu): array
    {
        $sampel = DB::table('sampel')->where('permohonan_id', $p->id)->orderBy('urut')->get()
            ->map(fn ($s) => [$s->kode, $s->jenis_sampel, DB::table('hasil_parameter')->where('sampel_id', $s->id)->orderBy('urutan')->orderBy('id')->get()
                ->map(fn ($h) => [$h->bidang, $h->nama, json_decode((string) $h->ulangan, true), $h->satuan, $h->persyaratan, $h->metode, $h->keterangan])->all()])->all();
        $raw = DB::table('permohonan')->where('id', $p->id)->first();
        $isi = [
            'nomor' => $lhu->nomor, 'kode' => $p->kode, 'kode_sampel' => $p->kode_sampel, 'verifikasi' => $lhu->kode_verifikasi,
            'pelanggan' => $raw->pelanggan ?? null, 'alamat' => $p->alamat, 'layanan' => $p->jenis_bayar?->value,
            'diterima' => $p->diterima_at?->format('Y-m-d'), 'sampel' => $sampel,
            'ttd' => [$lhu->getAttributes()['ttd_nama'] ?? null, $lhu->getAttributes()['ttd_nip'] ?? null, $lhu->getAttributes()['ttd_jabatan'] ?? null],
            'validated_at' => $lhu->validated_at?->format('Y-m-d H:i:s'),
        ];
        $hash = hash('sha256', json_encode($isi, JSON_UNESCAPED_UNICODE));

        return [$hash, hash_hmac('sha256', $hash, (string) config('app.key'))];
    }

    public function lhuUtuh(Lhu $lhu): bool
    {
        if (! $lhu->hash || ! $lhu->signature) {
            return false;
        }
        [$hash, $sig] = $this->sidik($lhu->permohonan, $lhu);

        return hash_equals($lhu->hash, $hash) && hash_equals($lhu->signature, $sig);
    }

    // =====================================================================================
    // Otorisasi objek & berkas
    // =====================================================================================

    /** Siapa boleh melihat permohonan (otorisasi tingkat objek, dipakai Policy). */
    public function bolehLihat(User $u, Permohonan $p): bool
    {
        if ($u->isStaff()) {
            return true;
        }
        if ($u->role === Role::PenggunaJasa) {
            return $u->sePerusahaanDengan($p->user_id);
        }

        // Penyelia preparasi: sampel yang surat tugasnya sudah terbit.
        if ($u->role === Role::Preparasi) {
            return SuratTugas::query()->where('permohonan_id', $p->id)->exists();
        }

        // Analis & penyelia: hanya sampel yang pernah/sedang diuji di lab-nya.
        return $u->lab_id !== null && TahapLab::query()->where('permohonan_id', $p->id)->where('lab_id', $u->lab_id)->exists();
    }

    /** Deteksi tipe dari magic bytes, bukan dari ekstensi atau MIME kiriman browser. */
    public static function sniff(string $path): ?array
    {
        $h = (string) @file_get_contents($path, false, null, 0, 8);

        return match (true) {
            str_starts_with($h, '%PDF-') => ['application/pdf', 'pdf'],
            $h === "\x89PNG\r\n\x1a\n" => ['image/png', 'png'],
            strlen($h) >= 3 && str_starts_with($h, "\xFF\xD8\xFF") => ['image/jpeg', 'jpg'],
            default => null,
        };
    }

    /** @param UploadedFile[] $files */
    public function simpanBerkas(array $files, Permohonan $p, string $jenis, User $u, ?int $labId = null): void
    {
        foreach ($files as $f) {
            if (! $f instanceof UploadedFile) {
                continue;
            }
            if (! $f->isValid()) {
                throw new WorkflowException('Unggahan berkas gagal. Coba pilih ulang berkasnya.');
            }
            if ($f->getSize() > self::MAX_UPLOAD) {
                throw new WorkflowException('Ukuran berkas maksimal 5 MB.');
            }
            $type = self::sniff($f->getRealPath());
            if (! $type) {
                throw new WorkflowException('Format berkas harus PDF, JPG, atau PNG.');
            }
            $stored = bin2hex(random_bytes(24)).'.'.$type[1];
            $path = self::DIR.'/'.$stored;
            $sha = hash_file('sha256', $f->getRealPath());
            $size = (int) $f->getSize();
            $diDb = (bool) config('sipelab.berkas_di_database');
            if (! $diDb) {
                Storage::disk(self::DISK)->putFileAs(self::DIR, $f, $stored);
                $this->written[] = $path;
            }

            $orig = preg_replace('/[^\pL\pN._\- ()]/u', '_', basename((string) $f->getClientOriginalName())) ?: 'berkas';
            $dok = Dokumen::query()->create([
                'permohonan_id' => $p->id, 'jenis' => $jenis, 'lab_id' => $labId, 'stored_name' => $stored,
                'original_name' => mb_substr($orig, 0, 150), 'mime' => $type[0], 'size' => $size,
                'sha256' => $sha, 'uploaded_by' => $u->id,
            ]);
            if ($diDb) {
                // Hosting tanpa disk permanen (Vercel): isi berkas disimpan di database, ikut transaksi.
                DB::table('dokumen_isi')->insert(['dokumen_id' => $dok->id, 'isi' => base64_encode((string) file_get_contents($f->getRealPath()))]);
            }
        }
    }

    private function isDuplicate(QueryException $e): bool
    {
        $code = (string) ($e->errorInfo[0] ?? '');
        $msg = $e->getMessage();

        return $code === '23000' || $code === '23505' || str_contains($msg, 'Duplicate') || str_contains($msg, 'UNIQUE constraint');
    }
}
