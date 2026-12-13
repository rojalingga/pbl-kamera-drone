<?php

namespace App\Http\Middleware;

use App\Models\HakAkses;
use App\Models\Menu;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckMenuPermission
{
    /**
     * Tolak permintaan ke halaman atau aksi yang tidak diizinkan untuk user yang sedang login.
     *
     * Route CRUD (*.store, *.update, *.destroy) dan endpoint pendukung (*.data, *.edit, dll.)
     * dipetakan ke menu induknya (*.index) dan kolom izin yang sesuai (lihat/tambah/edit/hapus).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userId = $request->user()?->id;
        $routeName = $request->route()?->getName();

        if (! $userId || ! $routeName) {
            return $next($request);
        }

        [$menuRouteName, $permissionColumn] = $this->resolveMenuAndPermission($routeName);

        $menu = Menu::where('route_name', $menuRouteName)->first();

        if (! $menu) {
            return $next($request);
        }

        $hakAkses = HakAkses::where('id_user', $userId)
            ->where('id_menu', $menu->id)
            ->first();

        abort_if(
            $hakAkses && (int) $hakAkses->{$permissionColumn} !== 1,
            403,
            'Anda tidak memiliki hak akses untuk membuka halaman atau melakukan aksi ini.'
        );

        return $next($request);
    }

    /**
     * Memetakan nama route ke route_name di tabel `menu` dan kolom izin pada `hak_akses`.
     *
     * @return array{0: string, 1: string}
     */
    private function resolveMenuAndPermission(string $routeName): array
    {
        $specialMap = [
            'perawatan-detail.status' => ['perawatan.index', 'edit'],
            'admin.getHakAkses' => ['hak-akses.index', 'lihat'],
            'admin.updateHakAkses' => ['hak-akses.index', 'edit'],
            'pembayaran.show' => ['sewa.index', 'lihat'],
            'pembayaran.store' => ['sewa.index', 'tambah'],
            'pembayaran.confirm' => ['sewa.index', 'edit'],
            'pembayaran.simulate' => ['sewa.index', 'edit'],
            'pembayaran.showDenda' => ['pengembalian.index', 'lihat'],
            'pembayaran.storeDenda' => ['pengembalian.index', 'tambah'],
        ];

        if (isset($specialMap[$routeName])) {
            return $specialMap[$routeName];
        }

        if (! str_contains($routeName, '.')) {
            return [$routeName, 'lihat'];
        }

        [$prefix, $action] = explode('.', $routeName, 2);

        $permissionColumn = match ($action) {
            'store' => 'tambah',
            'update' => 'edit',
            'destroy' => 'hapus',
            default => 'lihat',
        };

        $targetMenuRoute = $action === 'index' ? $routeName : $prefix.'.index';

        return [$targetMenuRoute, $permissionColumn];
    }
}
