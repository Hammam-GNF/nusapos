<?php

use App\Models\Customer;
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

    public ?int $customerId = null;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $address = '';

    public string $notes = '';

    public ?int $customerToDeleteId = null;

    public string $customerToDeleteName = '';

    /**
     * Reset pagination when search changes.
     */
    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Validation rules for customer form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * Save a new customer or update an existing customer.
     */
    public function save(): void
    {
        Gate::authorize('manage-customers');

        $this->name = trim($this->name);
        $this->phone = trim($this->phone);
        $this->email = trim($this->email);
        $this->address = trim($this->address);
        $this->notes = trim($this->notes);

        $validated = $this->validate();

        $data = [
            'name' => $validated['name'],
            'phone' => $validated['phone'] ?: null,
            'email' => $validated['email'] ?: null,
            'address' => $validated['address'] ?: null,
            'notes' => $validated['notes'] ?: null,
        ];

        $isUpdating = $this->customerId !== null;

        if ($isUpdating) {
            $customer = Customer::findOrFail($this->customerId);
            $customer->update($data);
        } else {
            Customer::create($data);
        }

        session()->flash(
            'success',
            $isUpdating
                ? 'Customer updated successfully.'
                : 'Customer added successfully.'
        );

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Load customer data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-customers');

        $customer = Customer::findOrFail($id);

        $this->customerId = $customer->id;
        $this->name = $customer->name;
        $this->phone = $customer->phone ?? '';
        $this->email = $customer->email ?? '';
        $this->address = $customer->address ?? '';
        $this->notes = $customer->notes ?? '';

        $this->resetValidation();
    }

    /**
     * Open the customer deletion confirmation modal.
     */
    public function confirmDeleteRequest(int $id): void
    {
        Gate::authorize('manage-customers');

        $customer = Customer::findOrFail($id);

        $this->customerToDeleteId = $customer->id;
        $this->customerToDeleteName = $customer->name;

        $this->dispatch('open-modal', 'confirm-customer-deletion');
    }

    /**
     * Delete the selected customer while preserving associated sales.
     */
    public function deleteCustomer(): void
    {
        Gate::authorize('manage-customers');

        if (! $this->customerToDeleteId) {
            return;
        }

        $customer = Customer::findOrFail($this->customerToDeleteId);

        $customer->delete();

        if ($this->customerId === $customer->id) {
            $this->resetForm();
        }

        $this->customerToDeleteId = null;
        $this->customerToDeleteName = '';

        $this->dispatch('close-modal', 'confirm-customer-deletion');

        session()->flash(
            'success',
            'Customer deleted successfully. Transaction history has been preserved.'
        );

        $this->resetPage();
    }

    /**
     * Reset the customer form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'customerId',
            'name',
            'phone',
            'email',
            'address',
            'notes',
        ]);

        $this->resetValidation();
    }

    /**
     * Render customer list.
     */
    public function with(): array
    {
        $search = trim($this->search);

        $customers = Customer::query()
            ->withCount('sales')
            ->when(
                $search !== '',
                fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                })
            )
            ->latest()
            ->paginate(10);

        return [
            'customers' => $customers,
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Customer Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage customer information and customer records.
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

    {{-- Customer Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $customerId ? 'Edit Customer' : 'Add New Customer' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Enter the customer's name and optional contact information.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Name --}}
            <div>
                <x-input-label for="name" value="Customer Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Enter customer name"
                    required
                    maxlength="255"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            {{-- Phone and Email --}}
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">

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

                <div>
                    <x-input-label for="email" value="Email Address" />

                    <x-text-input
                        wire:model="email"
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        placeholder="Example: customer@email.com"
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
                    placeholder="Enter customer address (optional)"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('address')"
                    class="mt-2"
                />
            </div>

            {{-- Notes --}}
            <div>
                <x-input-label for="notes" value="Notes" />

                <textarea
                    wire:model="notes"
                    id="notes"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Additional customer information (optional)"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('notes')"
                    class="mt-2"
                />
            </div>

            {{-- Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                @if ($customerId)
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
                        {{ $customerId ? 'Update Customer' : 'Add Customer' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>

            </div>
        </form>
    </div>

    {{-- Customer Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        {{-- Table Header --}}
        <div class="flex flex-col gap-4 border-b border-gray-200 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-gray-900">
                    Customers
                </h3>

                <p class="mt-1 text-sm text-gray-500">
                    List of registered customers.
                </p>
            </div>

            <div class="w-full sm:max-w-xs">
                <input
                    wire:model.live.debounce.300ms="search"
                    type="search"
                    placeholder="Search name, phone, or email..."
                    class="w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-label="Search customers"
                >
            </div>
        </div>

        {{-- Responsive Table --}}
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Customer
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Contact
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Transactions
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Actions
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($customers as $customer)
                        <tr wire:key="customer-{{ $customer->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $customer->name }}
                                </div>

                                <div class="mt-1 max-w-xs truncate text-xs text-gray-500">
                                    {{ $customer->address ?: 'No address' }}
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                <div class="text-sm text-gray-900">
                                    {{ $customer->phone ?: 'No phone number' }}
                                </div>

                                <div class="mt-1 text-xs text-gray-500">
                                    {{ $customer->email ?: 'No email address' }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $customer->sales_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                <div class="flex items-center justify-end gap-3">

                                    <a
                                        href="{{ route('customers.show', $customer) }}"
                                        wire:navigate
                                        class="text-sm font-medium text-gray-600 hover:text-gray-900"
                                    >
                                        View Detail
                                    </a>

                                    <button
                                        type="button"
                                        wire:click="edit({{ $customer->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="confirmDeleteRequest({{ $customer->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="confirmDeleteRequest({{ $customer->id }})"
                                        class="text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-50"
                                    >
                                        Delete
                                    </button>

                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No customers found.
                                </p>

                                <p class="mt-1 text-sm text-gray-500">
                                    Add a new customer or try another search.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        @if ($customers->hasPages())
            <div class="border-t border-gray-200 px-5 py-4">
                {{ $customers->links() }}
            </div>
        @endif

    </div>

    {{-- Delete Customer Confirmation Modal --}}
    <x-modal name="confirm-customer-deletion" maxWidth="md">
        <form wire:submit="deleteCustomer" class="p-6">

            <div class="flex items-start gap-4">

                <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-red-100">
                    <svg
                        class="h-6 w-6 text-red-600"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M12 9v4m0 4h.01M10.29 3.86l-7.5 13A2 2 0 0 0 4.52 20h14.96a2 2 0 0 0 1.73-3.14l-7.5-13a2 2 0 0 0-3.42 0Z"
                        />
                    </svg>
                </div>

                <div>
                    <h2 class="text-lg font-semibold text-gray-900">
                        Delete Customer
                    </h2>

                    <p class="mt-2 text-sm text-gray-600">
                        Are you sure you want to delete
                        <span class="font-semibold text-gray-900">
                            {{ $customerToDeleteName }}
                        </span>?
                    </p>

                    <p class="mt-2 text-sm text-gray-500">
                        This action cannot be undone. Existing sales history
                        will be preserved, but the customer association
                        will be removed.
                    </p>
                </div>

            </div>

            <div class="mt-6 flex justify-end gap-3 border-t border-gray-100 pt-5">

                <x-secondary-button
                    type="button"
                    x-on:click="$dispatch('close')"
                    wire:loading.attr="disabled"
                    wire:target="deleteCustomer"
                >
                    Cancel
                </x-secondary-button>

                <x-danger-button
                    wire:loading.attr="disabled"
                    wire:target="deleteCustomer"
                >
                    <span wire:loading.remove wire:target="deleteCustomer">
                        Delete Customer
                    </span>

                    <span wire:loading wire:target="deleteCustomer">
                        Deleting...
                    </span>
                </x-danger-button>

            </div>
        </form>
    </x-modal>

</div>
