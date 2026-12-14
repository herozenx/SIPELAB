<?php

namespace App\Support;

use App\Models\Permohonan;
use Illuminate\Support\Collection;

/**
 * Agenda Preparasi Contoh Uji (FL/OK/LP/SUB II/8.5.2c), disalin dari sheet "AGND NKRPS NOV" buku sampel Balai.
 * Semua isian berasal dari permohonan: berat contoh = gram per uji x jumlah uji.
 */
final class AgendaPreparasi
{
    public const KODE_FORMULIR = 'FL/OK/LP/SUB II/8.5.2c';

    /**
     * Kolom formulir: [grup, judul, gram per uji, kode parameter]. Judul null = kolom tanpa sub-judul.
     * J, uji biokimia bakteri, dan O tidak punya rumus berat di formulir asli, jadi dibiarkan kosong.
     */
    public const KOLOM = [
        ['J', null, 0, []],
        ['UJI BIOKIMIA BAKTERI', null, 0, []],
        ['KIMIA', 'F', 1, ['F']],
        ['KIMIA', 'H', 5, ['H']],
        ['KIMIA', 'AOZ', 0.5, ['AOZ']],
        ['KIMIA', 'AMOZ', 0.5, ['AMOZ']],
        ['KIMIA', 'AHD', 0.5, ['AHD']],
        ['KIMIA', 'SEM', 0.5, ['SEM']],
        ['KIMIA', 'CAP', 3, ['CAP']],
        ['MIKROBIOLOGI MUTU', 'ALT', 25, ['A']],
        ['MIKROBIOLOGI MUTU', 'E', 25, ['E1', 'E2', 'EK']],
        ['MIKROBIOLOGI MUTU', 'S', 25, ['S']],
        ['MIKROBIOLOGI MUTU', 'VP', 25, ['VP']],
        ['MIKROBIOLOGI MUTU', 'VC', 25, ['VC']],
        ['MIKROBIOLOGI MUTU', 'Sa', 25, ['SA']],
        ['MIKROBIOLOGI MUTU', 'CL', 25, ['C', 'CK']],
        ['MEMBRAN FILTER', 'ETC', 500, ['ENTM']],
        ['MEMBRAN FILTER', 'EC', 500, ['CM']],
        ['MEMBRAN FILTER', 'CL', 500, ['CM']],
        ['O', null, 0, ['O']],
        ['LOGAM BERAT', 'Pb', 150, ['PB']],
        ['LOGAM BERAT', 'Hg', 150, ['HG']],
        ['LOGAM BERAT', 'Cd', 150, ['CD']],
        ['RADIO NUKLIDA', 'Cs-137', 1000, ['CS']],
    ];

    /**
     * Satu baris per produk; nomor dan tanggal hanya di baris pertama tiap permohonan, seperti buku sampel.
     * Nomor dihitung dari semua sampel yang diterima di bulan itu supaya tidak bergeser saat surat tugas lain terbit.
     *
     * @param  Collection<int, Permohonan>  $diterima  semua permohonan bulan itu, urut nomor agenda
     * @return array<int, array{no:?int, tanggal:mixed, kode:string, jenis:string, organ:list<array{0:string,1:bool}>, berat:array<int,string>}>
     */
    public static function baris(Collection $diterima): array
    {
        $baris = [];
        foreach ($diterima->values() as $i => $p) {
            if (! $p->masuk_lab_at) {
                continue; // surat tugas belum terbit
            }
            $produk = $p->produk->isNotEmpty() ? $p->produk : collect([(object) ['id' => null, 'kode' => null, 'nama' => $p->nama_sampel]]);
            foreach ($produk->values() as $n => $pr) {
                $param = $pr->id ? $p->parameter->where('produk_id', $pr->id) : $p->parameter;
                $baris[] = [
                    'no' => $n === 0 ? $i + 1 : null,
                    'tanggal' => $n === 0 ? $p->diterima_at : null,
                    // Seperti buku sampel: produk pertama tanpa akhiran A (.02, .02B, .02C).
                    'kode' => $n === 0 ? (string) $p->kode_sampel : (string) ($pr->kode ?: $p->kode_sampel),
                    'jenis' => mb_strtoupper((string) $pr->nama),
                    // Target Organ (Zoom 10 Des): Jar. Otot, Utuh, dan satu kotak kosong yang diisi sendiri.
                    'organ' => [
                        ['Jar. Otot', (bool) ($pr->organ_otot ?? false)],
                        ['Utuh', (bool) ($pr->organ_utuh ?? false)],
                        [(string) ($pr->organ_lain ?? ''), ($pr->organ_lain ?? null) !== null],
                    ],
                    'berat' => array_map(function (array $k) use ($param) {
                        $gram = $k[2] * $param->whereIn('kode', $k[3])->sum('jumlah');

                        return $gram > 0 ? str_replace('.', ',', (string) $gram) : '';
                    }, self::KOLOM),
                ];
            }
        }

        return $baris;
    }
}
