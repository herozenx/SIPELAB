<?php

namespace Tests\Feature;

use Tests\TestCase;

class KopSuratTest extends TestCase
{
    public function test_semua_surat_memakai_kop_ori_2026(): void
    {
        foreach (['lhp', 'surat-tugas', 'disposisi', 'bukti-terima', 'bukti-tagihan'] as $surat) {
            $isi = file_get_contents(resource_path("views/pdf/{$surat}.blade.php"));

            $this->assertStringContainsString("@include('pdf._kop')", $isi, "{$surat} belum memakai kop bersama");
        }

        $kop = view('pdf._kop')->render();
        foreach ([
            'KEMENTERIAN KELAUTAN DAN PERIKANAN',
            '>BADAN PENGENDALIAN DAN PENGAWASAN MUTU<',
            '>HASIL KELAUTAN DAN PERIKANAN<',
            'BALAI PENGENDALIAN DAN PENGAWASAN MUTU',
            'HASIL KELAUTAN DAN PERIKANAN SURABAYA II',
            'PUSPA AGRO',
            'href="http://www.kkp.go.id"',
            'href="mailto:bppmhkpsurabaya2@kkp.go.id"',
            'href="mailto:lab.bkiperak@gmail.com"',
            'color:#0000FF',
            'Logo KAN Laboratorium Penguji LP-573-IDN',
        ] as $teks) {
            $this->assertStringContainsString($teks, $kop);
        }
        $this->assertFileExists(public_path('img/logo-kan-lab.png'));
    }
}
