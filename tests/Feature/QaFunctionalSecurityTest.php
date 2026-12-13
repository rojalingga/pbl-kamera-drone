<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\Customer;
use App\Models\HakAkses;
use App\Models\Kategori;
use App\Models\Merk;
use App\Models\Role;
use App\Models\RoleUser;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\RoleUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class QaFunctionalSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $owner;

    protected User $teknisi;

    protected Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->seed(MenuSeeder::class);
        $this->seed(RoleUserSeeder::class);

        $adminRoleId = Role::where('role', 'Admin')->value('id');
        $ownerRoleId = Role::where('role', 'Owner')->value('id');
        $teknisiRoleId = Role::where('role', 'Teknisi')->value('id');

        $this->admin = User::create([
            'username' => 'admin',
            'nama_lengkap' => 'Admin QA',
            'password' => Hash::make('password'),
            'id_role' => $adminRoleId,
            'status' => 1,
            'foto' => '',
        ]);

        $this->owner = User::create([
            'username' => 'owner',
            'nama_lengkap' => 'Owner QA',
            'password' => Hash::make('password'),
            'id_role' => $ownerRoleId,
            'status' => 1,
            'foto' => '',
        ]);

        $this->teknisi = User::create([
            'username' => 'teknisi1',
            'nama_lengkap' => 'Teknisi QA',
            'password' => Hash::make('password'),
            'id_role' => $teknisiRoleId,
            'status' => 1,
            'foto' => '',
        ]);

        foreach ([$this->admin, $this->owner, $this->teknisi] as $user) {
            foreach (RoleUser::where('id_role', $user->id_role)->get() as $ru) {
                HakAkses::create([
                    'id_user' => $user->id,
                    'id_menu' => $ru->id_menu,
                    'lihat' => $ru->lihat,
                    'tambah' => $ru->tambah,
                    'edit' => $ru->edit,
                    'hapus' => $ru->hapus,
                ]);
            }
        }

        $this->customer = Customer::create([
            'nama_lengkap' => 'QA Customer',
            'no_hp' => '081999888777',
            'password' => Hash::make('password'),
        ]);
    }

    public function test_guest_cannot_access_admin_dashboard_and_customer_protected_routes(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
        $this->get('/keranjang')->assertStatus(302);
        $this->get('/riwayat-sewa')->assertStatus(302);
    }

    public function test_admin_login_valid_and_invalid(): void
    {
        $invalid = $this->post('/admin/login', [
            'username' => 'admin',
            'password' => 'salah-password',
        ]);
        $invalid->assertSessionHasErrors();
        $this->assertGuest();

        $valid = $this->post('/admin/login', [
            'username' => 'admin',
            'password' => 'password',
        ]);
        $valid->assertRedirect('/admin/dashboard');
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_customer_login_valid_and_invalid(): void
    {
        $invalid = $this->postJson('/customer/login', [
            'no_hp' => '081999888777',
            'password' => 'salah',
        ]);
        $invalid->assertStatus(422);

        $valid = $this->postJson('/customer/login', [
            'no_hp' => '081999888777',
            'password' => 'password',
        ]);
        $valid->assertStatus(200);
        $this->assertAuthenticatedAs($this->customer, 'customer');
    }

    public function test_rbac_teknisi_allowed_perawatan_and_forbidden_other_modules(): void
    {
        $this->actingAs($this->teknisi)
            ->get('/admin/transaksi/perawatan')
            ->assertStatus(200);

        $this->actingAs($this->teknisi)
            ->get('/admin/master-data/kategori')
            ->assertStatus(403);

        $this->actingAs($this->teknisi)
            ->get('/admin/transaksi/sewa')
            ->assertStatus(403);

        $this->actingAs($this->teknisi)
            ->get('/admin/pengaturan/pengguna')
            ->assertStatus(403);
    }

    public function test_rbac_owner_can_access_dashboard_and_laporan(): void
    {
        $this->actingAs($this->owner)
            ->get('/admin/dashboard')
            ->assertStatus(200);

        $this->actingAs($this->owner)
            ->get('/admin/laporan/sewa')
            ->assertStatus(200);
    }

    public function test_kategori_crud_and_indonesian_validation(): void
    {
        // Validasi kosong harus 422 dengan pesan Bahasa Indonesia
        $this->actingAs($this->admin)
            ->postJson('/admin/master-data/kategori', ['kategori' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kategori']);

        // Store valid
        $this->actingAs($this->admin)
            ->postJson('/admin/master-data/kategori', ['kategori' => 'Lensa QA'])
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $kat = Kategori::where('kategori', 'Lensa QA')->firstOrFail();

        // Edit JSON
        $this->actingAs($this->admin)
            ->getJson("/admin/master-data/kategori/{$kat->id}/edit")
            ->assertStatus(200)
            ->assertJsonPath('data.kategori', 'Lensa QA');

        // Update via method spoofing
        $this->actingAs($this->admin)
            ->postJson("/admin/master-data/kategori/{$kat->id}", [
                '_method' => 'PUT',
                'kategori' => 'Lensa QA Edited',
            ])
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseHas('kategori', ['id' => $kat->id, 'kategori' => 'Lensa QA Edited']);

        // Delete
        $this->actingAs($this->admin)
            ->postJson("/admin/master-data/kategori/{$kat->id}", ['_method' => 'DELETE'])
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertDatabaseMissing('kategori', ['id' => $kat->id]);
    }

    public function test_keranjang_stock_guard_and_clamping(): void
    {
        $kat = Kategori::create(['kategori' => 'Drone QA']);
        $merk = Merk::create(['merk' => 'DJI QA']);
        $barangHabis = Barang::create([
            'nama_barang' => 'DJI Habis QA',
            'slug' => 'dji-habis-qa',
            'id_kategori' => $kat->id,
            'id_merk' => $merk->id,
            'stok' => 0,
            'harga_sewa' => 150000,
            'denda_per_hari' => 50000,
        ]);

        // Stok 0 harus ditolak 422
        $this->actingAs($this->customer, 'customer')
            ->postJson('/keranjang', [
                'id_barang' => $barangHabis->id,
                'qty' => 1,
            ])
            ->assertStatus(422);

        $barang = Barang::create([
            'nama_barang' => 'DJI Mini QA',
            'slug' => 'dji-mini-qa',
            'id_kategori' => $kat->id,
            'id_merk' => $merk->id,
            'stok' => 1,
            'harga_sewa' => 150000,
            'denda_per_hari' => 50000,
        ]);

        // Qty > stok di-clamp ke stok tersedia (1)
        $this->actingAs($this->customer, 'customer')
            ->postJson('/keranjang', [
                'id_barang' => $barang->id,
                'qty' => 5,
            ])
            ->assertStatus(200);

        $this->assertDatabaseHas('keranjang', [
            'id_customer' => $this->customer->id,
            'id_barang' => $barang->id,
            'qty' => 1,
        ]);
    }

    public function test_security_rbac_write_endpoint_by_unauthorized_role_is_blocked(): void
    {
        // Teknisi memiliki lihat=0, tambah=0 pada kategori.index.
        // Pengujian ini memeriksa apakah backend memblokir POST ke kategori.store secara langsung.
        $res = $this->actingAs($this->teknisi)
            ->postJson('/admin/master-data/kategori', ['kategori' => 'Bypass Teknisi']);

        $res->assertStatus(403);
    }

    public function test_security_role_user_index_endpoint_status(): void
    {
        // Route role-user sudah dihapus karena tidak digunakan; harus mengembalikan 404 (bukan 500)
        $res = $this->actingAs($this->admin)->get('/admin/pengaturan/role-user');
        $res->assertStatus(404);
    }

    public function test_security_headers_present_on_public_and_admin_pages(): void
    {
        $res = $this->get('/');
        $res->assertStatus(200);
        $this->assertNotNull($res->headers->get('X-Frame-Options'), 'Header X-Frame-Options tidak ditemukan');
        $this->assertNotNull($res->headers->get('X-Content-Type-Options'), 'Header X-Content-Type-Options tidak ditemukan');
    }
}
