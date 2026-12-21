<?php

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.onboarding')] class extends Component
{
    public string $name = '';

    public string $code = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public string $timezone = 'Asia/Jakarta';

    /**
     * Validate the store setup form.
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:stores,code'],
            'address' => ['nullable', 'string'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'timezone'],
        ];
    }

    /**
     * Create the initial store and assign it to the Owner.
     */
    public function save(): void
    {
        $this->code = Str::upper(trim($this->code));

        $validated = $this->validate();

        DB::transaction(function () use ($validated): void {
            $owner = User::query()
                ->whereKey(auth()->id())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $owner->hasRole('owner')) {
                abort(403);
            }

            Role::query()
                ->where('slug', 'owner')
                ->lockForUpdate()
                ->firstOrFail();

            if ($owner->store_id !== null) {
                return;
            }

            $store = Store::query()
                ->lockForUpdate()
                ->first();

            if (! $store) {
                $store = Store::create([
                    'name' => $validated['name'],
                    'code' => $validated['code'],
                    'address' => $validated['address'] ?: null,
                    'phone' => $validated['phone'] ?: null,
                    'email' => $validated['email'] ?: null,
                    'timezone' => $validated['timezone'],
                    'is_active' => true,
                ]);
            }

            $owner->update([
                'store_id' => $store->id,
            ]);
        });

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div class="py-12">
    <div class="max-w-3xl mx-auto sm:px-6 lg:px-8">
        <div class="bg-white shadow-sm sm:rounded-lg">
            <div class="p-6 sm:p-8">
                <div class="mb-8">
                    <h1 class="text-2xl font-semibold text-gray-900">
                        Set Up Your Store
                    </h1>

                    <p class="mt-2 text-sm text-gray-600">
                        Set up your initial store profile before accessing the NusaPOS dashboard.
                    </p>
                </div>

                <form wire:submit="save" class="space-y-6">
                    <div>
                        <x-input-label for="name" value="Store Name" />

                        <x-text-input
                            wire:model="name"
                            id="name"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="Example: Toko Sejahtera"
                            required
                        />

                        <x-input-error :messages="$errors->get('name')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="code" value="Store Code" />

                        <x-text-input
                            wire:model="code"
                            id="code"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="Example: TOKO-001"
                            required
                        />

                        <p class="mt-1 text-xs text-gray-500">
                            Use letters, numbers, hyphens, or underscores.
                        </p>

                        <x-input-error :messages="$errors->get('code')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="address" value="Address" />

                        <textarea
                            wire:model="address"
                            id="address"
                            rows="3"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                            placeholder="Enter your store address"
                        ></textarea>

                        <x-input-error :messages="$errors->get('address')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="phone" value="Phone Number" />

                        <x-text-input
                            wire:model="phone"
                            id="phone"
                            type="text"
                            class="mt-1 block w-full"
                            placeholder="Example: 081234567890"
                        />

                        <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="email" value="Store Email" />

                        <x-text-input
                            wire:model="email"
                            id="email"
                            type="email"
                            class="mt-1 block w-full"
                            placeholder="Example: toko@example.com"
                        />

                        <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="timezone" value="Timezone" />

                        <select
                            wire:model="timezone"
                            id="timezone"
                            class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                            required
                        >
                            <option value="Asia/Jakarta">
                                Asia/Jakarta (WIB)
                            </option>

                            <option value="Asia/Makassar">
                                Asia/Makassar (WITA)
                            </option>

                            <option value="Asia/Jayapura">
                                Asia/Jayapura (WIT)
                            </option>
                        </select>

                        <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
                    </div>

                    <div class="flex items-center justify-end pt-4 border-t border-gray-200">
                        <x-primary-button wire:loading.attr="disabled">
                            <span wire:loading.remove>
                                Create Store
                            </span>

                            <span wire:loading>
                                Creating...
                            </span>
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
