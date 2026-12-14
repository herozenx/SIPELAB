<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\AlurUji;
use Tests\TestCase;

/** 14 Des: Super Admin cukup satu; peran Super Admin tidak bisa diberikan lagi ke akun lain. */
class SuperAdminSatuTest extends TestCase
{
    use AlurUji, RefreshDatabase;

    protected bool $seed = true;

    public function test_peran_super_admin_tidak_bisa_diberikan_lagi(): void
    {
        $form = $this->as('superadmin@lab.local')->get('/admin/pengguna')->assertOk()->getContent();
        $this->assertStringNotContainsString('<option value="superadmin" ', preg_replace('/<select id="role".*?<\/select>/s', '', $form));

        $baru = ['nama' => 'Akun Baru', 'email' => 'baru@lab.local', 'password' => 'Rahasia#2026x', 'aktif' => 1];
        $this->as('superadmin@lab.local')->post('/admin/pengguna', $baru + ['role' => 'superadmin'])->assertSessionHasErrors('role');
        $this->assertNull(User::query()->where('email', 'baru@lab.local')->first());

        $op = $this->u('operator@lab.local');
        $this->as('superadmin@lab.local')->put("/admin/pengguna/{$op->id}", ['nama' => $op->nama, 'email' => $op->email, 'role' => 'superadmin', 'aktif' => 1])
            ->assertSessionHasErrors('role');
        $this->assertSame(Role::Operator, $op->fresh()->role);

        // Akun Super Admin yang ada tetap bisa diubah datanya.
        $sa = $this->u('superadmin@lab.local');
        $this->as('superadmin@lab.local')->get("/admin/pengguna?edit={$sa->id}")->assertOk()->assertSee('<option value="superadmin" selected>', false);
        $this->as('superadmin@lab.local')->put("/admin/pengguna/{$sa->id}", ['nama' => 'Super Admin Balai', 'email' => $sa->email, 'role' => 'superadmin', 'aktif' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame('Super Admin Balai', $sa->fresh()->nama);
    }
}
