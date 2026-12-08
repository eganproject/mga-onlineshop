<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ProductService;
use App\Support\AdminList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    /** Filter "Jenis" di daftar produk. */
    public const TYPE_FILTERS = [
        'bervarian' => 'Bervarian',
        'tanpa-varian' => 'Tanpa varian',
        'grosir' => 'Ada harga grosir',
        'tanpa-harga' => 'Harga belum diisi',
        'gudang-belum' => 'Belum terhubung gudang',
    ];

    public function index(Request $request): View
    {
        $threshold = config('shop.low_stock_threshold');

        $query = Product::with('category')
            ->withCount('variants')
            ->search($request->string('q')->trim()->value() ?: null)
            ->when($request->filled('kategori'), function ($q) use ($request) {
                $category = Category::find($request->integer('kategori'));
                $q->whereIn('category_id', $category ? $category->familyIds() : [0]);
            })
            ->when($request->query('status') === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->when($request->query('status') === 'unggulan', fn ($q) => $q->where('is_featured', true))
            ->when($request->query('status') === 'stok-menipis', fn ($q) => $q->where(fn ($q) => $q
                ->where('stock', '<=', $threshold)
                ->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock', '<=', $threshold))))
            ->when($request->query('status') === 'stok-habis', fn ($q) => $q->where('stock', 0))
            ->when($request->query('jenis') === 'bervarian', fn ($q) => $q->where('has_variants', true))
            ->when($request->query('jenis') === 'tanpa-varian', fn ($q) => $q->where('has_variants', false))
            ->when($request->query('jenis') === 'grosir', fn ($q) => $q->wholesale())
            ->when($request->query('jenis') === 'tanpa-harga', fn ($q) => $q->where('price', '<=', 0))
            // Belum terhubung ke SKU gudang (warehouse29): produk tanpa varian tanpa warehouse_sku, atau ada varian aktif tanpa warehouse_sku.
            ->when($request->query('jenis') === 'gudang-belum', fn ($q) => $q->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('has_variants', false)->whereNull('warehouse_sku'))
                ->orWhere(fn ($q) => $q->where('has_variants', true)->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereNull('warehouse_sku')))));

        AdminList::sort($query, $request, [
            'nama' => 'name',
            'harga' => 'price',
            'stok' => 'stock',
            'terbaru' => fn ($q, $dir) => $q->orderBy('created_at', $dir)->orderBy('id', $dir),
        ], '-terbaru');

        $products = AdminList::paginate($query, $request);

        return view('admin.products.index', [
            'products' => $products,
            'categories' => $this->categoryOptions(),
            'types' => self::TYPE_FILTERS,
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => (new Product(['is_active' => true, 'weight' => 100]))->setRelation('videos', collect()),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = $this->products->save(new Product, $request->validated(), $request->file('images', []), $request->file('videos', []));

        return redirect()->route('admin.products.edit', $product)->with('success', 'Produk berhasil ditambahkan.');
    }

    public function edit(Product $product): View
    {
        return view('admin.products.form', [
            'product' => $product->load('images', 'variants', 'videos'),
            'categories' => $this->categoryOptions(),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        $product = $this->products->save($product, $request->validated(), $request->file('images', []), $request->file('videos', []));

        return redirect()->route('admin.products.edit', $product)->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $fromEditPage = url()->previous() === route('admin.products.edit', $product);
        $this->products->delete($product);

        return ($fromEditPage ? redirect()->route('admin.products.index') : back())->with('success', 'Produk dihapus.');
    }

    /** Aksi massal dari daftar produk. */
    public function bulk(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['activate', 'deactivate', 'feature', 'unfeature', 'delete'])],
            'ids' => ['required', 'array', 'max:100'],
            'ids.*' => ['integer'],
        ], ['ids.required' => 'Pilih minimal satu produk.']);

        $products = Product::whereKey($data['ids'])->get();

        // Produk tanpa harga (Rp0) tidak ikut diaktifkan supaya tidak bisa dibeli gratis.
        $skipped = $data['action'] === 'activate' ? $products->filter(fn (Product $p) => $p->price < 1) : collect();
        $products = $products->diff($skipped);

        match ($data['action']) {
            'activate' => Product::whereKey($products->modelKeys())->update(['is_active' => true]),
            'deactivate' => Product::whereKey($products->modelKeys())->update(['is_active' => false]),
            'feature' => Product::whereKey($products->modelKeys())->update(['is_featured' => true]),
            'unfeature' => Product::whereKey($products->modelKeys())->update(['is_featured' => false]),
            'delete' => $products->each(fn (Product $p) => $this->products->delete($p)),
        };

        $verb = match ($data['action']) {
            'activate' => 'diaktifkan',
            'deactivate' => 'dinonaktifkan',
            'feature' => 'dijadikan unggulan',
            'unfeature' => 'dihapus dari unggulan',
            'delete' => 'dihapus',
        };
        $redirect = back();

        if ($skipped->isNotEmpty()) {
            $redirect->with('warning', "{$skipped->count()} produk belum punya harga, jadi tidak diaktifkan: ".$skipped->pluck('name')->take(3)->implode(', ').($skipped->count() > 3 ? ', …' : '').'.');
        }

        return $products->isEmpty() ? $redirect : $redirect->with('success', "{$products->count()} produk {$verb}.");
    }

    /** Kategori induk diikuti subkategorinya, untuk dropdown. */
    private function categoryOptions()
    {
        return Category::root()->with('children')->orderBy('sort_order')->orderBy('name')->get()
            ->flatMap(fn (Category $c) => [$c, ...$c->children->each(fn ($child) => $child->setRelation('parent', $c))]);
    }
}
