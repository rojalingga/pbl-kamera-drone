<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('barang', function (Blueprint $table): void {
            $table->string('slug', 180)->nullable()->unique()->after('nama_barang');
        });

        $used = [];

        DB::table('barang')
            ->select(['id', 'nama_barang'])
            ->orderBy('id')
            ->get()
            ->each(function (object $barang) use (&$used): void {
                $dasar = Str::slug((string) $barang->nama_barang) ?: 'barang';
                $slug = $dasar;
                $urutan = 2;

                while (in_array($slug, $used, true)) {
                    $slug = "{$dasar}-{$urutan}";
                    $urutan++;
                }

                $used[] = $slug;

                DB::table('barang')
                    ->where('id', $barang->id)
                    ->update(['slug' => $slug]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('barang', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
