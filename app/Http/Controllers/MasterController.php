<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Access;
use App\Support\CatalogPdf;
use App\Support\MaterialRecommendation;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public function catalog(Request $r)
    {
        Gate::authorize('catalog.view');
        $filters = $r->validate(['q' => 'nullable|string|max:100', 'filter' => 'nullable|in:available',
            'category' => ['nullable', Rule::in(array_keys(Item::CATALOG_GROUPS))]]);
        $items = $this->catalogItems($filters)->paginate(9)->withQueryString();
        $choices = $r->user()->can('sales.manage') ? $this->catalogItems()->get(['id', 'code', 'name']) : collect();

        return view('master.catalog', compact('items', 'choices'));
    }

    public function catalogPdf(Request $r)
    {
        Gate::authorize('sales.manage');
        $data = $r->validate(['scope' => 'required|in:all,filtered,selected', 'q' => 'nullable|string|max:100',
            'filter' => 'nullable|in:available', 'category' => ['nullable', Rule::in(array_keys(Item::CATALOG_GROUPS))],
            'ids' => 'required_if:scope,selected|array|max:250', 'ids.*' => 'integer|distinct']);
        $items = $this->catalogItems($data['scope'] === 'filtered' ? $data : [])
            ->when($data['scope'] === 'selected', fn ($query) => $query->whereKey($data['ids']))->get();
        if ($items->isEmpty()) {
            return redirect()->route('catalog')->withErrors(['catalog' => 'Tidak ada produk aktif untuk pilihan tersebut.']);
        }

        return response(CatalogPdf::render($items), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Katalog_Produk_Paperbag_Abadi_'.today()->toDateString().'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function productPhoto(Item $item)
    {
        $disk = Storage::disk('local');
        abort_unless(Gate::any(['catalog.view', 'products.manage']), 403);
        abort_unless($item->kind === 'product' && $item->photo_path && ($item->active || Gate::allows('products.manage'))
            && $disk->exists($item->photo_path), 404);

        return $disk->response($item->photo_path);
    }

    private function catalogItems(array $filters = []): Builder
    {
        $categories = Item::CATALOG_GROUPS[$filters['category'] ?? '']['categories'] ?? [];

        return Item::where('kind', 'product')->where('active', true)
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($match) => $match
                ->where('name', 'like', '%'.$term.'%')
                ->orWhere('code', 'like', '%'.$term.'%')
                ->orWhere('catalog_metadata->name', 'like', '%'.$term.'%')))
            ->when($categories, fn ($q) => $q->where(function ($match) use ($categories) {
                foreach ($categories as $category) {
                    $match->orWhereJsonContains('catalog_metadata->categories', $category);
                }
            }))
            ->when(($filters['filter'] ?? null) === 'available', fn ($q) => $q->whereRaw('stock > reserved'))
            ->orderByRaw('CASE WHEN photo_path IS NULL THEN 1 ELSE 0 END')->orderBy('name')->orderBy('id');
    }

    private function resource(string $kind): array
    {
        return match ($kind) {
            'customers' => [Customer::class, 'sales.manage', 'Pelanggan'],
            'suppliers' => [Supplier::class, 'warehouse.manage', 'Supplier'],
            'items' => [Item::class, 'warehouse.manage', 'Bahan baku'],
            'products' => [Item::class, 'products.manage', 'Produk standar'],
            'users' => [User::class, 'settings.manage', 'Pengguna'],
            default => abort(404),
        };
    }

    public function index(Request $r, string $kind)
    {
        [$class,$permission,$label] = $this->resource($kind);
        Gate::authorize($permission);
        $rows = $class::query()->when($kind === 'items', fn ($q) => $q->where('kind', 'material'))
            ->when($kind === 'products', fn ($q) => $q->where('kind', 'product'))
            ->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%'))->orderBy('name')->paginate(12)->withQueryString();

        return view('master.index', compact('rows', 'kind', 'label'));
    }

    public function form(string $kind, ?int $id = null)
    {
        [$class,$permission,$label] = $this->resource($kind);
        Gate::authorize($permission);
        $row = $id ? $class::findOrFail($id) : new $class;
        if ($id && in_array($kind, ['items', 'products'])) {
            abort_unless($row->kind === ($kind === 'items' ? 'material' : 'product'), 404);
        }

        return view('master.form', ['kind' => $kind, 'label' => $label, 'row' => $row, 'suppliers' => Supplier::all()]);
    }

    public function save(Request $r, string $kind, ?int $id = null)
    {
        [$class,$permission,$label] = $this->resource($kind);
        Gate::authorize($permission);
        $row = $id ? $class::findOrFail($id) : new $class;
        if ($id && in_array($kind, ['items', 'products'])) {
            abort_unless($row->kind === ($kind === 'items' ? 'material' : 'product'), 404);
        }
        $rules = ['name' => 'required|string|max:150'];
        if (in_array($kind, ['customers', 'suppliers'])) {
            $rules += ['phone' => 'nullable|string|max:40', 'address' => 'nullable|string|max:2000', 'notes' => 'nullable|string|max:2000'];
        }
        if (in_array($kind, ['items', 'products'])) {
            $rules += ['code' => ['required', 'string', 'max:40', Rule::unique('items')->ignore($id)],
                'unit' => $row->exists ? ['sometimes', 'required', Rule::in([$row->unit])] : ($kind === 'products' ? 'required|in:pcs' : 'required|in:pcs,lembar,buah,kg,gram,meter,liter'),
                'material' => 'nullable|string|max:150', 'dimensions' => 'nullable|string|max:100',
                'color' => 'required|in:kraft,cream,navy,white', 'location' => 'required|string|max:150',
                'supplier_id' => 'nullable|exists:suppliers,id'];
        }
        if ($kind === 'items') {
            $rules += ['minimum' => 'required|numeric|decimal:0,3|min:0|max:10000000',
                'target' => 'required|numeric|decimal:0,3|min:0|gte:minimum|max:10000000'];
        }
        if ($kind === 'products') {
            $rules += ['active' => 'sometimes|required|boolean',
                'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:4096|dimensions:max_width=2400,max_height=2400'];
        }
        if ($kind === 'users') {
            $rules += ['email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($id)],
                'role' => ['required', Rule::in(array_keys(Access::ROLES))], 'password' => ($id ? 'nullable' : 'required').'|string|min:10|max:100', 'active' => 'required|boolean'];
        }
        $data = $r->validate($rules);
        if ($kind === 'users') {
            if (empty($data['password'])) {
                unset($data['password']);
            }
            if ($row->id === $r->user()->id && (! $data['active'] || $data['role'] !== 'admin')) {
                return back()->withErrors(['name' => 'Akun Admin Sistem yang sedang digunakan harus tetap aktif.'])->withInput();
            }
        }
        if (in_array($kind, ['items', 'products'])) {
            $data['kind'] = $kind === 'items' ? 'material' : 'product';
        }
        $photo = $data['photo'] ?? null;
        unset($data['photo']);
        $newPhoto = $photo?->store('product-photos', 'local');
        if ($photo && ! $newPhoto) {
            return back()->withInput()->withErrors(['photo' => 'Foto produk gagal disimpan.']);
        }
        try {
            $oldPhoto = DB::transaction(function () use ($row, $data, $kind, $r, $newPhoto) {
                $record = $row->exists ? $row->newQuery()->lockForUpdate()->findOrFail($row->id) : $row;
                $previous = $newPhoto ? $record->photo_path : null;
                $changes = $newPhoto ? $data + ['photo_path' => $newPhoto] : $data;
                $record->fill($changes)->save();
                unset($changes['password']);
                AuditEvent::create(['subject_type' => $kind, 'subject_id' => $record->id, 'action' => 'Master diperbarui', 'data' => $changes, 'user_id' => $r->user()->id]);

                return $previous;
            });
        } catch (\Throwable $e) {
            if ($newPhoto) {
                Storage::disk('local')->delete($newPhoto);
            }
            throw $e;
        }
        if ($oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }

        return redirect()->route('master.index', $kind)->with('success', $label.' tersimpan.');
    }

    public function settings()
    {
        Gate::authorize('settings.manage');

        return view('master.settings', ['settings' => DB::table('settings')->pluck('value', 'key')]);
    }

    public function saveSettings(Request $r)
    {
        Gate::authorize('settings.manage');
        $d = $r->validate(['company_name' => 'required|string|max:150', 'company_address' => 'required|string|max:2000']);
        DB::transaction(function () use ($d, $r) {
            foreach ($d as $k => $v) {
                Settings::put($k, $v);
            }
            AuditEvent::create(['subject_type' => 'settings', 'subject_id' => 0, 'action' => 'Kebijakan diperbarui', 'data' => $d, 'user_id' => $r->user()->id]);
        });

        return back()->with('success', 'Identitas perusahaan tersimpan.');
    }

    public function bomIndex(Request $r)
    {
        Gate::authorize('production.manage');
        $term = $r->validate(['q' => 'nullable|string|max:100'])['q'] ?? null;
        $items = Item::where('kind', 'product')->withCount('bom')
            ->when($term, fn ($q) => $q->where(fn ($match) => $match->where('name', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))
            ->orderBy('name')->paginate(12)->withQueryString();

        return view('master.bom-index', compact('items'));
    }

    public function bom(Item $item)
    {
        Gate::authorize('production.manage');
        abort_unless($item->kind === 'product', 404);

        return view('master.bom', ['item' => $item->load('bom.material'), 'materials' => Item::where('kind', 'material')->get()]);
    }

    public function saveBom(Request $r, Item $item)
    {
        Gate::authorize('production.manage');
        abort_unless($item->kind === 'product', 404);
        $d = $r->validate(['materials' => 'required|array|min:1|max:20', 'materials.*.material_id' => ['required', 'distinct', Rule::exists('items', 'id')->where('kind', 'material')],
            'materials.*.per_unit' => 'required|numeric|decimal:0,5|min:0.00001|max:10000',
            'materials.*.cadangan_persen' => 'nullable|numeric|decimal:0,2|min:0|max:100',
            'materials.*.catatan' => 'nullable|string|max:2000',
            'cocokkan_spesifikasi' => 'nullable|boolean'
        ] + ($r->boolean('cocokkan_spesifikasi') ? MaterialRecommendation::specificationRules('spesifikasi') + [
            'spesifikasi.material_item_id' => 'nullable|integer',
            'spesifikasi.handle_item_id' => 'nullable|integer|different:spesifikasi.material_item_id',
        ] : []));
        $componentIds = collect($d['materials'])->pluck('material_id')->map(fn ($id) => (int) $id);
        foreach (['material_item_id', 'handle_item_id'] as $key) {
            $linked = $d['spesifikasi'][$key] ?? null;
            if ($linked && ! $componentIds->containsStrict((int) $linked)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['spesifikasi.'.$key => 'Pilih barang Gudang yang terdaftar pada kebutuhan per unit.']);
            }
        }
        DB::transaction(function () use ($item, $d, $r) {
            $item = Item::lockForUpdate()->findOrFail($item->id);
            $item->bom()->delete();
            $item->bom()->createMany(array_map(fn ($line) => array_replace($line, [
                'cadangan_persen' => $line['cadangan_persen'] ?? 0,
            ]), $d['materials']));
            $item->update(['bom_updated_at' => now(), 'spesifikasi_bom' => $d['spesifikasi'] ?? null]);
            AuditEvent::create(['subject_type' => 'item', 'subject_id' => $item->id, 'action' => 'BOM standar diperbarui', 'data' => $d, 'user_id' => $r->user()->id]);
        });

        return back()->with('success', 'Kebutuhan bahan per unit tersimpan. SPK yang sudah diterbitkan tidak berubah.');
    }
}
