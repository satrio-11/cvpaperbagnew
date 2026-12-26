<?php

namespace App\Support;

class Access
{
    public const REPORTS = ['sales' => 'Penjualan', 'payments' => 'Pembayaran & piutang', 'production' => 'Produksi',
        'warehouse' => 'Mutasi Gudang', 'inventory' => 'Saldo & stok rendah', 'procurement' => 'Pengadaan'];

    public const ROLES = [
        'sales' => 'Admin Penjualan', 'leader' => 'Pimpinan', 'assistant' => 'Asisten Pimpinan',
        'production' => 'Kepala Produksi', 'operator' => 'Operator Produksi',
        'qc' => 'Staf QC', 'warehouse' => 'Kepala Gudang', 'clerk' => 'Petugas Gudang',
        'admin' => 'Admin Sistem',
    ];

    public const PERMISSIONS = [
        'workspace.search' => ['sales', 'production', 'operator', 'qc', 'warehouse', 'clerk'],
        'sales.view' => ['sales'],
        'catalog.view' => ['sales'],
        'sales.manage' => ['sales'], 'sales.private' => ['sales'],
        'payments.view' => ['sales', 'assistant'],
        'payments.verify' => ['sales'],
        'sales.fulfillment' => ['sales', 'warehouse', 'clerk'],
        'production.view' => ['production', 'operator', 'qc'],
        'production.print' => ['production', 'operator'],
        'production.manage' => ['production'], 'production.operate' => ['operator'],
        'production.confirm-material' => ['production', 'operator'],
        'production.schedule.view' => ['sales', 'production', 'operator', 'qc', 'warehouse', 'clerk'],
        'production.schedule.manage' => ['production'],
        'hpp.view' => ['production', 'leader', 'assistant', 'warehouse'],
        'quality.manage' => ['qc'], 'warehouse.view' => ['warehouse', 'clerk'],
        'warehouse.manage' => ['warehouse'], 'warehouse.execute' => ['warehouse', 'clerk'],
        'purchase.view' => ['warehouse', 'clerk', 'assistant'],
        'purchase.financial' => ['warehouse', 'assistant'],
        'purchase.request' => ['warehouse'], 'purchase.approve' => ['assistant'],
        'purchase.communicate' => ['assistant'],
        'prices.manage' => ['assistant'],
        'reports.view' => ['sales', 'leader', 'assistant', 'production', 'warehouse'],
        'reports.all' => ['leader', 'assistant'],
        'settings.manage' => ['admin'], 'products.manage' => ['admin'],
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
            'sales' => ['sales', 'payments'],
            'warehouse' => ['warehouse', 'inventory', 'procurement'],
            'production' => ['production'],
            default => [],
        };
    }
}
