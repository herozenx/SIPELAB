<?php

namespace App\Http\Controllers;

use App\Enums\JenisBayar;
use App\Enums\Role;
use App\Enums\Status;
use App\Enums\Tujuan;
use App\Models\Dokumen;
use App\Models\Lab;
use App\Models\Pengembalian;
use App\Models\Permohonan;
use App\Models\PermohonanProduk;
use App\Models\Persetujuan;
use App\Models\Setting;
use App\Models\SuratTugas;
use App\Models\TandaTangan;
use App\Models\TtdPejabat;
use App\Services\Workflow;
use App\Support\Audit;
use App\Support\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\HeaderUtils;

class PermohonanController extends Controller
{
    public function __construct(private Workflow $wf) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $q = Permohonan::query()->with(['lhu', 'pemohon', 'tahap']);

        if ($u->role === Role::PenggunaJasa) {
            $q->milikPerusahaan($u);
        } elseif ($u->isLab()) {
            $q->whereHas('tahap', fn ($t) => $t->where('lab_id', $u->lab_id));
        } elseif ($u->role === Role::Preparasi) {
            $q->whereHas('suratTugas');
        }
        // Pemetaan 5 kelompok fase agar filter di halaman daftar ringkas dan mudah dipindai.
        $kelompokFase = [
            'awal' => [Status::Diajukan->value, Status::Diterima->value],
            'bayar' => [Status::MenungguBilling->value, Status::MenungguPembayaran->value, Status::MenungguKonfirmasiBayar->value],
            'uji' => [
                Status::SiapUji->value,
                Status::Preparasi->value,
                Status::DiLab->value,
                Status::MenungguParaf->value,
                Status::MenungguPemeriksaan->value,
                Status::MenungguParafAdmin->value,
                Status::MenungguPengesahan->value,
            ],
            'selesai' => [Status::Selesai->value],
            'ditolak' => [Status::Ditolak->value],
        ];

        $fase = (string) $request->query('fase', '');
        $status = Status::tryFrom((string) $request->query('status'));

        if (isset($kelompokFase[$fase])) {
            $q->whereIn('status', $kelompokFase[$fase]);
            $status = null;
        } elseif ($status) {
            $q->where('status', $status->value);
            foreach ($kelompokFase as $kodeFase => $daftarStatus) {
                if (in_array($status->value, $daftarStatus, true)) {
                    $fase = $kodeFase;
                    break;
                }
            }
        } else {
            $fase = '';
        }

