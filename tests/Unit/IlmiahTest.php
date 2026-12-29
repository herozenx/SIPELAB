<?php

namespace Tests\Unit;

use App\Support\Ilmiah;
use App\Support\Xlsx;
use PHPUnit\Framework\TestCase;

/** 16 Des: nama ilmiah dicetak miring sesuai kaidah di halaman, PDF, dan Excel. */
class IlmiahTest extends TestCase
{
    public function test_nama_ilmiah_dimiringkan_sesuai_kaidah(): void
    {
        $kasus = [
            'Escherichia coli (APM)' => '<i>Escherichia coli</i> (APM)',
            'Salmonella spp.' => '<i>Salmonella</i> spp.',
            'Vibrio parahaemolyticus' => '<i>Vibrio parahaemolyticus</i>',
            'Staphylococcus aureus' => '<i>Staphylococcus aureus</i>',
            'Listeria monocytogenes' => '<i>Listeria monocytogenes</i>',
            'Escherichia coli & Coliform (Air/Es proses UPI)' => '<i>Escherichia coli</i> &amp; <i>Coliform</i> (Air/Es proses UPI)',
            'E. coli dan Coliform' => '<i>E. coli</i> dan <i>Coliform</i>',
            'Salmonella dan Vibrio' => '<i>Salmonella</i> dan <i>Vibrio</i>',
            'Angka Lempeng Total (ALT) Aerob' => 'Angka Lempeng Total (ALT) Aerob',
            'Total Coliform' => 'Total <i>Coliform</i>',
            'Enterococci' => '<i>Enterococci</i>',
            'Cesium (Cs-137)' => '<i>Cesium</i> (Cs-137)',
            'Cesium C-137' => '<i>Cesium C-137</i>',
            'Cesium-137' => '<i>Cesium-137</i>',
            'Histamin' => 'Histamin',
            'SALMONELLA SPP.' => '<i>SALMONELLA</i> SPP.',
            'E.COLI dan e. coli' => '<i>E.COLI</i> dan <i>e. coli</i>',
            'Ir. Budi' => 'Ir. Budi',
            'Vibrio <script>' => '<i>Vibrio</i> &lt;script&gt;',
        ];
        foreach ($kasus as $teks => $harap) {
            $this->assertSame($harap, Ilmiah::html($teks), $teks);
        }
    }

    public function test_excel_memiringkan_nama_ilmiah(): void
    {
        $xml = (new \ReflectionMethod(Xlsx::class, 'teks'))->invoke(null, 'Staphylococcus aureus 2,5 x 10³', false);
        $this->assertStringContainsString('<i/><sz val="11"/><rFont val="Calibri"/><family val="2"/></rPr><t xml:space="preserve">Staphylococcus aureus</t>', $xml);
        $this->assertStringContainsString('<vertAlign val="superscript"/>', $xml);
        $kepala = (new \ReflectionMethod(Xlsx::class, 'teks'))->invoke(null, 'E. coli', true);
        $this->assertStringContainsString('<b/><i/><sz val="12"/>', $kepala);
        $this->assertSame('<t xml:space="preserve">Histamin</t>', (new \ReflectionMethod(Xlsx::class, 'teks'))->invoke(null, 'Histamin', false));
    }
}
