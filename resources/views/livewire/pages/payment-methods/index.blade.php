<?php

use App\Models\PaymentMethod;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public ?int $paymentMethodId = null;

    public string $name = '';

    /**
     * Validation rules for payment method form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * Save a new payment method or update an existing one.
     */
    public function save(): void
    {
        Gate::authorize('manage-payment-methods');

        $this->name = trim($this->name);

        $validated = $this->validate();

        $isUpdating = $this->paymentMethodId !== null;

        if ($isUpdating) {
            $paymentMethod = PaymentMethod::findOrFail(
                $this->paymentMethodId
            );

            $paymentMethod->update([
                'name' => $validated['name'],
            ]);

            session()->flash(
                'success',
                'Metode pembayaran berhasil diperbarui.'
            );
        } else {
            $code = Str::slug($validated['name']);

            if ($code === '') {
                $this->addError(
                    'name',
                    'Nama metode pembayaran tidak dapat digunakan.'
                );

                return;
            }

            if (mb_strlen($code) > 50) {
                $this->addError(
                    'name',
                    'Nama metode pembayaran menghasilkan kode lebih dari 50 karakter.'
                );

                return;
            }

            if (PaymentMethod::where('code', $code)->exists()) {
                $this->addError(
                    'name',
                    'Metode pembayaran dengan nama tersebut sudah tersedia atau memiliki kode yang sama.'
                );

                return;
            }

            PaymentMethod::create([
                'name' => $validated['name'],
                'code' => $code,
                'is_active' => true,
            ]);

            session()->flash(
                'success',
                'Metode pembayaran berhasil ditambahkan.'
            );
        }

        $this->resetForm();
    }

    /**
     * Load payment method data into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-payment-methods');

        $paymentMethod = PaymentMethod::findOrFail($id);

        $this->paymentMethodId = $paymentMethod->id;
        $this->name = $paymentMethod->name;

        $this->resetValidation();
    }

    /**
     * Toggle payment method activation status.
     */
    public function toggleStatus(int $id): void
    {
        Gate::authorize('manage-payment-methods');

        $paymentMethod = PaymentMethod::findOrFail($id);

        if ($paymentMethod->is_active) {
            $activePaymentMethodsCount = PaymentMethod::query()
                ->where('is_active', true)
                ->count();

            if ($activePaymentMethodsCount <= 1) {
                session()->flash(
                    'error',
                    'Minimal satu metode pembayaran harus tetap aktif.'
                );

                return;
            }
        }

        $paymentMethod->update([
            'is_active' => ! $paymentMethod->is_active,
        ]);

        session()->flash(
            'success',
            $paymentMethod->is_active
                ? 'Metode pembayaran berhasil diaktifkan.'
                : 'Metode pembayaran berhasil dinonaktifkan.'
        );
    }

    /**
     * Reset the payment method form.
     */
    public function resetForm(): void
    {
        $this->reset([
            'paymentMethodId',
            'name',
        ]);

        $this->resetValidation();
    }

    /**
     * Render payment method list.
     */
    public function with(): array
    {
        return [
            'paymentMethods' => PaymentMethod::query()
                ->withCount('payments')
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Payment Method Management
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Manage payment methods available during checkout.
        </p>
    </div>

    {{-- Flash Messages --}}
    @if (session('success'))
        <div
            class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700"
            role="status"
        >
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div
            class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700"
            role="alert"
        >
            {{ session('error') }}
        </div>
    @endif

    {{-- Payment Method Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $paymentMethodId ? 'Edit Payment Method' : 'Add Payment Method' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Add a payment method or update its display name.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            <div>
                <x-input-label for="name" value="Payment Method Name" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Example: Bank Transfer"
                    required
                    maxlength="100"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            @if (! $paymentMethodId)
                <p class="text-xs text-gray-500">
                    A unique method code will be generated automatically from its name.
                </p>
            @else
                <p class="text-xs text-gray-500">
                    The method code remains unchanged when you edit its name.
                </p>
            @endif

            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                @if ($paymentMethodId)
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
                        {{ $paymentMethodId ? 'Update Payment Method' : 'Add Payment Method' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Saving...
                    </span>
                </x-primary-button>

            </div>
        </form>
    </div>

    {{-- Payment Method Information --}}
    <div class="rounded-xl border border-blue-200 bg-blue-50 p-4">
        <h3 class="text-sm font-semibold text-blue-900">
            Payment Processing Information
        </h3>

        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-blue-800">
            <li>Cash payments use the received amount and calculate change.</li>
            <li>Non-cash payments require a reference number during checkout.</li>
            <li>Transfer and QRIS payments are manually confirmed by the cashier.</li>
            <li>Payment status does not represent automatic bank or payment gateway verification.</li>
            <li>Payment methods cannot be permanently deleted to preserve transaction history.</li>
        </ul>
    </div>

    {{-- Payment Method Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 p-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Payment Methods
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                All registered payment methods.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Payment Method
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Code
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Transactions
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

                    @forelse ($paymentMethods as $paymentMethod)
                        <tr wire:key="payment-method-{{ $paymentMethod->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $paymentMethod->name }}
                                </div>

                                @if ($paymentMethod->code === 'cash')
                                    <div class="mt-1 text-xs text-gray-500">
                                        Cash payment
                                    </div>
                                @else
                                    <div class="mt-1 text-xs text-gray-500">
                                        Non-cash payment
                                    </div>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $paymentMethod->code }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm text-gray-600">
                                {{ $paymentMethod->payments_count }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($paymentMethod->is_active)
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
                                        wire:click="edit({{ $paymentMethod->id }})"
                                        class="text-sm font-medium text-indigo-600 hover:text-indigo-800"
                                    >
                                        Edit
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="toggleStatus({{ $paymentMethod->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="toggleStatus({{ $paymentMethod->id }})"
                                        class="text-sm font-medium disabled:opacity-50 {{ $paymentMethod->is_active ? 'text-red-600 hover:text-red-800' : 'text-green-600 hover:text-green-800' }}"
                                    >
                                        {{ $paymentMethod->is_active ? 'Deactivate' : 'Activate' }}
                                    </button>

                                </div>
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    No payment methods found.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>
    </div>

</div>
