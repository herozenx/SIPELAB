<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Gambar tanda tangan penanda tangan surat, dicetak otomatis di FPPCU (Mengetahui) dan Surat Tugas. */
class TtdPejabat extends Model
{
    protected $table = 'ttd_pejabat';

    protected $guarded = ['id'];

    /** Tanda tangan penyelia, satu per orang dan ikut otomatis di semua sampel; coretan lama per sampel dipakai bila belum ada. */
    public static function penyelia(User $u): ?string
    {
        return static::gambar($u->nama) ?? TandaTangan::query()->where('jenis', TandaTangan::penyelia($u))->latest('id')->value('gambar');
    }

    /**
     * Penyelia yang bisa dipilih sebagai penanda tangan Lembar Disposisi, tidak terikat akun yang login:
     * semua penyelia bernama (ber-NIP), lab sampelnya lebih dulu, ditambah penyelia di Surat Tugas.
     *
     * @return Collection<int, User>
     */
    public static function pilihanPenyelia(Permohonan $p, int $labId): Collection
    {
        $surat = $p->suratTugas->where('lab_id', $labId)->last()?->penyelia;

        return User::query()->where('role', Role::Penyelia->value)->where('aktif', true)->whereNotNull('nip')->orderBy('nama')->get()
            ->when($surat, fn ($q) => $q->push($surat))->unique('id')->sortBy(fn ($x) => $x->lab_id === $labId ? 0 : 1)->values();
    }

    /** Penanda tangan Lembar Disposisi untuk satu lab: pilihan terakhir di sampel-sampel itu, selain itu null (ikut Surat Tugas). */
    public static function penandaDisposisi(iterable $permohonanId, int $labId): ?User
    {
        $jenis = TandaTangan::query()->whereIn('permohonan_id', $permohonanId)->where('jenis', 'like', "LAB{$labId}-%")->latest('id')->value('jenis');

        return $jenis ? User::query()->find((int) explode('-', $jenis)[1]) : null;
    }

    public static function namaDipilih(Permohonan $p, int $labId): ?string
    {
        $jenis = $p->pilihanPenyelia->filter(fn ($t) => str_starts_with($t->jenis, "LAB{$labId}-"))->last()?->jenis;
        $nama = once(fn () => User::query()->where('role', '!=', Role::PenggunaJasa->value)->pluck('nama', 'id'));

        return $jenis ? $nama->get((int) explode('-', $jenis)[1]) : null;
    }

    public static function pilihPenanda(Permohonan $p, int $labId, User $penanda): void
    {
        DB::transaction(function () use ($p, $labId, $penanda) {
            TandaTangan::query()->where('permohonan_id', $p->id)->where('jenis', 'like', "LAB{$labId}-%")->delete();
            // Hanya mencatat pilihan; gambarnya diambil dari tanda tangan milik penyelia itu.
            TandaTangan::query()->create(['permohonan_id' => $p->id, 'jenis' => "LAB{$labId}-{$penanda->id}", 'gambar' => '']);
        });
    }

    public static function gambar(?string $nama): ?string
    {
        return $nama ? static::query()->where('nama', $nama)->value('gambar') : null;
    }
}
