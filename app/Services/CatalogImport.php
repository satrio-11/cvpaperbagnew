<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogImport
{
    public const DEFAULT_SNAPSHOT = 'docs/katalog/snapshot-tas-kain-murah.json';

    public function read(string $path): array
    {
        try {
            $data = json_decode(ltrim(file_get_contents($path), "\xEF\xBB\xBF"), true, 64, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['catalog' => 'Snapshot JSON tidak terbaca.']);
        }
        Validator::make($data, [
            'schema_version' => 'required|in:1', 'captured_at' => 'required|date',
            'products' => 'required|array|min:1|max:1000',
            'products.*.source_product_id' => 'required|regex:/^[0-9]+$/|distinct',
            'products.*.source_url' => 'required|regex:~^https://taskainmurah\.com/product/[a-z0-9-]+/$~|distinct',
            'products.*.name' => 'required|string|max:150',
            'products.*.category_slugs' => 'required|array|min:1',
            'products.*.category_slugs.*' => 'required|string|max:100',
            'products.*.listed_price_idr' => 'nullable|integer|min:1|max:1000000000',
            'products.*.image_url' => 'nullable|url|max:2000',
        ])->validate();

        return $data;
    }

    public function apply(array $data, User $actor): array
    {
        Gate::forUser($actor)->authorize('products.manage');

        return DB::transaction(function () use ($data, $actor) {
            $counts = ['created' => 0, 'updated' => 0];
            foreach ($data['products'] as $product) {
                $sourceId = 'taskainmurah:'.$product['source_product_id'];
                $item = Item::where('catalog_source_id', $sourceId)->lockForUpdate()->first();
                if (! $item) {
                    $code = 'WEB-'.$product['source_product_id'];
                    if (Item::where('code', $code)->exists()) {
                        throw ValidationException::withMessages(['catalog' => 'Kode '.$code.' sudah digunakan. Tinjau mapping sebelum impor.']);
                    }
                    $item = Item::create(['code' => $code, 'name' => $product['name'], 'kind' => 'product',
                        'unit' => 'pcs', 'price' => 0, 'catalog_source_id' => $sourceId]);
                    $counts['created']++;
                } else {
                    $counts['updated']++;
                }
                // Importer owns only these reference fields, never price/stock/BOM/name overrides.
                $item->update(['catalog_price' => $product['listed_price_idr'], 'catalog_metadata' => array_replace($item->catalog_metadata ?? [], [
                    'source_url' => $product['source_url'], 'name' => $product['name'],
                    'categories' => $product['category_slugs'], 'image_url' => $product['image_url'] ?? null,
                    'image_kind' => str_contains($product['image_url'] ?? '', 'woocommerce-placeholder') ? 'source_placeholder' : 'product_photo_unverified',
                    'captured_at' => $data['captured_at'], 'unit_verification' => 'internal_pcs_requires_review',
                ])]);
            }
            AuditEvent::create(['subject_type' => 'catalog', 'subject_id' => 0, 'action' => 'Snapshot katalog diimpor',
                'data' => $counts + ['captured_at' => $data['captured_at']], 'user_id' => $actor->id]);

            return $counts;
        });
    }
}
