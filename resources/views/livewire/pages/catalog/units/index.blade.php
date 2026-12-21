<?php

use App\Models\Unit;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public ?int $unitId = null;

    public string $name = '';

    public string $abbreviation = '';

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Validation rules for unit form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50'],
            'abbreviation' => [
                'required',
                'string',
                'max:20',
                Rule::unique('units', 'abbreviation')->ignore($this->unitId),
            ],
        ];
    }

    /**
     * Save a new unit or update an existing unit.
     */
    public function save(): void
    {
        Gate::authorize('manage-catalog');

        $this->name = trim($this->name);
        $this->abbreviation = trim($this->abbreviation);

        $validated = $this->validate();

        Unit::updateOrCreate(
            ['id' => $this->unitId],
            [
                'name' => $validated['name'],
                'abbreviation' => $validated['abbreviation'],
            ]
        );

        session()->flash(
            'success',
            $this->unitId
                ? 'Satuan berhasil diperbarui.'
                : 'Satuan berhasil ditambahkan.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Load unit data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-catalog');

        $unit = Unit::findOrFail($id);

        $this->unitId = $unit->id;
        $this->name = $unit->name;
        $this->abbreviation = $unit->abbreviation;

        $this->resetValidation();
    }

    /**
     * Reset the unit form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'unitId',
            'name',
            'abbreviation',
        ]);

        $this->resetValidation();
    }

    /**
     * Render unit list.
     */
    public function with(): array
    {
        $units = Unit::query()
            ->withCount('products')
            ->when(
                trim($this->search) !== '',
                fn ($query) => $query->where(
                    function ($query) {
                        $search = trim($this->search);

                        $query->where('name', 'like', '%'.$search.'%')
                            ->orWhere('abbreviation', 'like', '%'.$search.'%');
                    }
                )
            )
            ->latest()
            ->paginate(10);

        return [
            'units' => $units,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Unit Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage product units in your store.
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

    {{-- Unit Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $unitId ? 'Edit Unit' : 'Add New Unit' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the unit name and its abbreviation.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Name --}}
            <div>
                <x-input-label for="name" value="Unit Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Kilogram"
                    required
                    maxlength="50"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            {{-- Abbreviation --}}
            <div>
                <x-input-label for="abbreviation" value="Abbreviation" />

                <x-text-input
                    wire:model="abbreviation"
                    id="abbreviation"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: kg"
                    required
                    maxlength="20"
                />

                <x-input-error
                    :messages="$errors->get('abbreviation')"
                    class="mt-2"
                />
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">
                @if ($unitId)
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
                        {{ $unitId ? 'Update Unit' : 'Add Unit' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>
            </div>
        </form>
    </div>

    {{-- Unit Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Units
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of all product units.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search units..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search units"
                >
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Unit
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Abbreviation
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Products
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($units as $unit)
                        <tr wire:key="unit-{{ $unit->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $unit->name }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $unit->abbreviation }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $unit->products_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <button
                                    type="button"
                                    wire:click="edit({{ $unit->id }})"
                                    class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                >
                                    Edit
                                </button>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No units found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new unit or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($units->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $units->links() }}
            </div>
        @endif

    </div>
</div>
