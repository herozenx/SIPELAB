<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\SuratTugas;
use App\Models\TtdPejabat;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public function index()
    {
        return view('admin.settings', [
            's' => collect(Setting::DEFAULTS)->keys()->mapWithKeys(fn ($k) => [$k => Setting::get($k)]),
            'penandaSurat' => $this->pemilikTtd(), 'ttd' => TtdPejabat::query()->pluck('gambar', 'nama'),
        ]);
    }

    /** Penanda tangan surat dan penyelia aktif: kunci => [nama, ...]. Gambar disimpan menurut nama. */
    private function pemilikTtd(): array
    {
        $penyelia = User::query()->where('role', Role::Penyelia->value)->where('aktif', true)->whereNotNull('nip')->orderBy('nama')->get()
            ->mapWithKeys(fn ($u) => ['u'.$u->id => ['nama' => $u->nama, 'nip' => (string) $u->nip]])->all();

        return SuratTugas::pilihanPenanda() + $penyelia;
    }

    /** Tanda tangan penanda tangan surat dan penyelia, dicetak otomatis di FPPCU, Surat Tugas, dan Lembar Disposisi (Zoom 16 Des). */
    public function simpanTtd(Request $request)
    {
        $pilihan = $this->pemilikTtd();
        $data = $request->validate([
            'penanda' => ['required', Rule::in(array_keys($pilihan))],
            'gambar' => [Rule::requiredIf(! $request->boolean('hapus') && ! $request->filled('paraf')), 'nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024'],
            'paraf' => ['nullable', 'string', 'max:200000', 'regex:#^data:image/png;base64,iVBORw0KGgo[A-Za-z0-9+/=]+$#'],
        ], [
            'gambar.required' => 'Pilih gambar tanda tangan, atau gambar langsung di kotaknya.', 'paraf.*' => 'Gambar tanda tangan tidak valid. Gambar ulang.', 'gambar.image' => 'Berkas harus berupa gambar PNG atau JPG.',
            'gambar.mimes' => 'Berkas harus berupa gambar PNG atau JPG.', 'gambar.max' => 'Ukuran gambar maksimal 1 MB.',
        ]);
        $nama = $pilihan[$data['penanda']]['nama'];
        if ($request->boolean('hapus')) {
            TtdPejabat::query()->where('nama', $nama)->delete();
        } else {
            $f = $request->file('gambar');
            TtdPejabat::query()->updateOrCreate(['nama' => $nama], ['gambar' => $f ? 'data:'.$f->getMimeType().';base64,'.base64_encode((string) $f->get()) : $data['paraf']]);
        }
        Audit::log($request->boolean('hapus') ? 'TTD_PEJABAT_HAPUS' : 'TTD_PEJABAT_UBAH', 'settings', null, ['nama' => $nama]);

        return back()->with('success', "Tanda tangan {$nama} ".($request->boolean('hapus') ? 'dihapus.' : 'disimpan.'));
    }

    public function save(Request $request)
    {
        $data = $request->validate([
            'nama_instansi' => ['required', 'string', 'min:3', 'max:200'],
            'alamat_instansi' => ['required', 'string', 'min:3', 'max:300'],
            'biaya_admin' => ['required', 'integer', 'min:0', 'max:100000000'],
            'format_nomor_lhp' => ['required', 'string', 'max:100', 'regex:/\{urut\}/'],
            'format_nomor_surat_tugas' => ['required', 'string', 'max:100', 'regex:/\{(urut|kode_sampel)\}/'],
            'kota_surat_tugas' => ['required', 'string', 'max:60'],
            'kode_formulir_surat_tugas' => ['required', 'string', 'max:60'],
            'jabatan_kepala_lab' => ['required', 'string', 'max:100'],
            'nama_kepala_lab' => ['nullable', 'string', 'max:100'],
            'nip_kepala_lab' => ['nullable', 'regex:/^[0-9\s]{8,30}$/'],
            'kota_lhp' => ['required', 'string', 'max:60'],
            'penanda_lhp' => ['nullable', 'string', 'max:2000'],
            'kode_formulir_lhp' => ['required', 'string', 'max:60'],
            'norma_total_hari' => ['required', 'integer', 'min:1', 'max:60'],
            'hari_libur' => ['nullable', 'string', 'max:3000'],
            'whatsapp_center' => ['nullable', 'regex:/^[0-9+\-\s]{8,20}$/'],
        ], [
            'format_nomor_lhp.regex' => 'Format nomor LHP wajib memuat {urut}.',
            'format_nomor_surat_tugas.regex' => 'Format nomor surat tugas wajib memuat {kode_sampel} atau {urut}.',
            'nip_kepala_lab.regex' => 'NIP berisi angka (boleh dengan spasi).',
            'whatsapp_center.regex' => 'Nomor WhatsApp 8–20 digit, boleh memakai + atau -.',
        ]);
        $data['whatsapp_center'] = trim((string) ($data['whatsapp_center'] ?? ''));
        // Penandatangan LHP: rapikan jadi "Nama | NIP" per baris; NIP hanya angka dan spasi.
        $penanda = [];
        foreach (preg_split('/\R/', (string) ($data['penanda_lhp'] ?? '')) ?: [] as $baris) {
            [$nama, $nip] = array_map('trim', explode('|', $baris, 2) + [1 => '']);
            if ($nama === '') {
                continue;
            }
            if ($nip !== '' && ! preg_match('/^[0-9\s]{8,30}$/', $nip)) {
                return back()->withInput()->withErrors(['penanda_lhp' => "NIP \"{$nip}\" untuk {$nama} tidak valid. NIP berisi angka (boleh dengan spasi)."]);
            }
            $penanda[] = $nip !== '' ? "{$nama} | {$nip}" : $nama;
        }
        $data['penanda_lhp'] = implode("\n", $penanda);

        // Hari libur: satu tanggal YYYY-MM-DD per baris (atau dipisah koma); disimpan rapi & urut.
        $tanggal = preg_split('/[\s,;]+/', (string) ($data['hari_libur'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($tanggal as $t) {
            $d = \DateTime::createFromFormat('!Y-m-d', $t);
            if (! $d || $d->format('Y-m-d') !== $t) {
                return back()->withInput()->withErrors(['hari_libur' => "Tanggal \"{$t}\" tidak valid. Gunakan format TAHUN-BULAN-TANGGAL, mis. 2026-12-25."]);
            }
        }
        $tanggal = array_values(array_unique($tanggal));
        sort($tanggal);
        $data['hari_libur'] = implode("\n", $tanggal);

        Setting::put($data);
        Audit::log('SETTING_UBAH', 'settings', null, $data);

        return back()->with('success', 'Pengaturan disimpan.');
    }

    public function audit(Request $request)
    {
        $aksi = (string) $request->query('aksi');
        $q = AuditLog::query()->with('user')->latest('id');
        if ($aksi !== '' && preg_match('/^[A-Z_]{2,40}$/', $aksi)) {
            $q->where('action', $aksi);
        }

        return view('admin.audit', [
            'rows' => $q->paginate(40)->withQueryString(),
            'aksiList' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
            'aksi' => $aksi,
        ]);
    }
}
