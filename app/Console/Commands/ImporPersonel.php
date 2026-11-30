<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Lab;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Akun penyelia & analis tiap lab sesuai KEP.80/KPA/BPPMHKP.SBY.II/TU.110/VI/2026 (Struktur SMMI 2026,
 * dikirim Pak Zaki di grup LHP Surabaya II, 27 Nov). Organoleptik: hanya penyelia (panelis standar tidak dibuatkan
 * akun karena sebagian besar sudah terdaftar di lab lain).
 *
 * Tanpa --simpan hanya menampilkan rencana. Akun dibuat dengan sandi acak yang tidak ditampilkan; Admin Lab memberi
 * sandi sementara lewat menu Tim lab > Reset sandi saat menyerahkan akun. Akun yang NIP/emailnya sudah ada dilewati.
 */
class ImporPersonel extends Command
{
    protected $signature = 'sipelab:personel {--simpan : Buat akun yang belum ada} {--domain=lab.local : Domain email akun}';

    protected $description = 'Buat akun penyelia & analis tiap lab sesuai Struktur SMMI 2026 (KEP.80)';

    /** [lab, peran, nama bergelar, NIP] */
    public const DATA = [
        ['Mikrobiologi', 'penyelia', 'Zaki Muhammad W., S.Pi, M.Si', '19830813 200912 1 001'],
        ['Mikrobiologi', 'petugas_lab', 'Detrich Nurul Abdiyanuartin, S.Si', '19800131 200502 2 008'],
        ['Mikrobiologi', 'petugas_lab', 'Dyah Setyawati, S.Pi, MP', '19780207 200212 2 001'],
        ['Mikrobiologi', 'petugas_lab', 'Evy Riesmania Rachmawati, S.Pi', '19800205 200312 2 006'],
        ['Mikrobiologi', 'petugas_lab', 'Anita Tri Widyayanti, S.Pi', '19780320 200604 2 002'],
        ['Mikrobiologi', 'petugas_lab', 'Candra Mandasari, A.Md', '19880101 201012 2 006'],
        ['Mikrobiologi', 'petugas_lab', 'Indria Kurniasari, A.Md', '19870830 201503 2 003'],
        ['Mikrobiologi', 'petugas_lab', 'Nurlailiyah, S.Sos, S.Pi', '19781125 200312 2 004'],

        ['Kimia', 'penyelia', 'Nanang Kurniawan', '19820303 200912 1 001'],
        ['Kimia', 'petugas_lab', 'Yuli Pancawati, S.Si', '19810721 200502 2 002'],
        ['Kimia', 'petugas_lab', 'Khojia, A.Md', '19811129 200901 2 001'],
        ['Kimia', 'petugas_lab', 'Amidya Nugrahani, S.Pi, MP', '19900921 202521 2 041'],

        ['Organoleptik', 'penyelia', 'Laminem, S.Pi, M.P', '19701206 199203 2 002'],

        ['Radionuklida', 'penyelia', 'Wiryadi, A.Md', '19730107 200312 1 002'],
        ['Radionuklida', 'petugas_lab', 'Nur Hidayah, S.St.Pi., M.Pi.', '19850323 200901 2 002'],
        ['Radionuklida', 'petugas_lab', 'Iik Muslihul Hanif, S.Pi.', '19950113 202521 1 040'],
    ];

    public function handle(): int
    {
        $domain = ltrim((string) $this->option('domain'), '@');
        $labs = Lab::query()->pluck('id', 'nama');
        $baris = [];
        $dibuat = 0;

        foreach (self::DATA as [$lab, $peran, $nama, $nip]) {
            $nipAngka = preg_replace('/\D+/', '', $nip);
            $email = $this->email($nama, $domain);
            $ada = User::query()->where('email', $email)
                ->orWhereRaw("REPLACE(COALESCE(nip, ''), ' ', '') = ?", [$nipAngka])->first();
            $status = match (true) {
                ! isset($labs[$lab]) => "lewati: lab {$lab} tidak ada",
                $ada !== null => "sudah ada ({$ada->email})",
                default => $this->option('simpan') ? 'dibuat' : 'akan dibuat',
            };
            if ($status === 'dibuat') {
                $u = User::query()->create([
                    'nama' => $nama, 'email' => $email, 'nip' => $nip, 'role' => $peran, 'lab_id' => $labs[$lab],
                    'password' => Str::password(24), 'wajib_ganti_password' => true, 'aktif' => true,
                ]);
                Audit::log('PERSONEL_IMPOR', 'user', $u->id, ['email' => $email, 'lab' => $lab, 'role' => $peran]);
                $dibuat++;
            }
            $baris[] = [$lab, Role::from($peran)->label(), $nama, $nip, $email, $status];
        }

        $this->table(['Lab', 'Peran', 'Nama', 'NIP', 'Email', 'Status'], $baris);
        if (! $this->option('simpan')) {
            $this->warn('Belum ada yang disimpan. Jalankan ulang dengan --simpan untuk membuat akun.');
        } else {
            $this->info("{$dibuat} akun dibuat. Beri sandi sementara lewat menu Tim lab > Reset sandi.");
        }

        return self::SUCCESS;
    }

    /** Email dari nama depan + kata kedua, mis. "Zaki Muhammad W., S.Pi" -> zaki.muhammad@lab.local. */
    private function email(string $nama, string $domain): string
    {
        $inti = trim(explode(',', $nama)[0]);
        $kata = array_values(array_filter(explode(' ', Str::lower(Str::ascii($inti))), fn ($k) => preg_match('/^[a-z]{2,}$/', $k)));

        return implode('.', array_slice($kata, 0, 2)).'@'.$domain;
    }
}
