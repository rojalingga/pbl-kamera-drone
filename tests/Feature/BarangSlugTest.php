<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\FotoBarang;
use App\Models\Kategori;
use App\Models\Merk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BarangSlugTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    public function test_store_barang_membuat_slug_dari_nama_barang(): void
    {
        $user = User::factory()->create();
        $merk = Merk::create(['merk' => 'Canon']);
        $kategori = Kategori::create(['kategori' => 'Kamera']);

        $this->actingAs($user)->postJson(route('barang.store'), [
            'nama_barang' => 'Canon EOS R5 Mark II',
            'id_merk' => $merk->id,
            'id_kategori' => $kategori->id,
            'harga_sewa' => 450000,
            'foto' => [UploadedFile::fake()->image('utama.jpg')],
        ])->assertOk()->assertJson(['status' => 'success']);

        $barang = Barang::firstOrFail();

        $this->files = FotoBarang::where('id_barang', $barang->id)
            ->get()
            ->map(fn (FotoBarang $foto): string => public_path('assets/barang/'.$foto->foto))
            ->all();

        $this->assertSame('canon-eos-r5-mark-ii', $barang->slug);
    }

    public function test_update_barang_memperbarui_slug_dari_nama_barang_baru(): void
    {
        $user = User::factory()->create();
        $merk = Merk::create(['merk' => 'Sony']);
        $kategori = Kategori::create(['kategori' => 'Kamera']);

        $this->actingAs($user)->postJson(route('barang.store'), [
            'nama_barang' => 'Kamera Lama',
            'id_merk' => $merk->id,
            'id_kategori' => $kategori->id,
            'harga_sewa' => 100000,
            'foto' => [UploadedFile::fake()->image('utama.jpg')],
        ])->assertOk();

        $barang = Barang::firstOrFail();
        $foto = FotoBarang::where('id_barang', $barang->id)->firstOrFail();
        $this->files[] = public_path('assets/barang/'.$foto->foto);

        $this->actingAs($user)->putJson(route('barang.update', $barang->id), [
            'nama_barang' => 'Kamera Baru',
            'id_merk' => $merk->id,
            'id_kategori' => $kategori->id,
            'harga_sewa' => 100000,
            'existing_foto' => [$foto->id],
        ])->assertOk()->assertJson(['status' => 'success']);

        $this->assertSame('kamera-baru', $barang->fresh()->slug);
    }

    public function test_slug_dibuat_unik_untuk_nama_barang_yang_sama(): void
    {
        $barangPertama = Barang::create([
            'nama_barang' => 'Drone DJI',
            'stok' => 1,
            'harga_sewa' => 100000,
        ]);

        $barangKedua = Barang::create([
            'nama_barang' => 'Drone DJI',
            'stok' => 1,
            'harga_sewa' => 100000,
        ]);

        $this->assertSame('drone-dji', $barangPertama->slug);
        $this->assertSame('drone-dji-2', $barangKedua->slug);
    }

    public function test_detail_katalog_diakses_dengan_slug_bukan_uuid(): void
    {
        $barang = Barang::create([
            'nama_barang' => 'Sony Alpha A7 IV',
            'stok' => 1,
            'harga_sewa' => 350000,
        ]);

        $this->get('/katalog/'.$barang->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ProductDetail')
                ->where('barang.slug', 'sony-alpha-a7-iv')
            );

        $this->get('/katalog/'.$barang->id)->assertNotFound();
    }
}
