<?php

use App\Models\Brand;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $brandId = null;

    public string $name = '';

    public string $description = '';

    public bool $is_active = true;

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Validation rules for brand form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];
    }

    /**
     * Save a new brand or update an existing brand.
     */
    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $this->name = trim($this->name);
        $this->description = trim($this->description);

        $validated = $this->validate();

        Brand::updateOrCreate(
            ['id' => $this->brandId],
            [
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => $this->is_active,
            ]
        );

        session()->flash(
            'success',
            $this->brandId
                ? 'Brand updated successfully.'
                : 'Brand added successfully.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Load brand data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-catalog');

        $brand = Brand::findOrFail($id);

        $this->brandId = $brand->id;
        $this->name = $brand->name;
        $this->description = $brand->description ?? '';
        $this->is_active = $brand->is_active;

        $this->resetValidation();
    }

    /**
     * Toggle brand active status.
     */
    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-catalog');

        $brand = Brand::findOrFail($id);

        $brand->update([
            'is_active' => ! $brand->is_active,
        ]);

        session()->flash(
            'success',
            $brand->is_active
                ? 'Brand activated successfully.'
                : 'Brand deactivated successfully.'
        );
    }

    /**
     * Reset the brand form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'brandId',
            'name',
            'description',
            'is_active',
        ]);

        $this->is_active = true;

        $this->resetValidation();
    }

    /**
     * Render brand list.
     */
    public function with(): array
    {
        $brands = Brand::query()
            ->withCount('products')
            ->when(
                trim($this->search) !== '',
                fn ($query) => $query->where(
                    'name',
                    'like',
                    '%'.trim($this->search).'%'
                )
            )
            ->latest()
            ->paginate(10);

        return [
            'brands' => $brands,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Brand Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage product brands in your store.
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

    {{-- Brand Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $brandId ? 'Edit Brand' : 'Add New Brand' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the brand name and optional description.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Name --}}
            <div>
                <x-input-label for="name" value="Brand Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Samsung"
                    required
                    maxlength="100"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            {{-- Description --}}
            <div>
                <x-input-label for="description" value="Description" />

                <textarea
                    wire:model="description"
                    id="description"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Enter brand description (optional)"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('description')"
                    class="mt-2"
                />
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
                        Active brand
                    </span>
                </label>
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">
                @if ($brandId)
                    <x-secondary-button
                        type="button"
                        wire:click="resetForm"
                    >
                        Cancel
                    </x-secondary-button>
                @endif

                <x-primary-button
                    wire:loading.attr="disabled"
                    wire:target="save"
                >
                    <span wire:loading.remove wire:target="save">
                        {{ $brandId ? 'Update Brand' : 'Add Brand' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>
            </div>
        </form>
    </div>

    {{-- Brand Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Brands
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of all product brands.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search brands..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search brands"
                >
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Brand
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Products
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

                    @forelse ($brands as $brand)
                        <tr wire:key="brand-{{ $brand->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $brand->name }}
                                </div>

                                <div class="mt-1 max-w-xs truncate text-xs text-gray-500">
                                    {{ $brand->description ?: 'No description' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $brand->products_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($brand->is_active)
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
                                        wire:click="edit({{ $brand->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $brand->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleStatus({{ $brand->id }})"
                                        class="text-sm font-medium disabled:opacity-50 {{ $brand->is_active ? 'text-red-600 hover:text-red-800' : 'text-green-600 hover:text-green-800' }}"
                                    >
                                        {{ $brand->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>

                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No brands found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new brand or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($brands->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $brands->links() }}
            </div>
        @endif

    </div>
</div>
