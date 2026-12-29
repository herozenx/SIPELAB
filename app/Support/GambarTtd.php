<?php

namespace App\Support;

/** Menempatkan gambar tanda tangan di ruang kosong setinggi tetap pada PDF, tanpa mengubah perbandingan ukurannya. */
class GambarTtd
{
    /** Kanvas di layar 480 x 160 piksel; coretan kecil tetap kecil, tidak dibesarkan memenuhi kotak. */
    private const TINGGI_KANVAS = 160;

    private const JARAK = 1.0;

    public static function html(?string $gambar, float $tinggi, float $lebarMaks = 45): string
    {
        $isi = '';
        $ukuran = $gambar ? @getimagesizefromstring((string) base64_decode(substr($gambar, strpos($gambar, ',') + 1))) : false;
        if ($ukuran && $ukuran[0] > 0 && $ukuran[1] > 0) {
            [$w, $h] = $ukuran;
            $skala = min(($tinggi - 2 * self::JARAK) / max($h, self::TINGGI_KANVAS), $lebarMaks / $w);
            $isi = sprintf('<img src="%s" style="width:%.2Fmm;height:%.2Fmm;margin-top:%.2Fmm" alt="">', e($gambar), $w * $skala, $h * $skala, max(0, $tinggi - $h * $skala) / 2);
        }

        return sprintf('<div style="height:%.1Fmm;line-height:0">%s</div>', $tinggi, $isi);
    }
}
