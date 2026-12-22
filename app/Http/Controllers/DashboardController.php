<?php

namespace App\Http\Controllers;

use App\Enums\JenisBayar;
use App\Enums\Role;
use App\Enums\Status;
use App\Models\Lab;
use App\Models\Lhu;
use App\Models\Pengembalian;
use App\Models\Permohonan;
use App\Models\PermohonanParameter;
use App\Models\Persetujuan;
use App\Models\TahapLab;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Antrean tugas per status: [status, judul, keterangan, peran yang menindaklanjuti].
     * Super Admin dan Administrator melihat semua antrean (memantau dari awal sampai akhir).
     */
    private const ANTREAN = [
        [Status::Diajukan, 'Verifikasi Permohonan', 'Periksa Kelengkapan Dokumen dan Data Permohonan', [Role::Administrasi, Role::AdminLab]],
        [Status::Diterima, 'Registrasi Sampel', 'Terima Sampel Fisik, Kaji Ulang Permintaan, Tetapkan Jenis Layanan, Catat ke Buku Sampel.', [Role::Operator, Role::AdminLab]],
        [Status::MenungguBilling, 'Terbitkan Billing SIMPONI', 'Layanan pengguna jasa sebelum diuji adalah layanan petugas setelah LHP disahkan.', [Role::Bendahara]],
        [Status::MenungguKonfirmasiBayar, 'Cek Pembayaran', 'Cocokkan Bukti Setor dengan Dana Masuk di SIMPONI.', [Role::Bendahara]],
        [Status::SiapUji, 'Terbitkan Surat Tugas', 'Surat tugas pengujian ke penyelia setiap bidang yang terlibat.', [Role::AdminLab]],
        [Status::Preparasi, 'Preparasi Sampel', 'Siapkan sampel dan isi agenda preparasi, lalu teruskan ke penyelia tiap bidang.', [Role::Preparasi]],
        [Status::MenungguParaf, 'Menunggu Paraf penyelia', 'Penyelia tiap bidang memaraf hasil bidangnya.', []],
        [Status::MenungguPemeriksaan, 'Validasi Hasil Pengujian', 'Periksa kesesuaian hasil dengan permohonan dan pastikan semua parameter terisi.', [Role::Administrasi, Role::AdminLab]],
        [Status::MenungguParafAdmin, 'Paraf Admin Laboratorium', 'Paraf LHP yang sudah divalidasi Administrator.', [Role::AdminLab]],
        [Status::MenungguPengesahan, 'Validasi Akhir LHP', 'Validasi akhir dan pengesahan LHP bernomor.', [Role::PenanggungJawab]],
    ];

    public function index(Request $request)
    {
        $u = $request->user();

        return match (true) {
            $u->role === Role::PenggunaJasa => $this->pengguna($request),
            $u->isLab() => $this->lab($request),
            default => $this->staff($request),
        };
    }

    private function staff(Request $request)
    {
        $u = $request->user();
        $semua = $u->hasRole(Role::Superadmin, Role::Administrasi);
        $antrean = collect(self::ANTREAN)
            ->filter(fn ($a) => $semua || in_array($u->role, $a[3], true))
            ->map(fn ($a) => [
                'status' => $a[0], 'judul' => $a[1], 'ket' => $a[2],
                'rows' => Permohonan::query()->with(['pemohon', 'lhu'])->where('status', $a[0]->value)
                    ->when($a[0] === Status::MenungguBilling, fn ($q) => $q->with('lhu'))
                    ->latest('created_at')->limit(5)->get(),
            ])->values();

        // LHP selesai yang perlu dicetak/diserahkan di kantor (Operator & petugas yang boleh mencetak).
        $lhpSelesai = $u->role->bolehCetakLhp()
            ? Permohonan::query()->with(['pemohon', 'lhu'])->where('status', Status::Selesai->value)->latest('updated_at')->limit(8)->get()
            : collect();

        $papan = in_array($u->role, [Role::Superadmin, Role::Administrasi, Role::AdminLab, Role::PenanggungJawab], true);
        $hitung = Permohonan::query()->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');

        // Sampel yang sedang di lab dan sudah melewati batas norma waktu lab tersebut.
        $lewatNorma = $papan ? TahapLab::query()->whereNull('selesai_at')->where('batas_at', '<', now())
            ->whereHas('permohonan', fn ($q) => $q->where('status', Status::DiLab->value))
            ->with(['lab', 'operator', 'permohonan'])->oldest('batas_at')->get() : collect();

        $dikembalikan = $papan ? Pengembalian::query()->whereNull('selesai_at')->with(['lab', 'pengirim', 'permohonan'])->latest('id')->get() : collect();

        return view('dashboard.staff', compact('antrean', 'lhpSelesai', 'papan', 'hitung', 'lewatNorma', 'dikembalikan', 'semua'));
    }

    /** Analis & penyelia: antrean lab sendiri; penyelia juga melihat LHP yang menunggu parafnya. */
    private function lab(Request $request)
    {
        $u = $request->user()->load('lab');
        $antrean = Permohonan::query()->where('status', Status::DiLab->value)
            ->whereHas('tahap', fn ($t) => $t->where('lab_id', $u->lab_id)->whereNull('selesai_at'))
            ->with([
                'tahap' => fn ($t) => $t->where('lab_id', $u->lab_id)->with('operator'),
                'parameter' => fn ($q) => $q->where('lab_id', $u->lab_id),
                'pengembalian' => fn ($q) => $q->where('lab_id', $u->lab_id)->whereNull('selesai_at'),
                'suratTugas' => fn ($q) => $q->where('lab_id', $u->lab_id)->with('penyelia'),
            ])
            ->get()
            ->sortBy(fn ($p) => $p->tahap->first()?->batas_at?->timestamp ?? PHP_INT_MAX)->values();

        $paraf = collect();
        if ($u->role === Role::Penyelia) {
            $sudah = Persetujuan::query()->where('jenis', Persetujuan::PARAF)->where('lab_id', $u->lab_id)->pluck('permohonan_id');
            $paraf = Permohonan::query()->where('status', Status::MenungguParaf->value)
                ->whereHas('parameter', fn ($q) => $q->where('lab_id', $u->lab_id))
                ->whereNotIn('id', $sudah)->oldest('updated_at')->get();
        }
        $hariIni = PermohonanParameter::query()->where('lab_id', $u->lab_id)->where('diinput_oleh', $u->id)
            ->where('diinput_at', '>=', now()->startOfDay())->count();

        return view('dashboard.lab', ['u' => $u, 'antrean' => $antrean, 'paraf' => $paraf, 'hariIni' => $hariIni]);
    }

    private function pengguna(Request $request)
    {
        $u = $request->user();
        $baseQuery = Permohonan::query()->milikPerusahaan($u);

        $counts = [
            'total' => (clone $baseQuery)->count(),
            'pending' => (clone $baseQuery)->whereIn('status', [
                Status::Diajukan->value,
                Status::Diterima->value,
                Status::MenungguBilling->value,
                Status::MenungguPembayaran->value,
                Status::MenungguKonfirmasiBayar->value,
            ])->count(),
            'diproses' => (clone $baseQuery)->whereIn('status', [
                Status::SiapUji->value,
                Status::Preparasi->value,
                Status::DiLab->value,
                Status::MenungguPemeriksaan->value,
                Status::MenungguParaf->value,
                Status::MenungguParafAdmin->value,
                Status::MenungguPengesahan->value,
            ])->count(),
            'selesai' => (clone $baseQuery)->where('status', Status::Selesai->value)->count(),
        ];

        $rows = (clone $baseQuery)->with(['lhu'])->latest('updated_at')->limit(5)->get();
        $perluTindakan = (clone $baseQuery)->with(['lhu'])->where('status', Status::MenungguPembayaran->value)->get();

        return view('dashboard.pengguna', [
            'u' => $u,
            'rows' => $rows,
            'counts' => $counts,
            'perluTindakan' => $perluTindakan,
            'labs' => Lab::query()->aktif()->get(),
        ]);
    }

    /** Riwayat pengujian lab petugas (analis & penyelia). */
    public function riwayat(Request $request)
    {
        $u = $request->user();
        $rows = TahapLab::query()->with(['permohonan'])->where('lab_id', $u->lab_id)->whereNotNull('selesai_at')
            ->latest('selesai_at')->paginate(20);
        $jumlahParam = PermohonanParameter::query()->where('lab_id', $u->lab_id)
            ->whereIn('permohonan_id', $rows->pluck('permohonan_id'))
            ->select('permohonan_id', DB::raw('COUNT(*) as n'), DB::raw('SUM(CASE WHEN memenuhi = false THEN 1 ELSE 0 END) as tidak'))
            ->groupBy('permohonan_id')->get()->keyBy('permohonan_id');

        return view('dashboard.riwayat', ['rows' => $rows, 'jumlahParam' => $jumlahParam]);
    }

    public function laporan()
    {
        $st = Permohonan::query()->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');
        $iz = Lhu::query()->whereNotNull('nomor')->select('status_izin', DB::raw('COUNT(*) as n'))->groupBy('status_izin')->pluck('n', 'status_izin');

        // PNBP terkonfirmasi: Mandiri setelah lunas (sudah lewat tahap bayar), lainnya setelah pelunasan (selesai).
        $lunasMandiri = [Status::SiapUji, Status::Preparasi, Status::DiLab, Status::MenungguPemeriksaan, Status::MenungguParaf, Status::MenungguParafAdmin, Status::MenungguPengesahan, Status::Selesai];
        $diAwal = array_map(fn (JenisBayar $j) => $j->value, JenisBayar::bayarAwal());
        $pnbp = (int) Permohonan::query()->where(fn ($q) => $q
            ->where(fn ($m) => $m->whereIn('jenis_bayar', $diAwal)->whereIn('status', array_map(fn ($s) => $s->value, $lunasMandiri)))
            ->orWhere(fn ($m) => $m->whereNotIn('jenis_bayar', $diAwal)->where('status', Status::Selesai->value))
        )->sum('tagihan');

        $durasi = Lhu::query()->whereNotNull('validated_at')->with('permohonan:id,created_at')->get(['permohonan_id', 'validated_at'])
            ->map(fn ($l) => $l->permohonan->created_at->diffInMinutes($l->validated_at) / 1440);
        $rata = $durasi->isEmpty() ? null : round($durasi->avg(), 1);

        $per = PermohonanParameter::query()->whereNotNull('memenuhi')
            ->select('lab_id', 'memenuhi', DB::raw('COUNT(*) as n'))->groupBy('lab_id', 'memenuhi')->get();
        $perLab = Lab::query()->orderBy('urutan')->get()->map(fn ($l) => [
            'nama' => $l->nama,
            'negatif' => (int) $per->where('lab_id', $l->id)->filter(fn ($r) => (bool) $r->memenuhi)->sum('n'),
            'positif' => (int) $per->where('lab_id', $l->id)->reject(fn ($r) => (bool) $r->memenuhi)->sum('n'),
        ])->filter(fn ($l) => $l['negatif'] + $l['positif'] > 0)->values();

        $bulan = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $mulai = $bulan->first();
        $hitung = Permohonan::query()->where('created_at', '>=', $mulai)->get(['created_at'])
            ->countBy(fn ($p) => $p->created_at->format('Y-m'));
        $bulanan = $bulan->map(fn ($b) => ['label' => $b, 'n' => (int) ($hitung[$b->format('Y-m')] ?? 0)]);

        return view('dashboard.laporan', [
            'st' => $st, 'iz' => $iz, 'pnbp' => $pnbp, 'rata' => $rata,
            'perLab' => $perLab, 'bulanan' => $bulanan, 'total' => (int) $st->sum(),
        ]);
    }

    /**
     * Report bulanan hasil uji (Excel) seperti contoh Balai: ?bulan=2026-12 satu sheet,
     * ?semester=2026-2 enam sheet (Juli26 ... Des26). Selalu dibuat dari data terbaru saat diunduh.
     */
    public function reportBulanan(Request $request)
    {
        $tz = config('app.timezone');
        $xlsx = new \App\Support\Xlsx;
        $lab = \App\Support\ReportBulanan::NAMA_LAB;
        $sem = (string) $request->query('semester');
        if (preg_match('/^(20\d\d)-([12])$/', $sem, $m)) {
            $mulai = Carbon::create((int) $m[1], $m[2] === '1' ? 1 : 7, 1, 0, 0, 0, $tz);
            foreach (range(0, 5) as $i) {
                \App\Support\ReportBulanan::tulis($xlsx, $mulai->copy()->addMonths($i), $lab, $i === 0);
            }
            $nama = 'Data MM Semester '.($m[2] === '1' ? 'I' : 'II').' MUTU '.$m[1].'.xlsx';
            $log = ['semester' => $sem];
        } else {
            $ym = (string) $request->query('bulan');
            $ym = preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $ym) ? $ym : now()->format('Y-m');
            $bulan = Carbon::createFromFormat('Y-m-d H:i:s', $ym.'-01 00:00:00', $tz);
            \App\Support\ReportBulanan::tulis($xlsx, $bulan, $lab);
            $nama = 'Data MM '.\App\Support\ReportBulanan::namaSheet($bulan).' MUTU.xlsx';
            $log = ['bulan' => $ym];
        }
        \App\Support\Audit::log('UNDUH_REPORT_BULANAN', 'permohonan', null, $log);

        return $this->unduhXlsx($xlsx, $nama);
    }

    /** Laporan tahunan format Balai: ?jenis=total|frekuensi|melebihi&tahun=2026. */
    public function laporanTahunan(Request $request)
    {
        $d = $request->validate([
            'jenis' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Support\LaporanTahunan::JENIS))],
            'tahun' => ['required', 'integer', 'between:2020,2099'],
        ]);
        [$xlsx, $nama] = \App\Support\LaporanTahunan::buat($d['jenis'], (int) $d['tahun']);
        \App\Support\Audit::log('UNDUH_LAPORAN_TAHUNAN', 'permohonan', null, $d);

        return $this->unduhXlsx($xlsx, $nama);
    }

    private function unduhXlsx(\App\Support\Xlsx $xlsx, string $nama)
    {
        return response($xlsx->isi(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition('attachment', $nama, preg_replace('/[^A-Za-z0-9._-]/', '_', $nama)),
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
