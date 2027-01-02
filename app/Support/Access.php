<?php

namespace App\Support;

class Access
{
    public const REPORTS = ['sales' => 'Penjualan', 'payments' => 'Pembayaran & piutang', 'production' => 'Produksi',
        'efficiency' => 'Efisiensi Produksi', 'warehouse' => 'Mutasi Gudang', 'inventory' => 'Saldo & stok rendah', 'procurement' => 'Pembelian'];

    public const ROLES = [
        'sales' => 'Admin Penjualan', 'leader' => 'Pimpinan', 'assistant' => 'Asisten Pimpinan',
        'production' => 'Kepala Produksi', 'operator' => 'Operator Produksi',
        'qc' => 'Staf QC', 'warehouse' => 'Kepala Gudang', 'clerk' => 'Petugas Gudang',
        'admin' => 'Admin Sistem',
    ];

    public const PERMISSIONS = [
        'transfers.view' => ['production', 'operator', 'warehouse', 'clerk'],
        'transfers.discrepancy' => ['production', 'warehouse'],
        'schedule.view' => ['production', 'operator', 'qc', 'leader', 'assistant'],
        'schedule.request' => ['production'],
        'workspace.search' => ['sales', 'production', 'operator', 'qc', 'warehouse', 'clerk'],
        'sales.view' => ['sales'],
        'catalog.view' => ['sales'],
        'sales.manage' => ['sales'], 'sales.private' => ['sales'],
        'payments.view' => ['assistant'],
        'payments.verify' => ['sales'],
        'sales.fulfillment' => ['sales', 'warehouse', 'clerk'],
        'sales.ship' => ['clerk'],
        'production.view' => ['production', 'operator', 'qc'],
        'production.print' => ['production', 'operator'],
        'production.history' => ['production', 'operator'],
        'production.manage' => ['production'], 'production.operate' => ['operator'],
        'quality.manage' => ['qc'], 'warehouse.view' => ['warehouse', 'clerk'],
        'warehouse.manage' => ['warehouse'], 'warehouse.execute' => ['clerk'],
        'purchase.view' => ['warehouse', 'clerk', 'assistant'],
        'purchase.financial' => ['warehouse', 'assistant'],
        'purchase.request' => ['warehouse'], 'purchase.approve' => ['assistant'],
        'purchase.communicate' => ['assistant'],
        'prices.view' => ['assistant', 'leader'],
        'prices.propose' => ['assistant'],
        'prices.decide' => ['leader'],
        'pricing.policies' => ['assistant'],
        'reports.view' => ['leader', 'assistant', 'production', 'warehouse'],
        'reports.all' => ['leader', 'assistant'],
        'settings.manage' => ['admin'], 'products.manage' => ['admin'], 'products.write' => ['admin', 'sales'],
    ];

    public static function allows(string $role, string $permission): bool
    {
        return in_array($role, self::PERMISSIONS[$permission] ?? [], true);
    }

    public static function reportModules(string $role): array
    {
        if (self::allows($role, 'reports.all')) {
            return array_keys(self::REPORTS);
        }

        return match ($role) {
            'warehouse' => ['warehouse', 'inventory', 'procurement'],
            'production' => ['production', 'efficiency'],
            default => [],
        };
    }
}
