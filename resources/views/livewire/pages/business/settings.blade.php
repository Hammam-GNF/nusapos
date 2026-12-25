<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    public string $name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public string $timezone = 'Asia/Jakarta';

    public function mount(): void
    {
        $store = Auth::user()->store;

        if (! $store) {
            $this->redirectRoute('store.setup', navigate: true);

            return;
        }

        $this->name = $store->name;
        $this->address = $store->address ?? '';
        $this->phone = $store->phone ?? '';
        $this->email = $store->email ?? '';
        $this->timezone = $store->timezone;
    }

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => [
                'required',
                'in:Asia/Jakarta,Asia/Makassar,Asia/Jayapura',
            ],
        ];
    }

    public function save(): void
    {
        Gate::authorize('manage-business-settings');

        $store = Auth::user()->store;

        if (! $store) {
            $this->redirectRoute('store.setup', navigate: true);

            return;
        }

        $validated = $this->validate();

        $store->update([
            'name' => $validated['name'],
            'address' => $validated['address'] ?: null,
            'phone' => $validated['phone'] ?: null,
            'email' => $validated['email'] ?: null,
            'timezone' => $validated['timezone'],
        ]);

        session()->flash(
            'success',
            'Pengaturan bisnis berhasil diperbarui.'
        );
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Pengaturan Bisnis
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Kelola informasi profil toko yang digunakan dalam NusaPOS.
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

    {{-- Business Settings Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Profil Toko
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Perbarui informasi toko dan zona waktu operasional.
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Store Identity --}}
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                {{-- Store Name --}}
                <div>
                    <x-input-label
                        for="name"
                        value="Nama Toko"
                    />

                    <x-text-input
                        wire:model="name"
                        id="name"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Masukkan nama toko"
                        required
                        maxlength="255"
                    />

                    <x-input-error
                        :messages="$errors->get('name')"
                        class="mt-2"
                    />
                </div>

                {{-- Store Code --}}
                <div>
                    <x-input-label
                        for="storeCode"
                        value="Kode Toko"
                    />

                    <x-text-input
                        id="storeCode"
                        type="text"
                        :value="auth()->user()->store?->code"
                        class="mt-1 block w-full cursor-not-allowed bg-gray-50 text-gray-500"
                        readonly
                    />

                    <p class="mt-2 text-xs text-gray-500">
                        Kode toko merupakan identitas tetap dan tidak dapat diubah melalui halaman ini.
                    </p>
                </div>

            </div>

            {{-- Store Address --}}
            <div>
                <x-input-label
                    for="address"
                    value="Alamat Toko"
                />

                <textarea
                    wire:model="address"
                    id="address"
                    rows="3"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Masukkan alamat toko"
                ></textarea>

                <x-input-error
                    :messages="$errors->get('address')"
                    class="mt-2"
                />
            </div>

            {{-- Contact Information --}}
            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                {{-- Phone --}}
                <div>
                    <x-input-label
                        for="phone"
                        value="Nomor Telepon"
                    />

                    <x-text-input
                        wire:model="phone"
                        id="phone"
                        type="text"
                        class="mt-1 block w-full"
                        placeholder="Masukkan nomor telepon"
                        maxlength="30"
                    />

                    <x-input-error
                        :messages="$errors->get('phone')"
                        class="mt-2"
                    />
                </div>

                {{-- Email --}}
                <div>
                    <x-input-label
                        for="email"
                        value="Email Toko"
                    />

                    <x-text-input
                        wire:model="email"
                        id="email"
                        type="email"
                        class="mt-1 block w-full"
                        placeholder="Masukkan alamat email toko"
                        maxlength="255"
                    />

                    <x-input-error
                        :messages="$errors->get('email')"
                        class="mt-2"
                    />
                </div>

            </div>

            {{-- Timezone --}}
            <div>
                <x-input-label
                    for="timezone"
                    value="Zona Waktu"
                />

                <select
                    wire:model="timezone"
                    id="timezone"
                    class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    required
                >
                    <option value="Asia/Jakarta">
                        WIB (Asia/Jakarta)
                    </option>

                    <option value="Asia/Makassar">
                        WITA (Asia/Makassar)
                    </option>

                    <option value="Asia/Jayapura">
                        WIT (Asia/Jayapura)
                    </option>
                </select>

                <x-input-error
                    :messages="$errors->get('timezone')"
                    class="mt-2"
                />
            </div>

            {{-- Form Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                <x-primary-button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="save"
                >
                    <span wire:loading.remove wire:target="save">
                        Simpan Perubahan
                    </span>

                    <span wire:loading wire:target="save">
                        Menyimpan...
                    </span>
                </x-primary-button>

            </div>

        </form>

    </div>

</div>
