<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $productId = null;

    public string $name = '';

    public string $sku = '';

    public string $barcode = '';

    public $category_id = null;

    public $brand_id = null;

    public $unit_id = '';

    public string $description = '';

    public $purchase_price = 0;

    public $selling_price = '';

    public $image = null;

    public ?string $currentImage = null;

    public bool $is_active = true;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($this->productId),
            ],
            'barcode' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'barcode')->ignore($this->productId),
            ],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'description' => ['nullable', 'string'],
            'purchase_price' => ['required', 'integer', 'min:0'],
            'selling_price' => ['required', 'integer', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'is_active' => ['boolean'],
        ];
    }

    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $this->name = trim($this->name);
        $this->sku = trim($this->sku);
        $this->barcode = trim($this->barcode);

        $validated = $this->validate();

        $existingProduct = $this->productId
            ? Product::findOrFail($this->productId)
            : null;

        if ($validated['category_id']) {
            $category = Category::findOrFail($validated['category_id']);

            if (
                ! $category->is_active
                && $category->id !== $existingProduct?->category_id
            ) {
                $this->addError(
                    'category_id',
                    'Kategori yang dipilih sedang tidak aktif.'
                );

                return;
            }
        }

        if ($validated['brand_id']) {
            $brand = Brand::findOrFail($validated['brand_id']);

            if (
                ! $brand->is_active
                && $brand->id !== $existingProduct?->brand_id
            ) {
                $this->addError(
                    'brand_id',
                    'Brand yang dipilih sedang tidak aktif.'
                );

                return;
            }
        }

        $oldImage = $existingProduct?->image;
        $newImage = null;

        if ($this->image) {
            $newImage = $this->image->store('products', 'public');
        }

        try {
            DB::transaction(function () use ($validated, $newImage, $oldImage): void {
                Product::updateOrCreate(
                    ['id' => $this->productId],
                    [
                        'name' => $validated['name'],
                        'sku' => $validated['sku'],
                        'barcode' => $validated['barcode'] ?: null,
                        'category_id' => $validated['category_id'] ?: null,
                        'brand_id' => $validated['brand_id'] ?: null,
                        'unit_id' => $validated['unit_id'],
                        'description' => $validated['description'] ?: null,
                        'purchase_price' => $validated['purchase_price'],
                        'selling_price' => $validated['selling_price'],
                        'image' => $newImage ?? $oldImage,
                        'is_active' => $validated['is_active'],
                    ]
                );
            });
        } catch (\Throwable $exception) {
            if ($newImage) {
                Storage::disk('public')->delete($newImage);
            }

            throw $exception;
        }

        if ($newImage && $oldImage) {
            Storage::disk('public')->delete($oldImage);
        }

        session()->flash(
            'success',
            $this->productId
                ? 'Produk berhasil diperbarui.'
                : 'Produk berhasil ditambahkan.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    public function edit(int $id): void
    {
        Gate::authorize('manage-catalog');

        $product = Product::findOrFail($id);

        $this->productId = $product->id;
        $this->name = $product->name;
        $this->sku = $product->sku;
        $this->barcode = $product->barcode ?? '';
        $this->category_id = $product->category_id;
        $this->brand_id = $product->brand_id;
        $this->unit_id = $product->unit_id;
        $this->description = $product->description ?? '';
        $this->purchase_price = $product->purchase_price;
        $this->selling_price = $product->selling_price;
        $this->currentImage = $product->image;
        $this->image = null;
        $this->is_active = $product->is_active;

        $this->resetValidation();
    }

    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-catalog');

        $product = Product::findOrFail($id);

        $product->update([
            'is_active' => ! $product->is_active,
        ]);

        session()->flash(
            'success',
            $product->is_active
                ? 'Produk berhasil diaktifkan.'
                : 'Produk berhasil dinonaktifkan.'
        );
    }

    public function resetForm(): void
    {
        $this->reset([
            'productId',
            'name',
            'sku',
            'barcode',
            'category_id',
            'brand_id',
            'unit_id',
            'description',
            'purchase_price',
            'selling_price',
            'image',
            'currentImage',
            'is_active',
        ]);

        $this->purchase_price = 0;
        $this->selling_price = '';
        $this->is_active = true;

        $this->resetValidation();
    }

    public function with(): array
    {
        $products = Product::query()
            ->with(['category', 'brand', 'unit'])
            ->when(
                trim($this->search) !== '',
                function ($query): void {
                    $search = trim($this->search);

                    $query->where(function ($query) use ($search): void {
                        $query->where('name', 'like', '%'.$search.'%')
                            ->orWhere('sku', 'like', '%'.$search.'%')
                            ->orWhere('barcode', 'like', '%'.$search.'%');
                    });
                }
            )
            ->latest()
            ->paginate(10);

        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $brands = Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $units = Unit::query()
            ->orderBy('name')
            ->get();

        if ($this->productId) {
            $product = Product::with(['category', 'brand'])
                ->find($this->productId);

            if ($product?->category && ! $product->category->is_active) {
                $categories->push($product->category);
            }

            if ($product?->brand && ! $product->brand->is_active) {
                $brands->push($product->brand);
            }
        }

        return [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'units' => $units,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Product Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage products, pricing, and product information.
        </p>
    </div>

    {{-- Flash Message --}}
    @if (session('success'))
        <div
            class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700"
            role="status"
        >
            {{ session('success') }}
        </div>
    @endif

    {{-- Product Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $productId ? 'Edit Product' : 'Add New Product' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter product information and pricing.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                {{-- Product Name --}}
                <div>
                    <x-input-label for="name" value="Product Name" />

                    <x-text-input
                        wire:model="name"
                        id="name"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Example: Mineral Water 600ml"
                        required
                        maxlength="255"
                    />

                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                {{-- SKU --}}
                <div>
                    <x-input-label for="sku" value="SKU" />

                    <x-text-input
                        wire:model="sku"
                        id="sku"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Example: SKU-000001"
                        required
                        maxlength="100"
                    />

                    <x-input-error :messages="$errors->get('sku')" class="mt-2" />
                </div>

                {{-- Barcode --}}
                <div>
                    <x-input-label for="barcode" value="Barcode (Optional)" />

                    <x-text-input
                        wire:model="barcode"
                        id="barcode"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Enter product barcode"
                        maxlength="100"
                    />

                    <x-input-error :messages="$errors->get('barcode')" class="mt-2" />
                </div>

                {{-- Category --}}
                <div>
                    <x-input-label for="category_id" value="Category (Optional)" />

                    <select
                        wire:model="category_id"
                        id="category_id"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">Select category</option>

                        @foreach ($categories as $category)
                            <option value="{{ $category->id }}">
                                {{ $category->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error :messages="$errors->get('category_id')" class="mt-2" />
                </div>

                {{-- Brand --}}
                <div>
                    <x-input-label for="brand_id" value="Brand (Optional)" />

                    <select
                        wire:model="brand_id"
                        id="brand_id"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">Select brand</option>

                        @foreach ($brands as $brand)
                            <option value="{{ $brand->id }}">
                                {{ $brand->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error :messages="$errors->get('brand_id')" class="mt-2" />
                </div>

                {{-- Unit --}}
                <div>
                    <x-input-label for="unit_id" value="Unit" />

                    <select
                        wire:model="unit_id"
                        id="unit_id"
                        required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">Select unit</option>

                        @foreach ($units as $unit)
                            <option value="{{ $unit->id }}">
                                {{ $unit->name }} ({{ $unit->abbreviation }})
                            </option>
                        @endforeach
                    </select>

                    <x-input-error :messages="$errors->get('unit_id')" class="mt-2" />
                </div>

                {{-- Purchase Price --}}
                <div>
                    <x-input-label for="purchase_price" value="Purchase Price (Rp)" />

                    <x-text-input
                        wire:model="purchase_price"
                        id="purchase_price"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="mt-1 block w-full"
                    />

                    <x-input-error :messages="$errors->get('purchase_price')" class="mt-2" />
                </div>

                {{-- Selling Price --}}
                <div>
                    <x-input-label for="selling_price" value="Selling Price (Rp)" />

                    <x-text-input
                        wire:model="selling_price"
                        id="selling_price"
                        type="number"
                        min="0"
                        step="1"
                        required
                        class="mt-1 block w-full"
                    />

                    <x-input-error :messages="$errors->get('selling_price')" class="mt-2" />
                </div>

            </div>

            {{-- Description --}}
            <div>
                <x-input-label for="description" value="Description (Optional)" />

                <textarea
                    wire:model="description"
                    id="description"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Enter product description"
                ></textarea>

                <x-input-error :messages="$errors->get('description')" class="mt-2" />
            </div>

            {{-- Product Image --}}
            <div>
                <x-input-label for="image" value="Product Image (Optional)" />

                <input
                    wire:model="image"
                    id="image"
                    type="file"
                    accept=".jpg,.jpeg,.png,.webp"
                    class="mt-1 block w-full text-sm text-gray-600 file:mr-4 file:rounded-lg file:border-0 file:bg-indigo-50 file:px-4 file:py-2 file:font-medium file:text-indigo-700 hover:file:bg-indigo-100"
                >

                <p class="mt-1 text-xs text-gray-500">
                    JPG, JPEG, PNG, or WebP. Maximum 2 MB.
                </p>

                <x-input-error :messages="$errors->get('image')" class="mt-2" />

                @if ($image && $image->isPreviewable())
                    <div class="mt-3">
                        <p class="mb-2 text-sm text-gray-600">New image preview</p>

                        <img
                            src="{{ $image->temporaryUrl() }}"
                            alt="Product image preview"
                            class="h-28 w-28 rounded-lg border border-gray-200 object-cover"
                        >
                    </div>
                @elseif ($currentImage)
                    <div class="mt-3">
                        <p class="mb-2 text-sm text-gray-600">Current image</p>

                        <img
                            src="{{ Storage::disk('public')->url($currentImage) }}"
                            alt="Current product image"
                            class="h-28 w-28 rounded-lg border border-gray-200 object-cover"
                        >
                    </div>
                @endif
            </div>

            {{-- Status --}}
            <div>
                <label class="inline-flex items-center gap-2">
                    <input
                        wire:model="is_active"
                        type="checkbox"
                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500"
                    >

                    <span class="text-sm text-gray-700">
                        Active product
                    </span>
                </label>
            </div>

            {{-- Form Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">
                @if ($productId)
                    <x-secondary-button
                        type="button"
                        wire:click="resetForm"
                    >
                        Cancel
                    </x-secondary-button>
                @endif

                <x-primary-button
                    wire:loading.attr="disabled"
                    wire:target="save,image"
                >
                    <span wire:loading.remove wire:target="save">
                        {{ $productId ? 'Update Product' : 'Add Product' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>
            </div>

        </form>
    </div>

    {{-- Product Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Products
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of all registered products.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search name, SKU, barcode..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search products"
                >
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Product
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            SKU / Barcode
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Category / Brand
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Unit
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Purchase Price
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Selling Price
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($products as $product)
                        <tr wire:key="product-{{ $product->id }}">

                            <td class="px-6 py-4">
                                <div class="flex items-center gap-3">
                                    @if ($product->image)
                                        <img
                                            src="{{ Storage::disk('public')->url($product->image) }}"
                                            alt="{{ $product->name }}"
                                            class="h-11 w-11 rounded-lg border border-gray-200 object-cover"
                                        >
                                    @else
                                        <div class="flex h-11 w-11 items-center justify-center rounded-lg bg-gray-100 text-xs font-semibold text-gray-400">
                                            N/A
                                        </div>
                                    @endif

                                    <div class="min-w-0">
                                        <p class="max-w-xs truncate text-sm font-medium text-gray-900">
                                            {{ $product->name }}
                                        </p>

                                        <p class="mt-1 max-w-xs truncate text-xs text-gray-500">
                                            {{ $product->description ?: 'No description' }}
                                        </p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                <p class="text-sm text-gray-900">
                                    {{ $product->sku }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500">
                                    {{ $product->barcode ?: 'No barcode' }}
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                <p class="text-sm text-gray-900">
                                    {{ $product->category?->name ?? '-' }}
                                </p>

                                <p class="mt-1 text-xs text-gray-500">
                                    {{ $product->brand?->name ?? '-' }}
                                </p>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $product->unit->abbreviation }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm text-gray-600">
                                Rp{{ number_format($product->purchase_price, 0, ',', '.') }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium text-gray-900">
                                Rp{{ number_format($product->selling_price, 0, ',', '.') }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($product->is_active)
                                    <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-3">
                                    <button
                                        type="button"
                                        wire:click="edit({{ $product->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $product->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleStatus({{ $product->id }})"
                                        class="text-sm font-medium disabled:opacity-50 {{ $product->is_active ? 'text-red-600 hover:text-red-800' : 'text-green-600 hover:text-green-800' }}"
                                    >
                                        {{ $product->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>
                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No products found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new product or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($products->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $products->links() }}
            </div>
        @endif

    </div>
</div>