        $cari = trim((string) $request->query('cari'));
        if ($cari !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($cari, 0, 60)).'%';
            $q->where(function ($w) use ($like, $u) {
                $w->where('kode', 'like', $like)->orWhere('kode_sampel', 'like', $like)
                    ->orWhere('nama_sampel', 'like', $like)->orWhere('jenis_komoditas', 'like', $like);
                if ($u->isStaff()) {
                    $w->orWhere('pelanggan', 'like', $like)
                        ->orWhereHas('pemohon', fn ($p) => $p->where('instansi', 'like', $like)->orWhere('nama', 'like', $like));
                }
            });
        }

        $perHalaman = (int) $request->query('per_halaman', 10);
        if (! in_array($perHalaman, [10, 20, 50], true)) {
            $perHalaman = 10;
        }

        $urut = (string) $request->query('urut', 'terbaru');
        if (! in_array($urut, ['terbaru', 'terlama'], true)) {
            $urut = 'terbaru';
        }
        $urut === 'terlama' ? $q->oldest('created_at') : $q->latest('created_at');

        return view('permohonan.index', [
            'rows' => $q->paginate($perHalaman)->withQueryString(),
            'status' => $status,
            'fase' => $fase,
            'cari' => $cari,
            'perHalaman' => $perHalaman,
            'urut' => $urut,
            'labs' => $this->wf->labAktif(),
        ]);
    }

    public function create(Request $request)
    {
        Gate::authorize('create', Permohonan::class);

        $u = $request->user();

        return view('permohonan.create', [
            'parameter' => $this->wf->parameterAktif()->groupBy('bidang'),
            'biayaAdmin' => (int) Setting::get('biaya_admin'),
            'pemohon' => $u,
            'pilihanPt' => $u->role === Role::PenggunaJasa ? $u->pilihanPt() : [],
            'maksProduk' => Workflow::MAKS_PRODUK,
            'petugas' => $u->role !== Role::PenggunaJasa,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Permohonan::class);
        if ($request->user()->role !== Role::PenggunaJasa) {
            return $this->storePetugas($request);
        }
        // Bentuk lama (satu produk: nama_sampel + parameter[]) tetap diterima, dijadikan satu produk.
        if (! $request->has('produk') && $request->hasAny(['nama_sampel', 'parameter'])) {
            $request->merge(['produk' => [[
                'nama' => $request->input('nama_sampel'), 'jumlah' => $request->input('jumlah_sampel', 1),
                'komoditas' => $request->input('jenis_komoditas'), 'berat' => $request->input('berat'),
                'parameter' => $request->input('parameter', []), 'jumlah_uji' => $request->input('jumlah', []),
            ]]]);
        }
        $u = $request->user();
        // Satu akun bisa mengajukan atas nama PT yang berbeda (3 Des); bawaan: PT akun itu sendiri.
        $pilihanPt = $u->pilihanPt();
        $idPt = $request->filled('pt') ? $request->input('pt') : $u->id;
        $pt = is_scalar($idPt) ? ($pilihanPt[(int) $idPt] ?? null) : null;
        // Pengujian Eksternal, mis. BKHIT: nama PT di LHP boleh diketik bebas (3 Des).
        $ptLain = trim((string) $request->input('pt_lain', ''));
        $alamatAkun = $pt['alamat'] ?? null;
        $data = $request->validate([
            'jenis_layanan' => ['required', Rule::in(array_map(fn (JenisBayar $j) => $j->value, JenisBayar::pilihanPengguna()))],
            'pt' => ['nullable', Rule::in(array_keys($pilihanPt))],
            'pt_lain' => ['nullable', 'string', 'min:2', 'max:150', Rule::prohibitedIf($request->input('jenis_layanan') !== JenisBayar::Eksternal->value)],
            'produk' => ['required', 'array', 'min:1', 'max:'.Workflow::MAKS_PRODUK],
            'produk.*.komoditas' => ['required', 'string', 'min:2', 'max:80'],
            'produk.*.nama' => ['required', 'string', 'min:2', 'max:120'],
            'produk.*.jumlah' => ['required', 'integer', 'min:1', 'max:500'],
            'produk.*.berat' => ['required', 'string', 'min:1', 'max:30'],
            'produk.*.parameter' => ['required', 'array', 'max:40'],
            'produk.*.parameter.*' => ['integer', 'exists:parameter_uji,id'],
            'produk.*.jumlah_uji' => ['nullable', 'array'],
            'produk.*.jumlah_uji.*' => ['nullable', 'integer', 'min:1', 'max:500'],
            'produk.*.titik_uji' => ['nullable', 'array'],
            'produk.*.titik_uji.*' => [Rule::in(PermohonanProduk::TITIK_UJI)],
            'alamat_lain' => [Rule::requiredIf($ptLain !== ''), 'nullable', 'string', 'min:5', 'max:300'],
            'alamat' => [Rule::requiredIf($alamatAkun === null && $ptLain === ''), 'nullable', 'string', 'min:5', 'max:300'],
            'paraf' => $this->aturanParaf('tanda tangan'),
            'setuju' => ['required', 'array'],
            'setuju.metode' => ['required_with:setuju', 'accepted'],
            'setuju.biaya' => ['required_with:setuju', 'accepted'],
            'setuju.waktu' => ['required_with:setuju', 'accepted'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'dokumen' => ['nullable', 'array', 'max:3'],
            'dokumen.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], $this->pesanParaf('tanda tangan') + [
            'jenis_layanan.required' => 'Pilih tujuan permohonan.',
            'pt.in' => 'Pilih nama PT dari daftar.',
            'alamat_lain.required' => 'Isi alamat PT tersebut; alamat ini dicetak di LHP.',
            'pt_lain.prohibited' => 'Nama PT lain hanya bisa diketik untuk tujuan Pengujian Eksternal.',
            'alamat.required' => 'Isi alamat usaha/instansi; alamat ini dicetak di LHP.',
            'setuju.required' => 'Centang seluruh persetujuan permohonan.',
            'setuju.metode.accepted' => 'Centang persetujuan metode pengujian.',
            'setuju.biaya.accepted' => 'Centang persetujuan biaya pengujian.',
            'setuju.waktu.accepted' => 'Centang persetujuan waktu pengujian.',
            'produk.max' => 'Satu permohonan paling banyak '.Workflow::MAKS_PRODUK.' produk. Ajukan sisanya di permohonan baru.',
            'produk.*.komoditas.required' => 'Isi jenis komoditas produk ini.',
            'produk.*.nama.required' => 'Isi nama/jenis sampel produk ini.',
            'produk.*.berat.required' => 'Isi berat sampel produk ini, mis. 500 g.',
            'produk.*.parameter.required' => 'Pilih minimal satu parameter uji untuk produk ini.',
            'dokumen.max' => 'Dokumen pendukung maksimal 3 berkas.',
            'dokumen.*.max' => 'Ukuran tiap berkas maksimal 5 MB.',
            'dokumen.*.mimes' => 'Format berkas harus PDF, JPG, atau PNG.',
        ], [
            'produk.*.nama' => 'nama sampel', 'produk.*.jumlah' => 'jumlah sampel', 'produk.*.parameter' => 'parameter uji',
            'produk.*.komoditas' => 'jenis komoditas', 'produk.*.berat' => 'berat sampel',
        ]);

        $produk = collect($data['produk'])->values()->map(function ($x) {
            $uji = $x['jumlah_uji'] ?? [];

            return [
                'nama' => trim($x['nama']), 'jumlah' => (int) $x['jumlah'],
                'komoditas' => trim($x['komoditas']), 'berat' => trim($x['berat']),
                'titik_uji' => collect($x['titik_uji'] ?? [])->unique()->sort()->implode(','),
                // Jumlah pengujian diisi per parameter (bawaan 1), tidak mengikuti jumlah sampel.
                'parameter' => collect($x['parameter'])->unique()->mapWithKeys(fn ($id) => [(int) $id => (int) ($uji[$id] ?? 1)])->all(),
            ];
        })->all();
        $jenis = JenisBayar::from($data['jenis_layanan']);
        $isi = [
            'alamat' => trim((string) ($ptLain !== '' ? $data['alamat_lain'] : ($alamatAkun ?? $data['alamat']))),
            'keterangan' => isset($data['keterangan']) ? trim($data['keterangan']) : null,
            'tujuan' => $jenis->tujuan(),
        ];
        if ($ptLain !== '') {
            $isi['pelanggan'] = $ptLain;
        } elseif ($pt && (int) $idPt !== $u->id) {
            $isi['pelanggan'] = $pt['nama'];
        }

        $p = $this->wf->ajukan($u, $isi, $produk, $request->file('dokumen', []), $jenis, (string) $request->input('paraf'));
        Audit::log('AJUKAN_PERMOHONAN', 'permohonan', $p->id);

        return redirect()->route('permohonan.show', $p)->with('success', "Permohonan {$p->kodeTampil()} terkirim. Bawa sampel fisik ke loket penerimaan Balai untuk diverifikasi.");
    }

    /**
     * Petugas (Admin Lab/Operator) memasukkan permohonan surveilen, monitoring, uji profisiensi,
     * atau pengujian eksternal atas nama pelanggan (Pak Eka 25 Nov). Alur berikutnya sama: verifikasi,
     * registrasi, surat tugas; tagihan dibayar di belakang.
     */
    private function storePetugas(Request $request)
    {
        $data = $request->validate([
            'jenis_layanan' => ['required', Rule::in(array_map(fn (JenisBayar $j) => $j->value, JenisBayar::pilihanPetugas()))],
            'pelanggan' => ['required', 'string', 'min:2', 'max:150'],
            'alamat' => ['required', 'string', 'min:5', 'max:300'],
            'pelanggan_telepon' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
            'produk' => ['required', 'array', 'min:1', 'max:'.Workflow::MAKS_PRODUK],
            'produk.*.komoditas' => ['required', 'string', 'min:2', 'max:80'],
            'produk.*.nama' => ['required', 'string', 'min:2', 'max:120'],
            'produk.*.jumlah' => ['required', 'integer', 'min:1', 'max:500'],
            'produk.*.berat' => ['required', 'string', 'min:1', 'max:30'],
            'produk.*.parameter' => ['required', 'array', 'max:40'],
            'produk.*.parameter.*' => ['integer', 'exists:parameter_uji,id'],
            'produk.*.jumlah_uji' => ['nullable', 'array'],
            'produk.*.jumlah_uji.*' => ['nullable', 'integer', 'min:1', 'max:500'],
            'produk.*.titik_uji' => ['nullable', 'array'],
            'produk.*.titik_uji.*' => [Rule::in(PermohonanProduk::TITIK_UJI)],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'dokumen' => ['nullable', 'array', 'max:3'],
            'dokumen.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'jenis_layanan.required' => 'Pilih jenis layanan: Surveilen, Monitoring, Uji Profisiensi, atau Pengujian Eksternal.',
            'pelanggan.required' => 'Isi nama pelanggan (UPI/perusahaan/instansi); nama ini dicetak di LHP.',
            'alamat.required' => 'Isi alamat pelanggan; alamat ini dicetak di LHP.',
            'pelanggan_telepon.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
            'produk.max' => 'Satu permohonan paling banyak '.Workflow::MAKS_PRODUK.' produk. Masukkan sisanya di permohonan baru.',
            'produk.*.komoditas.required' => 'Isi jenis komoditas produk ini.',
            'produk.*.nama.required' => 'Isi nama/jenis sampel produk ini.',
            'produk.*.berat.required' => 'Isi berat sampel produk ini, mis. 500 g.',
            'produk.*.parameter.required' => 'Pilih minimal satu parameter uji untuk produk ini.',
            'dokumen.max' => 'Dokumen pendukung maksimal 3 berkas.',
            'dokumen.*.max' => 'Ukuran tiap berkas maksimal 5 MB.',
            'dokumen.*.mimes' => 'Format berkas harus PDF, JPG, atau PNG.',
        ], [
            'produk.*.nama' => 'nama sampel', 'produk.*.jumlah' => 'jumlah sampel', 'produk.*.parameter' => 'parameter uji',
            'produk.*.komoditas' => 'jenis komoditas', 'produk.*.berat' => 'berat sampel',
        ]);

        $produk = collect($data['produk'])->values()->map(function ($x) {
            $uji = $x['jumlah_uji'] ?? [];

            return [
                'nama' => trim($x['nama']), 'jumlah' => (int) $x['jumlah'],
                'komoditas' => trim($x['komoditas']), 'berat' => trim($x['berat']),
                'titik_uji' => collect($x['titik_uji'] ?? [])->unique()->sort()->implode(','),
                'parameter' => collect($x['parameter'])->unique()->mapWithKeys(fn ($id) => [(int) $id => (int) ($uji[$id] ?? 1)])->all(),
            ];
        })->all();
        $jenis = JenisBayar::from($data['jenis_layanan']);
        $tel = trim((string) ($data['pelanggan_telepon'] ?? ''));
        $isi = [
            'pelanggan' => trim($data['pelanggan']),
            'pelanggan_telepon' => $tel !== '' ? $tel : null,
            'alamat' => trim($data['alamat']),
            'keterangan' => isset($data['keterangan']) ? trim($data['keterangan']) : null,
            'tujuan' => $jenis->tujuan(),
            'pemohon_setuju_at' => null, // dimasukkan petugas: tidak ada persetujuan pemohon di form ini
        ];

        $p = $this->wf->ajukan($request->user(), $isi, $produk, $request->file('dokumen', []), $jenis);
        Audit::log('INPUT_PERMOHONAN_PETUGAS', 'permohonan', $p->id);

        return redirect()->route('permohonan.show', $p)->with('success', "Permohonan {$jenis->label()} {$p->kodeTampil()} untuk {$p->pelanggan} tersimpan. Lanjutkan dengan verifikasi dan registrasi sampel.");
    }

    public function show(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        $u = $request->user();
        $p = $permohonan->load([
            'lhu.validator', 'produk', 'parameter.lab', 'parameter.penginput', 'parameter.produk', 'parameter.analis', 'dokumen', 'riwayat.user', 'pemohon', 'penerima',
            'pengecekData', 'tahap.lab', 'tahap.operator', 'suratTugas.lab', 'suratTugas.penyelia', 'persetujuan.user', 'persetujuan.lab',
            'pengembalian.lab', 'pengembalian.pengirim',
        ]);

        $parameter = $p->parameter;
        $dokumen = $p->dokumen;
        $riwayat = $p->riwayat;
        $tahap = $p->tahap->sortBy(fn ($t) => $t->lab->urutan)->values();
        $pengembalian = $p->pengembalian;

        if ($u->role === Role::PenggunaJasa) {
            // LHP rahasia: pengguna jasa hanya melihat status; tahapan & hasil internal lab disembunyikan.
            $dokumen = $dokumen->whereIn('jenis', [Dokumen::PENDUKUNG, Dokumen::BUKTI_BAYAR, Dokumen::BILLING]);
            $riwayat = $riwayat
                ->reject(fn ($r) => $r->status === Status::DiLab || $r->status->tahapLhp()
                    || preg_match('/^(Surat tugas|Pengujian Lab|Sampel ditangani|Dikembalikan)/u', (string) $r->keterangan))
                ->map(function ($r) {
                    $r->keterangan = preg_replace('/\.?\s*(?:Dibayar di belakang|Tanpa pembayaran); siap dibuatkan surat tugas\./u', '. Sampel segera diproses di laboratorium.', (string) $r->keterangan);
                    $r->keterangan = str_replace(' (dibayar di belakang)', '', (string) $r->keterangan);
                    $r->keterangan = preg_replace('/\.?\s*Sampel siap dibuatkan surat tugas pengujian/u', '. Sampel segera diproses di laboratorium', (string) $r->keterangan);

                    return $r;
                });
            $tahap = collect();
            $pengembalian = collect();
        } elseif ($u->isLab()) {
            // Uji independen: hanya parameter lab sendiri, tanpa identitas klien dan tagihan.
            $parameter = $parameter->where('lab_id', $u->lab_id)->values();
            $dokumen = $dokumen->filter(fn ($d) => $d->jenis === Dokumen::PENDUKUNG || ($d->jenis === Dokumen::LAMPIRAN_LAB && $d->lab_id === $u->lab_id));
            $riwayat = $riwayat->filter(fn ($r) => $r->status === Status::DiLab || $r->status->tahapLhp());
            $tahap = $tahap->where('lab_id', $u->lab_id)->values();
            $pengembalian = $pengembalian->where('lab_id', $u->lab_id)->values();
        } elseif ($u->role === Role::Preparasi) {
            // Seperti petugas lab: tanpa identitas klien dan tagihan.
            $dokumen = $dokumen->where('jenis', Dokumen::PENDUKUNG);
            $riwayat = $riwayat->filter(fn ($r) => in_array($r->status, [Status::Preparasi, Status::DiLab], true) || $r->status->tahapLhp());
        }

        $tahapSaya = $u->isLab() ? $this->wf->tahapTerbuka($p, $u->lab_id) : null;
        $penyeliaPerLab = $p->status === Status::SiapUji
            ? Lab::query()->whereIn('id', $p->labTerlibat())->orderBy('urutan')->with('penyelia')->get()
            : collect();

        return view('permohonan.show', [
            'p' => $p, 'u' => $u, 'labs' => $this->wf->labAktif(),
            'parameter' => $parameter, 'dokumen' => $dokumen->values(), 'riwayat' => $riwayat->values(),
            'tahap' => $tahap, 'tahapSaya' => $tahapSaya, 'pengembalian' => $pengembalian,
            'penyeliaPerLab' => $penyeliaPerLab,
            'pilihanPenanda' => $p->status === Status::SiapUji ? \App\Models\SuratTugas::pilihanPenanda() : [],
            'analisLab' => $tahapSaya && $u->role === Role::Penyelia
                ? \App\Models\User::pilihanAnalis($u->lab_id)->get(['id', 'nama'])
                : collect(),
            'panelisStandar' => $tahapSaya && $u->role === Role::Penyelia && $parameter->contains->organoleptik()
                ? \App\Models\User::pilihanPanelis()->get(['id', 'nama'])
                : collect(),
            'sudahMenangani' => $tahapSaya && $tahapSaya->operator->contains('id', $u->id),
            'perkiraanTagihan' => $p->tagihan ?? $this->wf->tagihan($p),
        ]);
    }

    /** Admin Lab: cek isian pengguna jasa dan betulkan salah ketik (Zoom 16 Des). */
    public function cekData(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('cekData', $permohonan);
        $data = $request->validate([
            'pelanggan' => ['required', 'string', 'min:2', 'max:150'],
            'alamat' => ['required', 'string', 'min:5', 'max:300'],
            'kontak_nama' => [Rule::requiredIf(! $permohonan->diinputPetugas()), 'nullable', 'string', 'min:2', 'max:100'],
            'pelanggan_telepon' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]*$/'],
            'keterangan' => ['nullable', 'string', 'max:1000'],
            'produk' => ['nullable', 'array'],
            'produk.*.nama' => ['required', 'string', 'min:2', 'max:120'],
            'produk.*.komoditas' => ['required', 'string', 'min:2', 'max:80'],
            'produk.*.jumlah' => ['required', 'integer', 'min:1', 'max:500'],
            'produk.*.berat' => ['required', 'string', 'max:30'],
            'ke_akun' => ['nullable', 'boolean'],
        ], [
            'pelanggan_telepon.regex' => 'Nomor telepon hanya boleh berisi angka, spasi, +, -, dan tanda kurung.',
        ], [
            'pelanggan' => 'nama pelanggan', 'kontak_nama' => 'personel yang dihubungi', 'pelanggan_telepon' => 'telepon', 'keterangan' => 'catatan tambahan',
            'produk.*.nama' => 'nama sampel', 'produk.*.komoditas' => 'jenis komoditas', 'produk.*.jumlah' => 'jumlah sampel', 'produk.*.berat' => 'berat sampel',
        ]);
        $berubah = $this->wf->cekData($permohonan, $request->user(), $data, $data['produk'] ?? [], $request->boolean('ke_akun'));
        Audit::log('CEK_DATA_PERMOHONAN', 'permohonan', $permohonan->id, ['berubah' => $berubah, 'ke_akun' => $request->boolean('ke_akun')]);

        return back()->with('success', $berubah ? 'Data dicek dan diperbaiki: '.implode(', ', $berubah).'.' : 'Data dicek, tidak ada yang diubah.');
    }

    /** Administrator: verifikasi berkas & data permohonan (diterima / ditolak dengan alasan). */
    public function verifikasi(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('verifikasi', $permohonan);
        // Bentuk lama (keputusan valid/tolak, tanpa ceklis) tetap diterima.
        if (! $request->has('kesimpulan') && $request->has('keputusan')) {
            $request->merge(['kesimpulan' => $request->input('keputusan') === 'tolak' ? 'tidak' : 'dapat',
                'kaji' => $request->input('kaji', ['personel' => 1, 'bahan' => 1, 'alat' => 1])]);
        }
        // Form: dapat dilayani -> lab internal dan/atau eksternal (16 Des: boleh keduanya); ada eksternal = kesimpulan 'eksternal'.
        if ($request->has('lab_uji')) {
            $request->merge(['lab_uji' => array_values(array_unique(array_filter((array) $request->input('lab_uji'), 'is_string')))]);
        }
        $request->validate([
            'lab_uji' => [Rule::requiredIf($request->boolean('pilih_lab') && $request->input('kesimpulan') === 'dapat'), 'array'],
            'lab_uji.*' => [Rule::in(['internal', 'eksternal'])],
        ], ['lab_uji.required' => 'Centang lab internal, lab eksternal, atau keduanya.', 'lab_uji.*.in' => 'Pilih lab internal atau lab eksternal.']);
        $labUji = (array) $request->input('lab_uji', []);
        if ($request->input('kesimpulan') === 'dapat' && in_array('eksternal', $labUji, true)) {
            $request->merge(['kesimpulan' => 'eksternal']);
        }
        $data = $request->validate([
            'kesimpulan' => ['required', Rule::in(array_keys(Workflow::KESIMPULAN))],
            'kaji' => ['exclude_if:kesimpulan,tidak', 'required', 'array'],
            'kaji.personel' => ['exclude_if:kesimpulan,tidak', 'accepted'],
            'kaji.bahan' => ['exclude_if:kesimpulan,tidak', 'accepted'],
            'kaji.alat' => ['exclude_if:kesimpulan,tidak', 'accepted'],
            'catatan_eksternal' => ['exclude_unless:kesimpulan,eksternal', 'required', 'string', 'min:5', 'max:500'],
        ], [
            'kesimpulan.required' => 'Pilih kesimpulan kaji ulang permintaan.',
            'kaji.required' => 'Lengkapi kaji ulang permintaan: personel, bahan uji, dan alat uji.',
            'kaji.*.accepted' => 'Lengkapi kaji ulang permintaan: personel, bahan uji, dan alat uji harus siap.',
            'catatan_eksternal.required' => 'Tulis alasan diuji di lab eksternal.',
            'catatan_eksternal.min' => 'Alasan diuji di lab eksternal minimal 5 karakter.',
        ]);

        if ($data['kesimpulan'] !== 'tidak') {
            $this->wf->verifikasi($permohonan, $request->user(), $data['kesimpulan'], isset($data['catatan_eksternal']) ? trim($data['catatan_eksternal']) : null, $labUji);
            Audit::log('VERIFIKASI_DITERIMA', 'permohonan', $permohonan->id, ['kesimpulan' => $data['kesimpulan']]);

            return back()->with('success', 'Permohonan diterima. Sampel menunggu registrasi oleh Operator/Admin Laboratorium.');
        }

        $data = $request->validate(['alasan' => ['required', 'string', 'min:5', 'max:500']], [], ['alasan' => 'alasan penolakan']);
        $this->wf->tolak($permohonan, trim($data['alasan']), $request->user());
        Audit::log('VERIFIKASI_TOLAK', 'permohonan', $permohonan->id);

        return back()->with('success', 'Permohonan ditolak dan alasannya dikirim ke pengguna jasa.');
    }

    /** Operator/Admin Lab: terima sampel fisik, kaji ulang, tetapkan jenis layanan, registrasi. */
    public function registrasi(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('registrasi', $permohonan);
        $data = $request->validate([
            'jenis_bayar' => ['required', Rule::in(array_map(fn (JenisBayar $j) => $j->value, JenisBayar::pilihan()))],
            'bentuk' => ['nullable', 'string', 'max:20'],
            'kemasan' => ['nullable', 'string', 'max:20'],
            'suhu' => ['nullable', 'string', 'max:10'],
            'berat' => ['nullable', 'string', 'max:20'],
            'penerima_nama' => ['required', 'string', 'min:2', 'max:150'],
            'paraf' => $this->aturanParaf('tanda tangan petugas penerima'),
        ], $this->pesanParaf('tanda tangan petugas penerima') + [
            'jenis_bayar.required' => 'Tetapkan tujuan permohonan (jenis layanan).',
            'penerima_nama.required' => 'Isi nama Petugas Penerima Contoh Uji.',
        ]);
        $jenis = JenisBayar::from($data['jenis_bayar']);
        $kode = $this->wf->registrasi($permohonan, $request->user(), $jenis, collect($data)->only(['bentuk', 'kemasan', 'suhu', 'berat', 'penerima_nama'])->all(), $data['paraf']);
        Audit::log('REGISTRASI_SAMPEL', 'permohonan', $permohonan->id, ['kode' => $kode, 'jenis_bayar' => $jenis->value]);

        return back()->with('success', "Sampel {$kode} diregistrasi. "
            .($jenis->bayarDiAwal() ? 'Menunggu Operator Bendahara menerbitkan billing SIMPONI.' : 'Sampel siap dibuatkan surat tugas oleh Admin Laboratorium.'));
    }

    /** Operator Bendahara: unggah PDF billing SIMPONI. Datanya dibaca otomatis (Zoom 3 Des). */
    public function billing(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('billing', $permohonan);
        $data = $request->validate([
            'berkas_billing' => ['required', 'file', 'max:5120', 'mimes:pdf'],
        ], [
            'berkas_billing.required' => 'Unggah PDF billing dari SIMPONI.',
            'berkas_billing.mimes' => 'Berkas billing harus PDF yang diunduh dari SIMPONI.',
            'berkas_billing.max' => 'Ukuran berkas maksimal 5 MB.',
        ]);

        $billing = $this->wf->terbitkanBilling($permohonan, $data['berkas_billing'], $request->user());
        Audit::log('TERBIT_BILLING', 'permohonan', $permohonan->id, ['kode_billing' => $billing['kode'], 'tagihan' => $billing['total']]);

        return back()->with('success', 'Billing SIMPONI '.$billing['kode'].($billing['nama'] !== '' ? ' atas nama '.$billing['nama'] : '')
            .', total setoran '.rupiah($billing['total']).' tersimpan.');
    }

    /** Pengguna jasa: unggah bukti pembayaran (tanpa mengetik NTPN). */
    public function bayar(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('bayar', $permohonan);
        $data = $request->validate([
            'bukti' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ], [
            'bukti.required' => 'Lampirkan bukti setor SIMPONI (PDF/JPG/PNG).',
            'bukti.max' => 'Ukuran bukti maksimal 5 MB.',
            'bukti.mimes' => 'Format bukti harus PDF, JPG, atau PNG.',
        ]);

        $this->wf->bayar($permohonan, $data['bukti'], $request->user());
        Audit::log('UPLOAD_BUKTI_BAYAR', 'permohonan', $permohonan->id);

        return back()->with('success', 'Bukti pembayaran terkirim. Operator Bendahara akan mengecek dana masuk di SIMPONI.');
    }

    /** Operator Bendahara: Lunas atau Bukti tidak valid (Zoom 3 Des, tanpa bank/NTB/NTPN). */
    public function konfirmasiBayar(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('billing', $permohonan);
        $data = $request->validate([
            'keputusan' => ['required', Rule::in(['terima', 'tolak'])],
            'catatan' => ['nullable', 'required_if:keputusan,tolak', 'string', 'max:500'],
        ], [
            'catatan.required_if' => 'Tulis alasan bukti pembayaran ditolak supaya pengguna jasa bisa memperbaikinya.',
        ]);

        if ($data['keputusan'] === 'terima') {
            $ke = $this->wf->terimaPembayaran($permohonan, $request->user());
            Audit::log('BAYAR_DITERIMA', 'permohonan', $permohonan->id);

            return back()->with('success', $ke === Status::Selesai
                ? 'Pelunasan dikonfirmasi. LHP selesai dan dapat dicetak untuk diserahkan ke pengguna jasa.'
                : 'Pembayaran dikonfirmasi. Sampel siap dibuatkan surat tugas oleh Admin Laboratorium.');
        }

        $this->wf->tolakPembayaran($permohonan, trim((string) $data['catatan']), $request->user());
        Audit::log('BAYAR_DITOLAK', 'permohonan', $permohonan->id);

        return back()->with('success', 'Bukti pembayaran ditolak. Pengguna jasa diminta mengunggah ulang.');
    }

    /** Admin Laboratorium: terbitkan surat tugas pengujian ke penyelia setiap bidang yang terlibat. */
    public function suratTugas(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('suratTugas', $permohonan);
        $data = $request->validate([
            'penyelia' => ['nullable', 'array'], 'penyelia.*' => ['nullable', 'integer'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'penanda' => ['nullable', 'string', 'max:20'],
        ]);
        $pilihan = \App\Models\SuratTugas::pilihanPenanda();
        $penanda = $pilihan[$data['penanda'] ?? ''] ?? null;
        if ($pilihan && ! $penanda) {
            return back()->withErrors(['penanda' => 'Pilih penanda tangan surat tugas.'])->withInput();
        }
        $surat = $this->wf->buatSuratTugas($permohonan, $request->user(), array_filter($data['penyelia'] ?? []), $data['catatan'] ?? null, $penanda);
        Audit::log('SURAT_TUGAS', 'permohonan', $permohonan->id, ['nomor' => $surat->first()?->nomor]);

        return back()->with('success', 'Surat tugas '.$surat->first()?->nomor.' diterbitkan untuk '.$surat->count().' bidang. Sampel menuju preparasi.');
    }

    /** Penyelia preparasi menyatakan sampel selesai disiapkan; sampel diteruskan ke penyelia tiap lab (Zoom 3 Des). */
    public function preparasi(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('preparasi', $permohonan);
        $data = $request->validate([
            'petugas_preparasi' => ['required', 'string', 'max:150'],
            'paraf' => $this->aturanParaf('tanda tangan petugas preparasi'),
            'organ' => ['nullable', 'array'],
            'organ.*.otot' => ['nullable', 'boolean'],
            'organ.*.utuh' => ['nullable', 'boolean'],
            'organ.*.lain' => ['nullable', 'string', 'max:60'],
        ], $this->pesanParaf('tanda tangan petugas preparasi') + [
            'petugas_preparasi.required' => 'Isi nama Petugas Preparasi.',
            'organ.*.lain.max' => 'Target organ paling banyak 60 karakter.',
        ]);
        $this->wf->selesaiPreparasi($permohonan, $request->user(), $data['petugas_preparasi'], $data['organ'] ?? [], $data['paraf']);
        Audit::log('SELESAI_PREPARASI', 'permohonan', $permohonan->id);

        return back()->with('success', 'Preparasi selesai. Sampel diteruskan ke penyelia tiap lab.');
    }

    public function simpanPreparasi(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('preparasi', $permohonan);
        $aturanTtd = $this->aturanParaf('tanda tangan petugas preparasi');
        $aturanTtd[0] = 'nullable';
        $data = $request->validate([
            'petugas_preparasi' => ['nullable', 'string', 'max:150'],
            'paraf' => $aturanTtd,
            'organ' => ['nullable', 'array'],
            'organ.*.otot' => ['nullable', 'boolean'],
            'organ.*.utuh' => ['nullable', 'boolean'],
            'organ.*.lain' => ['nullable', 'string', 'max:60'],
        ]);
        $this->wf->simpanPreparasi($permohonan, $data['petugas_preparasi'] ?? null, $data['organ'] ?? [], $data['paraf'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** Surat tugas pengujian (PDF, template FL/OK/SUB II/8.5.3.d), dibuat otomatis dari parameter yang diminta. */
    public function cetakSuratTugas(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        abort_unless(Gate::allows('cetakSuratTugas', $permohonan), 404);
        $surat = $permohonan->suratTugas()->with(['lab', 'penyelia'])->get()->sortBy(fn ($s) => $s->lab->urutan)->values();
        abort_if($surat->isEmpty(), 404);

        if ($surat->first()->penanda_nama) {
            $penandaTangan = ['nama' => $surat->first()->penanda_nama, 'nip' => (string) $surat->first()->penanda_nip];
        } else {
            // Surat tugas lama, sebelum penanda tangan bisa dipilih.
            $pj = \App\Models\User::query()->where('role', Role::PenanggungJawab->value)->where('aktif', true)->orderBy('id')->first();
            $penandaTangan = [
                'nama' => Setting::get('nama_kepala_lab') ?: (string) $pj?->nama,
                'nip' => Setting::get('nip_kepala_lab') ?: (string) $pj?->nip,
            ];
        }

        return Pdf::respons('pdf.surat-tugas', [
            'p' => $permohonan->load('produk'), 'surat' => $surat, 'parameter' => $permohonan->parameter()->get(),
            'labs' => \App\Models\Lab::query()->aktif()->get()->merge($surat->pluck('lab'))->unique('id')->sortBy('urutan')->values(),
            'penandaTangan' => $penandaTangan + ['ttd' => TtdPejabat::gambar($penandaTangan['nama'])],
        ], 'Surat Tugas '.str_replace('/', '-', $permohonan->kodeTampil()).'.pdf', $request->boolean('unduh'));
    }

    /** Analis/Penyelia: simpan hasil parameter lab sendiri; "selesai" menutup pengujian lab itu. */
    public function inputHasil(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        if (Gate::denies('inputHasil', $permohonan)) {
            return back()->with('error', 'Sampel ini tidak ada di antrean lab Anda.');
        }
        $data = $request->validate([
            'aksi' => ['required', Rule::in(['simpan', 'selesai'])],
        ] + $this->aturanHasil());

        $selesai = $data['aksi'] === 'selesai';
        // Tanpa lampiran: dihapus karena data rahasia (Zoom 3 Des).
        $semua = $this->wf->simpanHasil($permohonan, $request->user(), $data['hasil'] ?? [], [], $selesai, $data['lk'] ?? []);
        Audit::log($selesai ? 'HASIL_SELESAI' : 'HASIL_SIMPAN', 'permohonan', $permohonan->id);
        $kode = $permohonan->kodeTampil();

        if (! $selesai) {
            return back()->with('success', "Hasil sementara {$kode} disimpan.");
        }

        return redirect()->route('dashboard')->with('success', $semua
            ? "Pengujian {$kode} selesai di semua lab. Menunggu paraf penyelia."
            : "Pengujian lab Anda untuk {$kode} selesai. Menunggu lab lain.");
    }

    public function simpanHasil(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        Gate::authorize('inputHasil', $permohonan);
        $data = $request->validate($this->aturanHasil());
        $this->wf->simpanHasil($permohonan, $request->user(), $data['hasil'] ?? [], [], false, $data['lk'] ?? []);
        Audit::log('HASIL_SIMPAN', 'permohonan', $permohonan->id);

        return response()->json(['ok' => true, 'v' => $this->sidikVersi($permohonan->fresh())]);
    }

    private function aturanHasil(): array
    {
        return [
            'hasil' => ['nullable', 'array'],
            'hasil.*.hasil' => ['nullable', 'string', 'max:150'],
            'hasil.*.memenuhi' => ['nullable', Rule::in(['0', '1'])],
            'hasil.*.keterangan' => ['nullable', 'string', 'max:300'],
            'lk' => ['nullable', 'array'],
        ];
    }

    private function sidikVersi(Permohonan $p): string
    {
        return hash('xxh128', $p->status->value.'|'.$p->updated_at);
    }

    /** Analis menyatakan ikut menangani sampel di lab-nya. */
    public function tangani(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        if (Gate::denies('inputHasil', $permohonan)) {
            return back()->with('error', 'Sampel ini tidak ada di antrean lab Anda.');
        }
        $this->wf->tangani($permohonan, $request->user());
        Audit::log('TANGANI_SAMPEL', 'permohonan', $permohonan->id);

        return back()->with('success', "Anda tercatat menangani {$permohonan->kodeTampil()}.");
    }

    /** Penyelia: tugaskan analis untuk tiap parameter lab-nya (disposisi). */
    public function disposisi(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        if ($request->user()->role !== Role::Penyelia || Gate::denies('inputHasil', $permohonan)) {
            return back()->with('error', 'Hanya penyelia lab yang sedang menguji sampel ini yang dapat membuat disposisi.');
        }
        $labId = (int) $request->user()->lab_id;
        $penyelia = TtdPejabat::pilihanPenyelia($permohonan, $labId)->keyBy('id');
        $data = $request->validate([
            'penanda' => ['required', 'integer', Rule::in($penyelia->keys())],
            'analis' => ['required_without:panelis', 'array'], 'analis.*' => ['nullable', 'integer'],
            'panelis' => ['nullable', 'array'], 'panelis.*' => ['array', 'max:50'], 'panelis.*.*' => ['integer'],
            'paraf' => array_replace($this->aturanParaf('tanda tangan'), [0 => 'nullable']),
            'gambar' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
        ], $this->pesanParaf('tanda tangan') + ['penanda.*' => 'Pilih penyelia dari daftar.', 'gambar.*' => 'Unggah gambar PNG atau JPG, maksimal 1 MB.', 'analis.required_without' => $permohonan->parameter()->where('lab_id', $request->user()->lab_id)->get()->contains->organoleptik()
            ? 'Pilih '.\App\Support\Organoleptik::JUMLAH_PANELIS.' panelis organoleptik.' : 'Pilih analis untuk minimal satu parameter.']);
        $n = $this->wf->disposisi($permohonan, $request->user(), $data['analis'] ?? [], $data['panelis'] ?? []);
        // Digambar atau diunggah sekali, tersimpan untuk penyelia ini dan ikut otomatis di sampel lain.
        $f = $request->file('gambar');
        $lama = TtdPejabat::penandaDisposisi([$permohonan->id], $labId);
        $pemilik = $penyelia->get((int) $data['penanda']);
        $ganti = $pemilik->id !== $lama?->id;
        TtdPejabat::pilihPenanda($permohonan, $labId, $pemilik);
        $ttd = $f ? 'data:'.$f->getMimeType().';base64,'.base64_encode((string) $f->get()) : (string) ($data['paraf'] ?? '');
        if ($ttd !== '') {
            TtdPejabat::query()->updateOrCreate(['nama' => $pemilik->nama], ['gambar' => $ttd]);
        }
        Audit::log('DISPOSISI_ANALIS', 'permohonan', $permohonan->id, ['analis' => $data['analis'] ?? [], 'panelis' => $data['panelis'] ?? [], 'penanda' => $pemilik->nama, 'tanda_tangan_baru' => $ttd !== '']);

        return back()->with('success', $n > 0 || $ttd !== '' || $ganti ? 'Disposisi disimpan.' : 'Tidak ada perubahan disposisi.');
    }

    /**
     * Lembar Disposisi harian (FL/OK/SUB II/8.5.2.a): semua sampel yang masuk lab pada tanggal itu,
     * per produk, dengan analis per bidang dan jumlah uji per parameter.
     */
    public function lembarDisposisi(Request $request)
    {
        $u = $request->user();
        $tanggal = \Illuminate\Support\Carbon::parse($request->query('tanggal', now()->format('Y-m-d')), config('app.timezone'))->startOfDay();
        $q = Permohonan::query()->whereNotNull('diterima_at')
            ->whereBetween('masuk_lab_at', [$tanggal->copy(), $tanggal->copy()->endOfDay()])
            ->with(['produk', 'parameter.analis', 'parameter.lab', 'tahap.operator', 'suratTugas.penyelia']);
        if ($u->isLab()) {
            $q->whereHas('tahap', fn ($t) => $t->where('lab_id', $u->lab_id));
        }
        $rows = $q->get()->sortBy(fn ($p) => [preg_match('#\.(\d+)$#', (string) $p->kode_sampel, $m) ? (int) $m[1] : 0, $p->id])->values();
        $labs = Lab::query()->aktif()->orderBy('urutan')->with('penyelia')->get();
        $kodeParam = $rows->flatMap(fn ($p) => $p->parameter)->sortBy(fn ($x) => [$x->lab?->urutan, $x->parameter_id])
            ->map(fn ($x) => $x->nama)->unique()->values(); // Zoom 3 Des: ditulis lengkap (Formalin, bukan F)
        // Zoom 10 Des: nama di surat dari isian, bukan akun yang login. Petugas Preparasi = isian saat preparasi selesai;
        // data lama tanpa isian memakai akun yang menyelesaikan preparasi. Mengetahui = Penanggung Jawab Lab (Bu Dyah).
        $akunPreparasi = Persetujuan::query()->where('jenis', Persetujuan::PREPARASI)
            ->whereIn('permohonan_id', $rows->whereNull('petugas_preparasi')->pluck('id'))->with('user')->get()->pluck('user.nama');
        $petugasPreparasi = $rows->pluck('petugas_preparasi')->merge($akunPreparasi)->filter()->unique()->join(', ');
        // Penyelia tiap lab = penyelia yang dipilih di Surat Tugas sampel-sampel itu.
        $penyelia = $labs->mapWithKeys(fn ($lab) => [$lab->id => $rows->flatMap(fn ($p) => $p->suratTugas->where('lab_id', $lab->id))
            ->map(fn ($s) => $s->penyelia?->nama)->filter()->unique()->join(', ')]);
        // Penyelia yang dipilih di form disposisi menggantikan nama dari Surat Tugas; tanda tangannya ikut otomatis.
        $dipilih = $labs->mapWithKeys(fn ($lab) => [$lab->id => TtdPejabat::penandaDisposisi($rows->pluck('id'), $lab->id)])->filter();
        $penyelia = $penyelia->map(fn ($nama, $labId) => $dipilih->get($labId)?->nama ?? $nama);
        // Hanya lab yang ada sampelnya, seperti contoh Balai; lebih dari satu penyelia di satu lab ditandatangani manual.
        $ttdPenyelia = $rows->flatMap(fn ($p) => $p->suratTugas)->map(fn ($s) => $s->penyelia)->concat($dipilih->values())->filter()->unique('id')
            ->mapWithKeys(fn ($x) => [$x->nama => TtdPejabat::penyelia($x)])->filter();
        $mengetahui = SuratTugas::pilihanPenanda()['s1']['nama'] ?? '';
        Audit::log('CETAK_DISPOSISI', 'permohonan', null, ['tanggal' => $tanggal->format('Y-m-d')]);

        return Pdf::respons('pdf.disposisi', [
            'tanggal' => $tanggal, 'rows' => $rows, 'labs' => $labs, 'kodeParam' => $kodeParam,
            'petugasPreparasi' => $petugasPreparasi,
            // Petugas yang sama untuk semua sampel hari itu: tanda tangan terakhirnya; lebih dari satu petugas: ditandatangani manual.
            'ttdPreparasi' => $rows->pluck('petugas_preparasi')->filter()->unique()->count() === 1
                ? TandaTangan::query()->where('jenis', TandaTangan::PREPARASI)->whereIn('permohonan_id', $rows->pluck('id'))->latest('id')->value('gambar') : null,
            'mengetahui' => $mengetahui, 'ttdMengetahui' => TtdPejabat::gambar($mengetahui), 'penyelia' => $penyelia,
            'ttdPenyelia' => $ttdPenyelia,
        ], 'Lembar Disposisi '.$tanggal->format('Y-m-d').'.pdf', $request->boolean('unduh'), 'landscape');
    }

    /** Agenda Pemeriksaan mikrobiologi (L/OK/SUB II/8.6c) satu metode untuk satu bulan masuk lab, sesuai formulir Balai. */
    public function agendaMikro(Request $request)
    {
        $u = $request->user();
        $def = \App\Support\AgendaMikro::jenis((string) $request->query('jenis'));
        abort_unless($def, 404);
        $ym = (string) $request->query('bulan');
        $ym = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $ym) ? $ym : now()->format('Y-m');
        $bulan = \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i:s', $ym.'-01 00:00:00', config('app.timezone'));

        $q = \App\Models\PermohonanParameter::query()
            ->whereHas('permohonan', fn ($p) => $p->whereNotNull('diterima_at')->whereBetween('masuk_lab_at', [$bulan->copy(), $bulan->copy()->endOfMonth()]))
            ->with(['permohonan.tahap', 'permohonan.persetujuan', 'permohonan.pilihanPenyelia', 'permohonan.suratTugas.penyelia', 'permohonan.pengembalian', 'produk', 'analis', 'penginput']);
        if ($u->isLab()) {
            $q->where('lab_id', $u->lab_id);
        }
        $baris = $q->get()
            ->filter(fn ($x) => (\App\Support\AgendaMikro::untukMetode($x->metode)['jenis'] ?? null) === $def['jenis'])
            ->sortBy(fn ($x) => [$x->permohonan->masuk_lab_at?->timestamp, (string) ($x->produk?->kode ?: $x->permohonan->kode_sampel), $x->id])
            ->values();
        $blok = $baris->flatMap(fn ($x) => \App\Support\AgendaMikro::blok($x))->all();
        Audit::log('CETAK_AGENDA_MIKRO', 'permohonan', null, ['jenis' => $def['jenis'], 'bulan' => $bulan->format('Y-m')]);

        return Pdf::respons('pdf.agenda-mikro', ['d' => $def, 'blok' => $blok, 'bulan' => $bulan],
            'Agenda '.$def['jenis'].' '.$bulan->format('Y-m').'.pdf', $request->boolean('unduh'), ($def['tegak'] ?? false) ? 'portrait' : 'landscape');
    }

    /** Agenda Preparasi Contoh Uji satu bulan, terisi otomatis dari permohonan yang surat tugasnya sudah terbit. */
    public function agendaPreparasi(Request $request)
    {
        $ym = (string) $request->query('bulan');
        $ym = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $ym) ? $ym : now()->format('Y-m');
        $bulan = \Illuminate\Support\Carbon::createFromFormat('Y-m-d H:i:s', $ym.'-01 00:00:00', config('app.timezone'));
        $diterima = Permohonan::query()
            ->whereBetween('diterima_at', [$bulan->copy(), $bulan->copy()->endOfMonth()])
            ->with(['produk', 'parameter'])->orderBy('no_agenda')->orderBy('id')->get();
        Audit::log('CETAK_AGENDA_PREPARASI', 'permohonan', null, ['bulan' => $ym]);

        return Pdf::respons('pdf.agenda-preparasi', ['bulan' => $bulan, 'baris' => \App\Support\AgendaPreparasi::baris($diterima)],
            'Agenda Preparasi '.$ym.'.pdf', $request->boolean('unduh'), 'landscape', 'folio'); // kertas folio seperti sheet Balai
    }

    /** Admin Laboratorium: periksa kesesuaian data LHP dengan permohonan. */
    public function periksa(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('periksa', $permohonan);
        $data = $request->validate([
            'cek' => ['required', 'array'],
            'cek.identitas' => ['accepted'],
            'cek.parameter' => ['accepted'],
            'cek.hasil' => ['accepted'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ], ['cek.required' => 'Centang semua butir pemeriksaan.', 'cek.*.accepted' => 'Centang semua butir pemeriksaan sebelum meneruskan.']);
        $this->wf->periksa($permohonan, $request->user(), $data['catatan'] ?? null);
        Audit::log('PERIKSA_LHP', 'permohonan', $permohonan->id);

        return back()->with('success', 'Validasi tercatat. LHP diteruskan ke Admin Laboratorium untuk diparaf.');
    }

    public function paraf(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        abort_unless(Gate::allows('paraf', $permohonan), 403);
        $this->validasiParaf($request);
        $labId = (int) $request->user()->lab_id;
        $dipilih = null;
        if (! TtdPejabat::penandaDisposisi([$permohonan->id], $labId)) {
            $penyelia = TtdPejabat::pilihanPenyelia($permohonan, $labId)->keyBy('id');
            $request->validate(['penanda' => ['required', 'integer', Rule::in($penyelia->keys())]], ['penanda.*' => 'Pilih penyelia dari daftar.']);
            $dipilih = $penyelia->get($request->integer('penanda'));
        }
        $lengkap = $this->wf->paraf($permohonan, $request->user(), (string) $request->input('paraf'));
        if ($dipilih) {
            TtdPejabat::pilihPenanda($permohonan, $labId, $dipilih);
        }
        Audit::log('PARAF_LHP', 'permohonan', $permohonan->id);

        return back()->with('success', $lengkap ? 'Paraf tercatat. Semua bidang lengkap, hasil menunggu validasi Administrator.' : 'Paraf tercatat. Menunggu paraf penyelia bidang lain.');
    }

    /** Paraf Admin Laboratorium setelah validasi Administrator. */
    public function parafAdmin(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('parafAdmin', $permohonan);
        $this->validasiParaf($request);
        $this->wf->parafAdmin($permohonan, $request->user(), (string) $request->input('paraf'));
        Audit::log('PARAF_ADMIN_LHP', 'permohonan', $permohonan->id);

        return back()->with('success', 'Paraf tercatat. LHP menunggu pengesahan Penanggung Jawab.');
    }

    /** Paraf digambar di layar (rapat 19 Nov) lalu dicetak di LHP: hanya PNG kecil dari kanvas. */
    private function validasiParaf(Request $request, string $apa = 'paraf'): void
    {
        $request->validate(['paraf' => $this->aturanParaf($apa)], $this->pesanParaf($apa));
    }

    private function aturanParaf(string $apa): array
    {
        return ['required', 'string', 'max:200000', 'starts_with:data:image/png;base64,', function ($attr, $v, $fail) use ($apa) {
            $png = base64_decode(substr((string) $v, 22), true);
            if ($png === false || ! str_starts_with($png, "\x89PNG\r\n\x1a\n")) {
                $fail("Gambar {$apa} tidak valid. Gambar ulang {$apa}.");
            }
        }];
    }

    private function pesanParaf(string $apa): array
    {
        return [
            'paraf.required' => "Gambar {$apa} di kotak yang tersedia terlebih dahulu.",
            'paraf.starts_with' => "Gambar {$apa} tidak valid. Gambar ulang {$apa}.",
            'paraf.max' => "Gambar {$apa} terlalu besar. Hapus lalu gambar ulang.",
        ];
    }

    public function sahkan(Request $request, Permohonan $permohonan)
    {
        Gate::authorize('sahkan', $permohonan);
        $pilihan = \App\Models\Lhu::pilihanPenanda();
        $data = $request->validate([
            'jabatan' => ['required', Rule::in(array_keys(\App\Models\Lhu::JABATAN))],
            'coret' => ['required', Rule::in(array_keys(\App\Models\Lhu::CORET))],
            'penanda' => [Rule::requiredIf($pilihan !== []), 'nullable', Rule::in(array_keys($pilihan))],
        ], ['jabatan.required' => 'Pilih jabatan penanda tangan LHP.', 'coret.required' => 'Pilih kalimat catatan nomor 1 yang dicoret.', 'penanda.required' => 'Pilih nama penanda tangan LHP.']);
        // 14 Des: tanda tangan tidak diunggah lagi; LHP cukup bertuliskan Ditandatangani Secara Elektronik dan paraf Admin Lab.
        $lhu = $this->wf->sahkan($permohonan, $request->user(), $data['jabatan'], $pilihan[$data['penanda'] ?? ''] ?? null, $data['coret']);
        Audit::log('SAHKAN_LHP', 'permohonan', $permohonan->id, ['nomor' => $lhu->nomor]);

        return back()->with('success', "LHP {$lhu->nomor} disahkan."
            .($permohonan->fresh()->status === Status::Selesai ? ' LHP selesai dan dapat dicetak.' : ' Menunggu billing pelunasan dari Operator Bendahara.'));
    }

    /** Kembalikan ke lab: revisi data atau uji ulang, dengan catatan perbaikan. */
    public function kembalikan(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('view', $permohonan);
        Gate::authorize('kembalikan', $permohonan);
        $data = $request->validate([
            'jenis' => ['required', Rule::in([Pengembalian::REVISI, Pengembalian::UJI_ULANG, Pengembalian::PERBAIKAN])],
            'lab_id' => [Rule::requiredIf(fn () => $request->input('jenis') !== Pengembalian::PERBAIKAN), 'nullable', 'integer'],
            'catatan' => ['required', 'string', 'min:5', 'max:1000'],
        ], ['catatan.required' => 'Tulis catatan perbaikan untuk lab.', 'jenis.required' => 'Pilih revisi data atau uji ulang.']);
        $this->wf->kembalikan($permohonan, $request->user(), isset($data['lab_id']) ? (int) $data['lab_id'] : null, $data['jenis'], trim($data['catatan']));
        Audit::log('KEMBALIKAN_LAB', 'permohonan', $permohonan->id, $data);

        return back()->with('success', $data['jenis'] === Pengembalian::PERBAIKAN ? 'Dikembalikan ke validasi hasil (Administrator) beserta catatan perbaikannya.' : 'Proses dikembalikan ke lab beserta catatan perbaikannya.');
    }

    /** Unduh berkas lewat route berotorisasi; berkas disimpan di luar folder publik. */
    public function dokumen(Request $request, Permohonan $permohonan, Dokumen $dokumen)
    {
        $this->authorizeOr404('view', $permohonan);
        $u = $request->user();
        abort_if($dokumen->permohonan_id !== $permohonan->id, 404);
        abort_if($u->role === Role::PenggunaJasa && $dokumen->jenis === Dokumen::LAMPIRAN_LAB, 404);
        abort_if($u->isLab() && ! ($dokumen->jenis === Dokumen::PENDUKUNG
            || ($dokumen->jenis === Dokumen::LAMPIRAN_LAB && $dokumen->lab_id === $u->lab_id)), 404);

        $inline = $request->boolean('lihat'); // Zoom 3 Des: billing & bukti setor cukup dilihat, tidak perlu diunduh
        $header = [
            'Content-Type' => $dokumen->mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
        ];

        // Hosting tanpa disk permanen: isi berkas diambil dari database.
        $isi = DB::table('dokumen_isi')->where('dokumen_id', $dokumen->id)->value('isi');
        if ($isi !== null) {
            Audit::log('UNDUH_DOKUMEN', 'dokumen', $dokumen->id);

            return response((string) base64_decode($isi), 200, $header + [
                'Content-Disposition' => HeaderUtils::makeDisposition($inline ? 'inline' : 'attachment', $dokumen->original_name, 'berkas.'.pathinfo($dokumen->stored_name, PATHINFO_EXTENSION)),
            ]);
        }

        $path = Workflow::DIR.'/'.basename($dokumen->stored_name);
        abort_unless(Storage::disk(Workflow::DISK)->exists($path), 404);
        Audit::log('UNDUH_DOKUMEN', 'dokumen', $dokumen->id);

        return Storage::disk(Workflow::DISK)->response($path, $dokumen->original_name, $header, $inline ? 'inline' : 'attachment');
    }

    /** LHP: hanya petugas kantor (rahasia). */
    public function lhu(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('lihatLhu', $permohonan);
        $p = $permohonan->load(['lhu.validator', 'produk', 'parameter', 'hasil.lab', 'pemohon', 'tahap', 'persetujuan.user', 'persetujuan.lab']);
        Audit::log('BUKA_LHP', 'permohonan', $p->id);

        return view('permohonan.lhu', [
            'p' => $p,
            'lhu' => $p->lhu,
            'parameter' => $p->parameter->sortBy(fn ($x) => [$x->lab_id, $x->id])->values(),
            'halaman' => $this->halamanLhp($p),
            'hasilLama' => $p->hasil->sortBy(fn ($h) => $h->lab->urutan)->values(),
            'utuh' => $this->wf->lhuUtuh($p->lhu),
        ]);
    }

    /**
     * Satu halaman LHP per produk (nomor LHP sama), seperti dokumen Balai: Kerang Darah Segar (P1) SP.M/020326.08A, dst.
     *
     * @return \Illuminate\Support\Collection<int, array{nama:string, kode:?string, parameter:\Illuminate\Support\Collection}>
     */
    private function halamanLhp(Permohonan $p)
    {
        $urut = fn ($c) => $c->sortBy(fn ($x) => [$x->lab_id, $x->id])->values();
        $halaman = $p->produk->map(fn ($x) => [
            'nama' => $x->nama, 'kode' => $x->kode ?: $p->kode_sampel, 'parameter' => $urut($p->parameter->where('produk_id', $x->id)),
        ])->filter(fn ($h) => $h['parameter']->isNotEmpty())->values();
        $tanpaProduk = $p->parameter->whereNull('produk_id');
        if ($halaman->isEmpty() || $tanpaProduk->isNotEmpty()) {
            $halaman->push(['nama' => $p->nama_sampel, 'kode' => $p->kode_sampel, 'parameter' => $urut($halaman->isEmpty() ? $p->parameter : $tanpaProduk)]);
        }

        return $halaman;
    }

    /** LHP dalam format PDF (otomatis dari data hasil). */
    public function lhpPdf(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('lihatLhu', $permohonan);
        $p = $permohonan->load(['lhu.validator', 'produk', 'parameter', 'hasil.lab', 'pemohon', 'tahap', 'persetujuan.lab']);
        $kop = $request->boolean('kop', true);
        Audit::log('UNDUH_LHP_PDF', 'permohonan', $p->id, ['kop' => $kop]);

        return Pdf::respons('pdf.lhp', [
            'kop' => $kop,
            'p' => $p, 'lhu' => $p->lhu,
            'parameter' => $p->parameter->sortBy(fn ($x) => [$x->lab_id, $x->id])->values(),
            'halaman' => $this->halamanLhp($p),
            'hasilLama' => $p->hasil->sortBy(fn ($h) => $h->lab->urutan)->values(),
        ], 'LHP '.str_replace('/', '-', (string) $p->kode_sampel ?: $p->kode).($kop ? '' : ' tanpa kop').'.pdf', $request->boolean('unduh'));
    }

    /** Bukti terima sampel (PDF), tersedia setelah sampel diregistrasi. */
    public function buktiTerima(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('buktiTerima', $permohonan);
        $p = $permohonan->load(['produk', 'parameter.produk', 'pemohon', 'penerima', 'tandaTangan']);

        return Pdf::respons('pdf.bukti-terima', ['p' => $p], 'Bukti Terima '.str_replace('/', '-', (string) $p->kode).'.pdf', $request->boolean('unduh'));
    }

    /**
     * Formulir Permohonan Pengujian Contoh Uji dan Kaji Ulang Permintaan Pengujian (FPPCU, FL/OK/SUB II/8.5.2.a),
     * terisi dari isian pengguna jasa saat mengajukan dan data registrasi sampel.
     */
    public function fppcu(Request $request, Permohonan $permohonan)
    {
        $this->authorizeOr404('fppcu', $permohonan);
        $p = $permohonan->load(['produk', 'parameter', 'pemohon', 'penerima', 'tandaTangan']);

        return Pdf::respons('pdf.fppcu', [
            'p' => $p, 'mengetahui' => $mengetahui = SuratTugas::pilihanPenanda()['s1']['nama'] ?? '',
            'ttdMengetahui' => TtdPejabat::gambar($mengetahui),
            'nomor' => $this->wf->formatNomor(Setting::get('format_nomor_surat_tugas'), 0, $p->diterima_at ?? now(), ['{kode_sampel}' => $p->kode_sampel ?: Workflow::KODE_KOSONG]),
        ], 'FPPCU '.str_replace('/', '-', $p->kodeTampil()).'.pdf', $request->boolean('unduh'), 'portrait', 'folio'); // kertas folio seperti formulir Balai
    }

    /** Polling ringan untuk pembaruan real-time: hanya sidik versi data, tanpa isi. */
    public function versi(Request $request)
    {
        $u = $request->user();
        $pid = (int) $request->query('p');
        if ($pid) {
            $p = Permohonan::query()->find($pid);
            if (! $p || Gate::denies('view', $p)) {
                return response()->json(['message' => 'Tidak ditemukan'], 404);
            }
            return response()->json(['v' => $this->sidikVersi($p)])->header('Cache-Control', 'no-store');
        } else {
            $q = Permohonan::query();
            if ($u->role === Role::PenggunaJasa) {
                $q->milikPerusahaan($u);
            } elseif ($u->isLab()) {
                $q->whereHas('tahap', fn ($t) => $t->where('lab_id', $u->lab_id));
            }
            $v = $q->max('updated_at').'|'.$q->count();
        }

        return response()->json(['v' => hash('xxh128', $v)])->header('Cache-Control', 'no-store');
    }
}
