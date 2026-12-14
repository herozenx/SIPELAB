<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Zoom 10 Des: tombol pangkat x² hanya untuk ALT dan Staphylococcus aureus, tidak di semua parameter. */
class PangkatHasilTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    public function test_tombol_pangkat_hanya_di_alt_dan_staphylococcus_aureus(): void
    {
        $p = $this->ajukan(kode: ['A', 'SA', 'E1', 'H']);
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $id = $p->parameter()->pluck('id', 'kode');

        $mikro = $this->as('mikro@lab.local')->get("/permohonan/{$p->id}")->assertOk()->getContent();
        $this->assertStringContainsString('data-pangkat="hasil-'.$id['A'].'"', $mikro);
        $this->assertStringContainsString('data-pangkat="hasil-'.$id['SA'].'"', $mikro);
        $this->assertStringContainsString('id="hasil-'.$id['E1'].'"', $mikro);
        $this->assertStringNotContainsString('data-pangkat="hasil-'.$id['E1'].'"', $mikro);

        $kimia = $this->as('kimia@lab.local')->get("/permohonan/{$p->id}")->assertOk()->getContent();
        $this->assertStringContainsString('id="hasil-'.$id['H'].'"', $kimia);
        $this->assertStringNotContainsString('data-pangkat=', $kimia);
    }
}
