<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** Super Admin menghapus akun di menu Pengguna (3 Des 2026). */
class HapusAkunTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['sipelab.berkas_di_database' => true]);
    }

    private function akunBaru(array $isi = []): User
    {
        return User::query()->create($isi + ['nama' => 'Akun Coba', 'email' => 'coba@lab.local', 'password' => 'Rahasia12345!', 'role' => 'operator']);
    }

    public function test_superadmin_menghapus_akun_tanpa_jejak(): void
    {
        $akun = $this->akunBaru();
        DB::table('sessions')->insert(['id' => 'sesi-coba', 'user_id' => $akun->id, 'payload' => '', 'last_activity' => time()]);

        $this->as('superadmin@lab.local')->get("/admin/pengguna?edit={$akun->id}")->assertOk()->assertSee('Hapus akun');
        $this->as('superadmin@lab.local')->delete("/admin/pengguna/{$akun->id}")->assertRedirect('/admin/pengguna')->assertSessionHas('success');

        $this->assertDatabaseMissing('users', ['id' => $akun->id]);
        $this->assertDatabaseMissing('sessions', ['id' => 'sesi-coba']);
        $this->assertStringContainsString('coba@lab.local', (string) DB::table('audit_log')->where('action', 'USER_HAPUS')->value('detail'));
    }

    public function test_selain_superadmin_ditolak(): void
    {
        $akun = $this->akunBaru();
        foreach (['administrasi', 'admin', 'operator', 'pj', 'pengguna'] as $u) {
            $this->as("{$u}@lab.local")->delete("/admin/pengguna/{$akun->id}")->assertForbidden();
        }
        $this->assertDatabaseHas('users', ['id' => $akun->id]);
    }

    public function test_akun_sendiri_tidak_bisa_dihapus(): void
    {
        $saya = User::query()->where('email', 'superadmin@lab.local')->firstOrFail();
        $this->as('superadmin@lab.local')->get("/admin/pengguna?edit={$saya->id}")->assertOk()->assertDontSee('Hapus akun');
        $this->as('superadmin@lab.local')->delete("/admin/pengguna/{$saya->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $saya->id]);
    }

    public function test_akun_yang_dikirimi_chat_petugas_tidak_bisa_dihapus(): void
    {
        $akun = $this->akunBaru(['role' => 'pengguna_jasa']);
        $thread = DB::table('chat_threads')->insertGetId(['user_id' => $akun->id]);
        DB::table('chat_messages')->insert(['thread_id' => $thread, 'sender_id' => User::query()->where('email', 'admin@lab.local')->value('id'), 'body' => 'Halo']);

        $this->as('superadmin@lab.local')->delete("/admin/pengguna/{$akun->id}")->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['id' => $akun->id]);
        $this->assertDatabaseHas('chat_messages', ['thread_id' => $thread]);
    }

    public function test_akun_yang_punya_jejak_kerja_atau_operator_tidak_bisa_dihapus(): void
    {
        $p = $this->ajukan();
        $this->verifikasi($p);
        $this->bayarLunas($p);
        $this->suratTugas($p);
        $this->ujiSemua($p);
        $this->parafSemua($p);
        $this->periksa($p);
        $this->parafAdmin($p);
        $this->sahkan($p);

        $induk = $this->akunBaru(['email' => 'induk@usaha.test', 'role' => 'pengguna_jasa']);
        $this->akunBaru(['email' => 'anak@usaha.test', 'role' => 'pengguna_jasa', 'induk_id' => $induk->id]);

        foreach (['pengguna@lab.local', 'kimia@lab.local', 'penyelia.kimia@lab.local', 'admin@lab.local', 'pj@lab.local', 'induk@usaha.test'] as $email) {
            $id = User::query()->where('email', $email)->value('id');
            $this->as('superadmin@lab.local')->delete("/admin/pengguna/{$id}")->assertSessionHas('error');
            $this->assertDatabaseHas('users', ['id' => $id]);
        }
        $this->assertSame($induk->id, (int) User::query()->where('email', 'anak@usaha.test')->value('induk_id'));
    }
}
