<?php

namespace App\Models;

use App\Enums\JenisBayar;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    /** Dianggap online bila ada aktivitas dalam N menit terakhir. */
    public const ONLINE_MENIT = 2;

    protected $fillable = ['nama', 'email', 'password', 'role', 'lab_id', 'instansi', 'alamat', 'tipe_pengguna', 'telepon', 'nip', 'nik', 'induk_id', 'aktif', 'wajib_ganti_password', 'panelis_organoleptik'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['aktif' => true, 'wajib_ganti_password' => false, 'auth_version' => 0, 'failed_attempts' => 0];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => Role::class,
            'tipe_pengguna' => JenisBayar::class,
            'aktif' => 'boolean',
            'wajib_ganti_password' => 'boolean',
            'panelis_organoleptik' => 'boolean',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    public function lab(): BelongsTo
    {
        return $this->belongsTo(Lab::class);
    }

    public function permohonan(): HasMany
    {
        return $this->hasMany(Permohonan::class);
    }

    /** Akun operator perusahaan: induknya admin perusahaan (pengguna jasa yang mendaftar). */
    public function induk(): BelongsTo
    {
        return $this->belongsTo(self::class, 'induk_id');
    }

    /** Operator (personel yang dihubungi) milik admin perusahaan ini. */
    public function operatorPerusahaan(): HasMany
    {
        return $this->hasMany(self::class, 'induk_id')->orderBy('nama');
    }

    /** Admin perusahaan = pengguna jasa tanpa induk; boleh menambah/menonaktifkan operator. */
    public function adminPerusahaan(): bool
    {
        return $this->role === Role::PenggunaJasa && $this->induk_id === null;
    }

    /** Alamat PT diubah admin perusahaan; operator hanya bila PT-nya berbeda dari admin. */
    public function bolehUbahAlamat(): bool
    {
        return $this->adminPerusahaan() || ($this->role === Role::PenggunaJasa && $this->instansi !== $this->induk?->instansi);
    }

    /** Id admin perusahaan tempat akun ini bernaung (dirinya sendiri bila admin). */
    public function perusahaanId(): int
    {
        return (int) ($this->induk_id ?? $this->id);
    }

    /** Semua akun dalam perusahaan yang sama: permohonan mereka saling terlihat. */
    public function scopeSePerusahaan(Builder $q, self $u): Builder
    {
        $id = $u->perusahaanId();

        return $q->where(fn ($w) => $w->where('id', $id)->orWhere('induk_id', $id));
    }

    /** Akun ini satu perusahaan dengan pemilik user_id tersebut. */
    public function sePerusahaanDengan(?int $userId): bool
    {
        if ($userId === null) {
            return false;
        }
        if ($userId === $this->id) {
            return true;
        }
        $lain = self::query()->whereKey($userId)->first(['id', 'induk_id']);

        return $lain !== null && (int) ($lain->induk_id ?? $lain->id) === $this->perusahaanId();
    }

    /**
     * PT yang bisa dipakai saat mengajukan: PT akun ini dulu, lalu PT lain dalam kelompok akun yang sama
     * (admin perusahaan dan operator aktif). Kunci = id akun pemilik nama PT.
     *
     * @return array<int, array{nama: string, alamat: ?string}>
     */
    public function pilihanPt(): array
    {
        $akun = self::query()->sePerusahaan($this)->orderBy('id')->get()
            ->filter(fn (self $x) => $x->id === $this->id || $x->induk_id === null || $x->aktif)
            ->sortBy(fn (self $x) => $x->id === $this->id ? 0 : 1);
        $induk = $akun->firstWhere('id', $this->perusahaanId());
        $pilihan = [];
        foreach ($akun as $x) {
            $nama = trim((string) ($x->instansi ?: ($x->id === $this->id ? $x->nama : '')));
            if ($nama !== '' && ! collect($pilihan)->contains(fn ($p) => mb_strtolower($p['nama']) === mb_strtolower($nama))) {
                $pilihan[$x->id] = ['nama' => $nama, 'alamat' => $x->alamat ?: ($x->instansi === $induk?->instansi ? $induk?->alamat : null)];
            }
        }

        return $pilihan;
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isStaff(): bool
    {
        return $this->role->isStaff();
    }

    /** Admin, superadmin, dan operator lab: pihak Balai yang boleh membalas chat. */
    public function isPetugasBalai(): bool
    {
        return $this->role !== Role::PenggunaJasa;
    }

    public function jenisBayar(): JenisBayar
    {
        // Dibaca mentah agar aman untuk model yang belum memuat kolom ini (mode ketat Eloquent).
        $v = $this->getAttributes()['tipe_pengguna'] ?? null;

        return $v instanceof JenisBayar ? $v : (JenisBayar::tryFrom((string) $v) ?? JenisBayar::Mandiri);
    }

    public function online(): bool
    {
        $v = $this->getAttributes()['last_seen_at'] ?? null;

        return $v !== null && \Illuminate\Support\Carbon::parse($v)->gte(now()->subMinutes(self::ONLINE_MENIT));
    }

    /**
     * Nama peran di layar. Sesuai SK KEP.80, anggota Lab Organoleptik selain penyelia adalah Panelis Standar atau
     * Administrasi (Imam Basuki), jadi yang tidak bertanda panelis disebut Administrasi.
     */
    public function labelPeran(): string
    {
        if ($this->role !== Role::PetugasLab || $this->lab?->nama !== Lab::ORGANOLEPTIK) {
            return $this->role->label();
        }

        return $this->panelis_organoleptik ? 'Panelis Organoleptik' : 'Administrasi Organoleptik';
    }

    /** Label singkat untuk chat & daftar online, mis. "Penyelia Mikrobiologi". */
    public function jabatan(): string
    {
        $peran = $this->labelPeran();

        return $peran.($this->lab && ! str_ends_with($peran, $this->lab->nama) ? ' '.$this->lab->nama : '');
    }

    /**
     * Pilihan analis di disposisi sebuah lab: analis aktif lab itu. Untuk Lab Organoleptik ditambah Panelis Standar
     * dari tim lain sesuai SK KEP.80 (16 Des).
     */
    public static function pilihanAnalis(?int $labId): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('aktif', true)->where('role', Role::PetugasLab->value)->where('lab_id', $labId)->orderBy('nama');
    }

    /** Panelis Standar Organoleptik (SK KEP.80) yang bisa dipilih penyelia Organoleptik. */
    public static function pilihanPanelis(): \Illuminate\Database\Eloquent\Builder
    {
        return static::query()->where('aktif', true)->where('panelis_organoleptik', true)->orderBy('nama');
    }

    public function isLab(): bool
    {
        return $this->role->isLab();
    }

    public function scopeOnline(Builder $q): Builder
    {
        return $q->where('aktif', true)->where('last_seen_at', '>=', now()->subMinutes(self::ONLINE_MENIT));
    }

    public function scopePetugasBalai(Builder $q): Builder
    {
        return $q->where('role', '!=', Role::PenggunaJasa->value);
    }

    /**
     * Cabut semua sesi aktif pengguna ini (ganti/reset sandi, nonaktif, ubah peran).
     * Versi dinaikkan agar sesi yang masih menyimpan versi lama ditolak middleware.
     */
    public function revokeSessions(): void
    {
        $this->increment('auth_version');
        \DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->nama)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    }
}
