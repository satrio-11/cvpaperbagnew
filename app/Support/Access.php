<?php

namespace App\Support;

class Access
{
    public const ROLES = [
        'sales' => 'Admin Penjualan', 'leader' => 'Pimpinan', 'assistant' => 'Asisten Pimpinan',
        'production' => 'Kepala Produksi', 'operator' => 'Operator Produksi',
        'qc' => 'Staf QC', 'warehouse' => 'Kepala Gudang', 'clerk' => 'Petugas Gudang',
        'admin' => 'Admin Sistem',
    ];

    public const PERMISSIONS = [
        'sales.view' => ['sales'],
        'catalog.view' => ['sales', 'production'],
        'sales.manage' => ['sales'], 'sales.private' => ['sales'],
        'sales.fulfillment' => ['sales', 'warehouse', 'clerk'],
        'production.view' => ['production', 'operator', 'qc'],
        'production.print' => ['production', 'operator'],
        'production.manage' => ['production'], 'production.operate' => ['operator'],
        'quality.manage' => ['qc'], 'warehouse.view' => ['warehouse', 'clerk'],
        'warehouse.manage' => ['warehouse'], 'warehouse.execute' => ['warehouse', 'clerk'],
        'purchase.view' => ['warehouse', 'clerk', 'assistant', 'leader'],
        'purchase.financial' => ['warehouse', 'assistant', 'leader'],
        'purchase.request' => ['warehouse', 'assistant'], 'purchase.verify' => ['assistant'],
        'purchase.approve' => ['leader'], 'purchase.communicate' => ['assistant'],
        'price-proposals.view' => ['assistant', 'leader'], 'price-proposals.create' => ['assistant'],
        'price-proposals.decide' => ['leader'],
        'reports.view' => ['sales', 'leader', 'assistant', 'production', 'warehouse'],
        'reports.all' => ['leader', 'assistant'],
        'settings.manage' => ['admin'], 'prices.manage' => ['admin'],
    ];

    public static function allows(string $role, string $permission): bool
    {
        return in_array($role, self::PERMISSIONS[$permission] ?? [], true);
    }

    public static function reportModules(string $role): array
    {
        if (self::allows($role, 'reports.all')) {
            return ['sales', 'production', 'warehouse'];
        }

        return match ($role) {
            'sales', 'production', 'warehouse' => [$role],
            default => [],
        };
    }
}
