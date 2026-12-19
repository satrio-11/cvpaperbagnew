<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Access;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public function catalog(Request $r)
    {
        Gate::authorize('catalog.view');
        $items = Item::where('kind', 'product')->when($r->filled('q'), fn ($q) => $q->where('name', 'like', '%'.$r->q.'%'))
            ->when($r->filter === 'available', fn ($q) => $q->whereRaw('stock > reserved'))
            ->orderBy('name')->paginate(9)->withQueryString();

        return view('master.catalog', compact('items'));
    }

    private function resource(string $kind): array
    {
        return match ($kind) {
            'customers' => [Customer::class, 'sales.manage', 'Pelanggan'],
            'suppliers' => [Supplier::class, 'warehouse.manage', 'Supplier'],
            'items' => [Item::class, 'warehouse.manage', 'Bahan baku'],
            'products' => [Item::class, 'prices.manage', 'Produk standar'],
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
                'unit' => 'required|in:pcs,lembar,kg,gram,meter,liter', 'material' => 'nullable|string|max:150', 'dimensions' => 'nullable|string|max:100',
                'color' => 'required|in:kraft,cream,navy,white', 'minimum' => 'required|numeric|decimal:0,3|min:0|max:10000000',
                'target' => 'required|numeric|decimal:0,3|gte:minimum|max:10000000', 'location' => 'required|string|max:150',
                'supplier_id' => 'nullable|exists:suppliers,id'];
        }
        if ($kind === 'products') {
            $rules += ['price' => 'required|integer|min:1|max:100000000'];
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
            if ($row->id === $r->user()->id && (! $data['active'] || $data['role'] !== 'leader')) {
                return back()->withErrors(['name' => 'Akun Pimpinan yang sedang digunakan harus tetap aktif.'])->withInput();
            }
        }
        if (in_array($kind, ['items', 'products'])) {
            $data['kind'] = $kind === 'items' ? 'material' : 'product';
        }
        DB::transaction(function () use ($row, $data, $kind, $r) {
            $row->fill($data)->save();
            $safe = $data;
            unset($safe['password']);
            AuditEvent::create(['subject_type' => $kind, 'subject_id' => $row->id, 'action' => 'Master diperbarui', 'data' => $safe, 'user_id' => $r->user()->id]);
        });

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
        $d = $r->validate(['company_name' => 'required|string|max:150', 'company_address' => 'required|string|max:2000',
            'deposit_percent' => 'required|integer|min:1|max:100', 'custom_price' => 'required|integer|min:1|max:100000000',
            'discount_percent' => 'required|integer|min:0|max:50', 'purchase_limit' => 'required|integer|min:0|max:100000000000']);
        DB::transaction(function () use ($d, $r) {
            foreach ($d as $k => $v) {
                Settings::put($k, $v);
            }
            AuditEvent::create(['subject_type' => 'settings', 'subject_id' => 0, 'action' => 'Kebijakan diperbarui', 'data' => $d, 'user_id' => $r->user()->id]);
        });

        return back()->with('success', 'Kebijakan tersimpan. Snapshot transaksi terdahulu tetap berlaku.');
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
            'materials.*.per_unit' => 'required|numeric|decimal:0,5|min:0.00001|max:10000']);
        DB::transaction(function () use ($item, $d, $r) {
            $item->bom()->delete();
            $item->bom()->createMany($d['materials']);
            AuditEvent::create(['subject_type' => 'item', 'subject_id' => $item->id, 'action' => 'BOM standar diperbarui', 'data' => $d, 'user_id' => $r->user()->id]);
        });

        return back()->with('success', 'Kebutuhan bahan per unit tersimpan. SPK yang sudah diterbitkan tidak berubah.');
    }
}
