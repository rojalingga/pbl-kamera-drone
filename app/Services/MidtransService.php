<?php

namespace App\Services;

use App\Models\Pengembalian;
use App\Models\Sewa;
use Illuminate\Support\Str;
use Midtrans\Config;
use Midtrans\CoreApi;

class MidtransService
{
    private const ORDER_ID_MAX = 50;

    public function __construct()
    {
        Config::$serverKey = config('services.midtrans.server_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production', false);
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }

    public function generateOrderId(Sewa $sewa): string
    {
        return $this->buildOrderId('SEWA', $sewa);
    }

    public function buildOrderId(string $prefix, Sewa $sewa): string
    {
        $suffix = now()->format('YmdHis').strtoupper(Str::random(4));

        $referensi = $sewa->no_sewa ?: strtoupper(substr(str_replace('-', '', (string) $sewa->id), 0, 8));

        $maksReferensi = self::ORDER_ID_MAX - strlen($prefix) - 2 - strlen($suffix);
        $referensi = substr($referensi, 0, max(1, $maksReferensi));

        return $prefix.'-'.$referensi.'-'.$suffix;
    }

    public function generateDendaOrderId(Pengembalian $pengembalian): string
    {
        $sufiks = now()->format('YmdHis').strtoupper(Str::random(4));

        $referensi = $pengembalian->sewa?->no_sewa ?: ('DN'.$pengembalian->id);

        $maksReferensi = self::ORDER_ID_MAX - strlen('DENDA') - 2 - strlen($sufiks);
        $referensi = substr($referensi, 0, max(1, $maksReferensi));

        return 'DENDA-'.$referensi.'-'.$sufiks;
    }

    public function createQrisDendaPayment(Pengembalian $pengembalian, string $orderId): array
    {
        $pengembalian->loadMissing('sewa.customer');

        $customer = $pengembalian->sewa?->customer;

        $params = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $pengembalian->total_denda,
            ],
            'customer_details' => [
                'first_name' => $customer?->nama_lengkap ?? 'Customer',
                'email' => $customer?->email ?? '',
                'phone' => $customer?->no_hp ?? '',
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        return $this->chargeQris($params, $orderId);
    }

    public function createQrisPayment(Sewa $sewa, string $orderId): array
    {
        $customer = $sewa->customer;

        $params = [
            'payment_type' => 'qris',
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => (int) $sewa->total_biaya,
            ],
            'customer_details' => [
                'first_name' => $customer?->nama_lengkap ?? 'Customer',
                'email' => $customer?->email ?? '',
                'phone' => $customer?->no_hp ?? '',
            ],
            'qris' => [
                'acquirer' => 'gopay',
            ],
        ];

        return $this->chargeQris($params, $orderId);
    }

    /**
     * Memanggil Midtrans CoreApi::charge untuk QRIS dengan guard bila serverKey belum dikonfigurasi.
     */
    private function chargeQris(array $params, string $orderId): array
    {
        if (blank(Config::$serverKey)) {
            if (app()->environment('testing')) {
                return [
                    'transaction_id' => 'TEST-TRX-'.strtoupper(Str::random(8)),
                    'order_id' => $orderId,
                    'transaction_status' => 'pending',
                    'qr_string' => 'TEST-QRIS-'.$orderId,
                    'actions' => [
                        ['name' => 'generate-qr-code', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/test/qr-code'],
                    ],
                ];
            }

            throw new \RuntimeException('Konfigurasi payment gateway Midtrans belum diatur. Silakan hubungi administrator.');
        }

        return (array) CoreApi::charge($params);
    }

    public function ambilQrUrl(array $response): ?string
    {
        $tautan = [];

        foreach ($response['actions'] ?? [] as $action) {
            $nama = is_array($action) ? ($action['name'] ?? '') : ($action->name ?? '');
            $tautan[$nama] = is_array($action) ? ($action['url'] ?? null) : ($action->url ?? null);
        }

        return $tautan['generate-qr-code-v2'] ?? $tautan['generate-qr-code'] ?? $response['qr_code_url'] ?? null;
    }

    public function ambilQrString(array $response): ?string
    {
        return $response['qr_string'] ?? null;
    }

    public function verifyWebhookSignature(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey
    ): bool {
        $serverKey = config('services.midtrans.server_key');
        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }
}
