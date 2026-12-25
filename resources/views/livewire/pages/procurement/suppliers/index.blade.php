<?php

use App\Models\Supplier;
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

    public ?int $supplierId = null;

    public string $name = '';

    public string $contact_person = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public bool $is_active = true;

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Validation rules for supplier form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
        ];
    }

    /**
     * Save a new supplier or update an existing supplier.
     */
    public function save(): void
    {
        Gate::authorize('manage-procurement');

        $this->name = trim($this->name);
        $this->contact_person = trim($this->contact_person);
        $this->phone = trim($this->phone);
        $this->email = trim($this->email);
        $this->address = trim($this->address);

        $validated = $this->validate();

        $attributes = [
            'name' => $validated['name'],
            'contact_person' => $validated['contact_person'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'email' => $validated['email'] ?: null,
            'address' => $validated['address'] ?: null,
            'is_active' => $this->is_active,
        ];

        if ($this->supplierId !== null) {
            Supplier::findOrFail($this->supplierId)->update($attributes);
        } else {
            Supplier::create($attributes);
        }

        session()->flash(
            'success',
            $this->supplierId
                ? 'Supplier updated successfully.'
                : 'Supplier added successfully.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Load supplier data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-procurement');

        $supplier = Supplier::findOrFail($id);

        $this->supplierId = $supplier->id;
        $this->name = $supplier->name;
        $this->contact_person = $supplier->contact_person ?? '';
        $this->phone = $supplier->phone ?? '';
        $this->email = $supplier->email ?? '';
        $this->address = $supplier->address ?? '';
        $this->is_active = $supplier->is_active;

        $this->resetValidation();
    }

    /**
     * Toggle supplier active status.
     */
    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-procurement');

        $supplier = Supplier::findOrFail($id);

        $supplier->update([
            'is_active' => ! $supplier->is_active,
        ]);

        session()->flash(
            'success',
            $supplier->is_active
                ? 'Supplier activated successfully.'
                : 'Supplier deactivated successfully.'
        );
    }

    /**
     * Reset the supplier form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'supplierId',
            'name',
            'contact_person',
            'phone',
            'email',
            'address',
            'is_active',
        ]);

        $this->is_active = true;

        $this->resetValidation();
    }

    /**
     * Render supplier list.
     */
    public function with(): array
    {
        $suppliers = Supplier::query()
            ->withCount('purchases')
            ->when(
                trim($this->search) !== '',
                function ($query) {
                    $search = trim($this->search);

                    $query->where(function ($query) use ($search) {
                        $query->where('name', 'like', '%'.$search.'%')
                            ->orWhere('contact_person', 'like', '%'.$search.'%')
                            ->orWhere('phone', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
                }
            )
            ->latest()
            ->paginate(10);

        return [
            'suppliers' => $suppliers,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Supplier Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage suppliers and their contact information.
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

    {{-- Supplier Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $supplierId ? 'Edit Supplier' : 'Add New Supplier' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter supplier information and contact details.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Supplier Name --}}
            <div>
                <x-input-label for="name" value="Supplier Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: PT Sumber Makmur"
                    required
                    maxlength="255"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            {{-- Contact Person --}}
            <div>
                <x-input-label for="contact_person" value="Contact Person" />

                <x-text-input
                    wire:model="contact_person"
                    id="contact_person"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Budi Santoso"
                    maxlength="255"
                />

                <x-input-error
                    :messages="$errors->get('contact_person')"
                    class="mt-2"
                />
            </div>

            {{-- Phone and Email --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

                {{-- Phone --}}
                <div>
                    <x-input-label for="phone" value="Phone Number" />

                    <x-text-input
                        wire:model="phone"
                        id="phone"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Example: 081234567890"
                        maxlength="30"
                    />

                    <x-input-error
                        :messages="$errors->get('phone')"
                        class="mt-2"
                    />
                </div>

                {{-- Email --}}
                <div>
                    <x-input-label for="email" value="Email Address" />

                    <x-text-input
                        wire:model="email"
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        placeholder="Example: supplier@example.com"
                        maxlength="255"
                    />

                    <x-input-error
                        :messages="$errors->get('email')"
                        class="mt-2"
                    />
                </div>

            </div>

            {{-- Address --}}
            <div>
                <x-input-label for="address" value="Address" />

                <textarea
                    wire:model="address"
                    id="address"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Enter supplier address (optional)"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('address')"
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
                        Active supplier
                    </span>
                </label>
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                @if ($supplierId)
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
                        {{ $supplierId ? 'Update Supplier' : 'Add Supplier' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>

            </div>
        </form>
    </div>

    {{-- Supplier Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">

            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Suppliers
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of all registered suppliers.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search suppliers..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search suppliers"
                >
            </div>

        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Supplier
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Contact Information
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Address
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Purchase Orders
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

                    @forelse ($suppliers as $supplier)
                        <tr wire:key="supplier-{{ $supplier->id }}">

                            {{-- Supplier --}}
                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $supplier->name }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $supplier->contact_person ?: 'No contact person' }}
                                </div>
                            </td>

                            {{-- Contact Information --}}
                            <td class="px-6 py-4">
                                <div class="text-sm text-gray-700">
                                    {{ $supplier->phone ?: 'No phone number' }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $supplier->email ?: 'No email address' }}
                                </div>
                            </td>

                            {{-- Address --}}
                            <td class="px-6 py-4">
                                <div class="max-w-xs truncate text-sm text-gray-600">
                                    {{ $supplier->address ?: 'No address' }}
                                </div>
                            </td>

                            {{-- Purchase Orders --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $supplier->purchases_count }}
                            </td>

                            {{-- Status --}}
                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($supplier->is_active)
                                    <span class="inline-flex rounded-full bg-green-100 px-2.5 py-1 text-xs font-medium text-green-700">
                                        Active
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-600">
                                        Inactive
                                    </span>
                                @endif
                            </td>

                            {{-- Actions --}}
                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-3">

                                    <button
                                        type="button"
                                        wire:click="edit({{ $supplier->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $supplier->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleStatus({{ $supplier->id }})"
                                        class="text-sm font-medium disabled:opacity-50 {{ $supplier->is_active ? 'text-red-600 hover:text-red-800' : 'text-green-600 hover:text-green-800' }}"
                                    >
                                        {{ $supplier->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>

                                </div>
                            </td>

                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No suppliers found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new supplier or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($suppliers->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $suppliers->links() }}
            </div>
        @endif

    </div>
</div>