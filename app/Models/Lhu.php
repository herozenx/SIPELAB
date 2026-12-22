<?php

namespace App\Models;

use App\Enums\StatusIzin;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** LHP (Laporan Hasil Pengujian). Nama tabel/model tetap "lhu" agar data lama tetap terbaca. */
class Lhu extends Model
{
    protected $table = 'lhu';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status_izin' => StatusIzin::class, 'validated_at' => 'datetime',
            'tahun' => 'integer', 'nomor_urut' => 'integer', 'versi_sidik' => 'integer',
        ];
    }

    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(Permohonan::class);
    }

    /** Jabatan penanda tangan yang dipilih saat pengesahan (rapat 19 Nov): [Indonesia, Inggris]. */
    public const JABATAN = [
        'PJ' => ['Penanggung Jawab Laboratorium', 'Laboratory in Charge'],
        'KEPALA' => ['Kepala UPT', 'Head of TIU'],
    ];

    /** Bagian catatan nomor 1 yang bisa dicoret saat pengesahan (3 Des, sesuai LHP asli): [Indonesia, Inggris]. */
    public const CORET = [
        'POPULASI' => ['Hasil uji ini mewakili populasi yang diambil', 'This result of the test represent the population taken'],
        'CONTOH' => ['Hasil uji ini hanya berlaku untuk contoh uji yang diuji', 'This result of the test are only valid for the tested sample'],
    ];

    /** Kedua jabatan dicetak seperti format Balai; yang tidak dipilih dicoret. Berisi HTML: [Indonesia, Inggris]. */
    public function jabatanHtml(): array
    {
        $coret = fn (string $kode, string $teks) => isset(self::JABATAN[$this->jabatan_penanda]) && $this->jabatan_penanda !== $kode ? "<s>{$teks}</s>" : $teks;

        return [
            $coret('KEPALA', 'Kepala UPT').'/'.$coret('PJ', 'Penanggung jawab Laboratorium').'**)',
            $coret('KEPALA', 'Head of TIU').'/'.$coret('PJ', 'Laboratory in Charge').'**)',
        ];
    }

    /** Kode bagian catatan nomor 1 yang dicoret; disimpan di catatan pengesahan. LHP lama: null (tidak ada coretan). */
    public function coret(): ?string
    {
        $kode = Persetujuan::query()->where('permohonan_id', $this->permohonan_id)->where('jenis', Persetujuan::SAH)->latest('id')->value('catatan');

        return isset(self::CORET[$kode]) ? $kode : null;
    }

    /** Catatan nomor 1 dengan coretan. Berisi HTML: [Indonesia, Inggris]. */
    public static function catatanHtml(?string $dicoret): array
    {
        return array_map(
            fn (int $bahasa) => collect(self::CORET)->map(fn ($teks, $kode) => $kode === $dicoret ? "<s>{$teks[$bahasa]}</s>" : $teks[$bahasa])->join('/ ').'**)',
            [0, 1],
        );
    }

    /** @return array<string, array{nama:string, nip:string}> daftar penandatangan LHP dari Pengaturan, kunci = urutan. */
    public static function pilihanPenanda(): array
    {
        $pilihan = [];
        foreach (preg_split('/\R/', Setting::get('penanda_lhp')) ?: [] as $baris) {
            [$nama, $nip] = array_map('trim', explode('|', $baris, 2) + [1 => '']);
            if ($nama !== '') {
                $pilihan['p'.(count($pilihan) + 1)] = ['nama' => $nama, 'nip' => $nip];
            }
        }

        return $pilihan;
    }

    /** Nama yang dicetak di LHP: penanda tangan terpilih, atau akun Penanggung Jawab untuk LHP lama. */
    public function namaPenanda(): ?string
    {
        return $this->penanda_nama ?: $this->validator?->nama;
    }

    public function nipPenanda(): ?string
    {
        return $this->penanda_nama ? ($this->penanda_nip ?: null) : $this->validator?->nip;
    }

    /** Pejabat yang mengesahkan (Penanggung Jawab Lab). */
    /** Catatan validasi yang ikut dicetak di LHP (Zoom 16 Des). LHP yang terbit sebelumnya tidak berubah. */
    public function catatanValidasi(): ?string
    {
        if ((int) $this->versi_sidik < 7) {
            return null;
        }

        return Persetujuan::query()->where('permohonan_id', $this->permohonan_id)->where('jenis', Persetujuan::PERIKSA)->latest('id')->value('catatan');
    }

    public function validator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }
}
