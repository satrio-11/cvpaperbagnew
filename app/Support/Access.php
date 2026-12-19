<?php

namespace App\Support;

class Access
{
    public const ROLES = [
        'sales' => 'Admin Penjualan', 'leader' => 'Pimpinan',
        'production' => 'Kepala Produksi', 'operator' => 'Operator Produksi',
        'qc' => 'Staf QC', 'warehouse' => 'Kepala Gudang', 'clerk' => 'Petugas Gudang',
    ];

    public const PERMISSIONS = [
        'sales.view' => ['sales', 'leader'],
        'catalog.view' => ['sales', 'leader', 'production'],
        'sales.manage' => ['sales'], 'sales.private' => ['sales', 'leader'],
        'sales.fulfillment' => ['sales', 'leader', 'warehouse', 'clerk'],
        'production.view' => ['production', 'operator', 'qc', 'leader'],
        'production.print' => ['production', 'operator', 'leader'],
        'production.manage' => ['production'], 'production.operate' => ['operator'],
        'quality.manage' => ['qc'], 'warehouse.view' => ['warehouse', 'clerk', 'leader'],
        'warehouse.manage' => ['warehouse'], 'warehouse.execute' => ['warehouse', 'clerk'],
        'purchase.view' => ['warehouse', 'clerk', 'leader'],
        'purchase.financial' => ['warehouse', 'leader'],
        'reports.view' => ['sales', 'leader', 'production', 'warehouse'],
        'settings.manage' => ['leader'], 'prices.manage' => ['leader'],
    ];

    public static function allows(string $role, string $permission): bool
    {
        return in_array($role, self::PERMISSIONS[$permission] ?? [], true);
    }
}
