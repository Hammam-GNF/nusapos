<?php

use App\Models\Category;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $categoryId = null;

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
     * Validation rules for category form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
        ];
    }

    /**
     * Save a new category or update an existing category.
     */
    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $this->name = trim($this->name);

        $validated = $this->validate();

        $baseSlug = Str::slug($validated['name']);

        if ($baseSlug === '') {
            $this->addError(
                'name',
                'The category name must contain a letter or number.'
            );

            return;
        }

        $baseSlug = substr($baseSlug, 0, 110);
        $slug = $baseSlug;
        $counter = 2;

        while (
            Category::query()
                ->where('slug', $slug)
                ->when(
                    $this->categoryId,
                    fn ($query) => $query->where('id', '!=', $this->categoryId)
                )
                ->exists()
        ) {
            $suffix = '-'.$counter;
            $slug = substr($baseSlug, 0, 120 - strlen($suffix)).$suffix;
            $counter++;
        }

        Category::updateOrCreate(
            ['id' => $this->categoryId],
            [
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?: null,
                'is_active' => $this->is_active,
            ]
        );

        session()->flash(
            'success',
            $this->categoryId
                ? 'Category updated successfully.'
                : 'Category added successfully.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Load category data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-catalog');

        $category = Category::findOrFail($id);

        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';
        $this->is_active = $category->is_active;

        $this->resetValidation();
    }

    /**
     * Toggle category active status.
     */
    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-catalog');

        $category = Category::findOrFail($id);

        $category->update([
            'is_active' => ! $category->is_active,
        ]);

        session()->flash(
            'success',
            $category->is_active
                ? 'Category activated successfully.'
                : 'Category deactivated successfully.'
        );
    }

    /**
     * Reset the category form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'categoryId',
            'name',
            'description',
            'is_active',
        ]);

        $this->is_active = true;

        $this->resetValidation();
    }

    /**
     * Render category list.
     */
    public function with(): array
    {
        $categories = Category::query()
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
            'categories' => $categories,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Category Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage product categories in your store.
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

    {{-- Category Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $categoryId ? 'Edit Category' : 'Add New Category' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the category name and optional description.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Name --}}
            <div>
                <x-input-label for="name" value="Category Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Food and Beverages"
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
                    placeholder="Enter category description (optional)"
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
                        Active category
                    </span>
                </label>
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">
                @if ($categoryId)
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
                        {{ $categoryId ? 'Update Category' : 'Add Category' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>
            </div>
        </form>
    </div>

    {{-- Category Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Categories
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of all product categories.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search categories..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search categories"
                >
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Category
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Slug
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

                    @forelse ($categories as $category)
                        <tr wire:key="category-{{ $category->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $category->name }}
                                </div>

                                <div class="mt-1 max-w-xs truncate text-xs text-gray-500">
                                    {{ $category->description ?: 'No description' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $category->slug }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $category->products_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($category->is_active)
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
                                        wire:click="edit({{ $category->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $category->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleStatus({{ $category->id }})"
                                        class="text-sm font-medium disabled:opacity-50 {{ $category->is_active ? 'text-red-600 hover:text-red-800' : 'text-green-600 hover:text-green-800' }}"
                                    >
                                        {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>

                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No categories found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new category or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($categories->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $categories->links() }}
            </div>
        @endif

    </div>
</div>
