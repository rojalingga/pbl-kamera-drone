<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Barang extends Model
{
    use HasUuids;

    protected $table = 'barang';

    protected $fillable = [
        'nama_barang',
        'slug',
        'id_merk',
        'id_kategori',
        'stok',
        'keterangan',
        'harga_sewa',
        'denda_per_hari',
    ];

    protected static function booted(): void
    {
        static::saving(function (Barang $barang): void {
            if ($barang->isDirty('nama_barang') || blank($barang->slug)) {
                $barang->slug = $barang->generateUniqueSlug();
            }
        });
    }

    private function generateUniqueSlug(): string
    {
        $dasar = Str::slug((string) $this->nama_barang) ?: 'barang';
        $slug = $dasar;
        $urutan = 2;

        while (static::query()
            ->where('slug', $slug)
            ->when($this->exists, fn ($query) => $query->where('id', '!=', $this->getKey()))
            ->exists()) {
            $slug = "{$dasar}-{$urutan}";
            $urutan++;
        }

        return $slug;
    }

    public function merk()
    {
        return $this->belongsTo(Merk::class, 'id_merk');
    }

    public function kategori()
    {
        return $this->belongsTo(Kategori::class, 'id_kategori');
    }

    public function fotos()
    {
        return $this->hasMany(FotoBarang::class, 'id_barang');
    }

    public function riwayatStok()
    {
        return $this->hasMany(RiwayatStok::class, 'id_barang');
    }

    public function sewaDetails()
    {
        return $this->hasMany(SewaDetail::class, 'id_barang');
    }

    public function keranjangs()
    {
        return $this->hasMany(Keranjang::class, 'id_barang');
    }

    public function pengadaanDetails()
    {
        return $this->hasMany(PengadaanBarangDetail::class, 'id_barang');
    }

    public function pembelianUnitDetails()
    {
        return $this->hasMany(PembelianUnitDetail::class, 'id_barang');
    }

    public function perawatanDetails()
    {
        return $this->hasMany(PerawatanDetail::class, 'id_barang');
    }
}
