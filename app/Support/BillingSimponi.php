<?php

namespace App\Support;

use App\Models\Dokumen;
use App\Services\Workflow;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Membaca berkas billing SIMPONI (PDF "Bukti Tagihan PNBP" yang diunduh bendahara dari SIMPONI).
 * Zoom 3 Des: bendahara cukup mengunggah PDF-nya; kode billing, nama perusahaan, dan total setoran dibaca otomatis
 * supaya tidak ada salah ketik.
 */
class BillingSimponi
{
    /** @return array{kode: string, nama: string, total: int}|null */
    public static function baca(string $pdf): ?array
    {
        $teks = self::teks($pdf);
        if (! preg_match('/Kode\s*Billing\s*:\s*(\d{15})/u', $teks, $kode)
            || ! preg_match('/Total\s*Setoran\s*:\s*Rp\.?\s*([\d.,]+)/u', $teks, $total)) {
            return null;
        }
        preg_match('/Nama\s*Perusahaan\s*:\s*([^\n]+)/u', $teks, $nama);
        $rupiah = (int) preg_replace('/\D+/', '', preg_replace('/,\d{1,2}$/', '', $total[1]));

        return $rupiah > 0 ? ['kode' => $kode[1], 'nama' => trim($nama[1] ?? ''), 'total' => $rupiah] : null;
    }

    /** Data billing dari dokumen yang sudah diunggah (disimpan di cache per isi berkas). */
    public static function dariDokumen(?Dokumen $d): ?array
    {
        if (! $d || $d->mime !== 'application/pdf') {
            return null;
        }

        return Cache::rememberForever('simponi.'.$d->sha256, function () use ($d) {
            $isi = DB::table('dokumen_isi')->where('dokumen_id', $d->id)->value('isi');
            if ($isi !== null) {
                return self::baca((string) base64_decode($isi));
            }
            $path = Workflow::DIR.'/'.basename($d->stored_name);

            return Storage::disk(Workflow::DISK)->exists($path) ? self::baca((string) Storage::disk(Workflow::DISK)->get($path)) : null;
        });
    }

    /** Teks PDF per baris (urut dari atas), cukup untuk PDF SIMPONI buatan mPDF. */
    public static function teks(string $pdf): string
    {
        $baris = [];
        preg_match_all('/stream\r?\n/', $pdf, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[0] as [$tanda, $pos]) {
            $mulai = $pos + strlen($tanda);
            $akhir = strpos($pdf, 'endstream', $mulai);
            if ($akhir === false) {
                continue;
            }
            $data = rtrim(substr($pdf, $mulai, $akhir - $mulai), "\r\n");
            $isi = @gzuncompress($data);
            if ($isi === false) {
                $isi = str_contains($data, 'BT') ? $data : null;
            }
            if ($isi === null || ! str_contains($isi, 'BT')) {
                continue;
            }
            preg_match_all('/([\d.\-]+)\s+([\d.\-]+)\s+Td\s*(\((?:[^()\\\\]|\\\\.)*\)|<[0-9A-Fa-f\s]*>|\[(?:[^\]\\\\]|\\\\.)*\])\s*T[jJ]/s', $isi, $t, PREG_SET_ORDER);
            foreach ($t as $x) {
                $baris[(string) round((float) $x[2])][] = [(float) $x[1], self::string($x[3])];
            }
        }
        krsort($baris, SORT_NUMERIC);

        return implode("\n", array_map(function ($isi) {
            usort($isi, fn ($a, $b) => $a[0] <=> $b[0]);

            return implode(' ', array_column($isi, 1));
        }, $baris));
    }

    private static function string(string $s): string
    {
        if ($s[0] === '[') {
            preg_match_all('/\((?:[^()\\\\]|\\\\.)*\)|<[0-9A-Fa-f\s]*>/s', $s, $p);

            return implode('', array_map([self::class, 'string'], $p[0]));
        }
        if ($s[0] === '<') {
            $b = (string) hex2bin(preg_replace('/\s+/', '', trim($s, '<>')));
        } else {
            $b = preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3})/', fn ($e) => match ($e[1]) {
                'n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\f", '(', ')', '\\' => $e[1], default => chr(octdec($e[1])),
            }, substr($s, 1, -1));
        }
        // mPDF (Identity-H) menulis 2 byte per huruf, setara UTF-16BE.
        if (strlen($b) % 2 === 0 && strlen($b) > 0 && $b[0] === "\0") {
            return mb_convert_encoding($b, 'UTF-8', 'UTF-16BE');
        }

        return $b;
    }
}
