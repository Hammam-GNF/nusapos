<?php

use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $expenseCategoryId = null;

    public string $name = '';

    public string $description = '';

    public string $search = '';

    public string $status = '';

    protected function rules(): array
    {
        $uniqueName = Rule::unique('expense_categories', 'name')
            ->where('store_id', auth()->user()->store_id);

        if ($this->expenseCategoryId !== null) {
            $uniqueName->ignore($this->expenseCategoryId);
        }

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                $uniqueName,
            ],
            'description' => [
                'nullable',
                'string',
                'max:1000',
            ],
        ];
    }

    protected function messages(): array
    {
        return [
            'name.required' => 'Category name is required.',
            'name.string' => 'Category name must be a valid text.',
            'name.max' => 'Category name must not exceed 100 characters.',
            'name.unique' => 'A category with this name already exists for the current store.',

            'description.string' => 'Description must be a valid text.',
            'description.max' => 'Description must not exceed 1000 characters.',
        ];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function save(): void
    {
        Gate::authorize('manage-expenses');

        $this->name = trim($this->name);
        $this->description = trim($this->description);

        $validated = $this->validate();

        $storeId = auth()->user()->store_id;

        if ($this->expenseCategoryId !== null) {
            $category = ExpenseCategory::query()
                ->where('store_id', $storeId)
                ->findOrFail($this->expenseCategoryId);

            $category->update([
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
            ]);

            session()->flash(
                'success',
                'Kategori pengeluaran berhasil diperbarui.'
            );
        } else {
            ExpenseCategory::create([
                'store_id' => $storeId,
                'name' => $validated['name'],
                'description' => $validated['description'] ?: null,
                'is_active' => true,
            ]);

            session()->flash(
                'success',
                'Kategori pengeluaran berhasil ditambahkan.'
            );
        }

        $this->resetForm();
        $this->resetPage();
    }

    public function edit(int $id): void
    {
        Gate::authorize('manage-expenses');

        $category = ExpenseCategory::query()
            ->where('store_id', auth()->user()->store_id)
            ->findOrFail($id);

        $this->expenseCategoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description ?? '';

        $this->resetValidation();
    }

    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-expenses');

        $category = ExpenseCategory::query()
            ->where('store_id', auth()->user()->store_id)
            ->findOrFail($id);

        $category->update([
            'is_active' => ! $category->is_active,
        ]);

        session()->flash(
            'success',
            $category->is_active
                ? 'Kategori pengeluaran berhasil diaktifkan.'
                : 'Kategori pengeluaran berhasil dinonaktifkan.'
        );
    }

    public function resetForm(): void
    {
        $this->reset([
            'expenseCategoryId',
            'name',
            'description',
        ]);

        $this->resetValidation();
    }

    public function with(): array
    {
        Gate::authorize('manage-expenses');

        $categories = ExpenseCategory::query()
            ->where('store_id', auth()->user()->store_id)
            ->withCount('expenses')
            ->when(
                $this->search !== '',
                fn ($query) => $query->where(
                    'name',
                    'like',
                    '%'.trim($this->search).'%'
                )
            )
            ->when(
                in_array($this->status, ['active', 'inactive'], true),
                fn ($query) => $query->where(
                    'is_active',
                    $this->status === 'active'
                )
            )
            ->orderBy('name')
            ->orderBy('id')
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
            Expense Category Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage expense categories for the current store.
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
                {{ $expenseCategoryId ? 'Edit Expense Category' : 'Add Expense Category' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Define categories used to classify store expenses.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            <div>
                <x-input-label
                    for="name"
                    value="Category Name"
                />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Electricity"
                    required
                    maxlength="100"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            <div>
                <x-input-label
                    for="description"
                    value="Description (Optional)"
                />

                <textarea
                    wire:model="description"
                    id="description"
                    rows="3"
                    maxlength="1000"
                    placeholder="Enter a category description"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('description')"
                    class="mt-2"
                />
            </div>

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                @if ($expenseCategoryId)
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
                        {{ $expenseCategoryId ? 'Update Category' : 'Add Category' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>

            </div>
        </form>
    </div>

    {{-- Category List --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 p-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Expense Categories
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Categories registered for the current store.
            </p>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <x-input-label
                        for="search"
                        value="Search Category"
                    />

                    <x-text-input
                        wire:model.live.debounce.300ms="search"
                        id="search"
                        type="search"
                        class="mt-1 block w-full"
                        placeholder="Search by name"
                    />
                </div>

                <div>
                    <x-input-label
                        for="status"
                        value="Status"
                    />

                    <select
                        wire:model.live="status"
                        id="status"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    >
                        <option value="">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Category
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Expenses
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
                        <tr wire:key="expense-category-{{ $category->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $category->name }}
                                </div>

                                @if ($category->description)
                                    <div class="mt-1 text-xs text-gray-500">
                                        {{ $category->description }}
                                    </div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $category->expenses_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($category->is_active)
                                    <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-700">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600">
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
                            <td colspan="4" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No expense categories found.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        @if ($categories->hasPages())
            <div class="border-t border-gray-200 p-5">
                {{ $categories->links() }}
            </div>
        @endif

    </div>

</div>
