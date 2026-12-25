<?php

use App\Models\Role;
use App\Models\Store;
use App\Models\User;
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
    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $roleId = '';

    public string $storeId = '';

    public string $password = '';

    public string $password_confirmation = '';

    /**
     * Validate the user form.
     */
    protected function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')
                    ->ignore($this->userId),
            ],
            'roleId' => [
                'required',
                'integer',
                Rule::exists('roles', 'id')
                    ->whereIn('slug', ['admin', 'cashier']),
            ],
            'storeId' => [
                'required',
                'integer',
                Rule::exists('stores', 'id')
                    ->where('is_active', true),
            ],
            'password' => $this->userId === null
                ? ['required', 'string', 'min:8', 'confirmed']
                : ['nullable'],
        ];
    }

    /**
     * Create or update an Admin or Cashier.
     */
    public function save(): void
    {
        Gate::authorize('manage-users');

        $this->name = trim($this->name);
        $this->email = trim($this->email);

        $validated = $this->validate();

        if ($this->userId !== null) {
            $user = $this->manageableUser($this->userId);

            $emailChanged = $user->email !== $validated['email'];

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->role_id = $validated['roleId'];
            $user->store_id = $validated['storeId'];

            if ($emailChanged) {
                $user->email_verified_at = null;
            }

            $user->save();

            session()->flash(
                'success',
                'Data pengguna berhasil diperbarui.'
            );
        } else {
            User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'role_id' => $validated['roleId'],
                'store_id' => $validated['storeId'],
                'password' => $validated['password'],
                'is_active' => true,
            ]);

            session()->flash(
                'success',
                'Pengguna berhasil ditambahkan.'
            );
        }

        $this->resetForm();
        $this->resetPage();
    }

    /**
     * Find a user that can be managed through this page.
     */
    private function manageableUser(int $id): User
    {
        return User::query()
            ->whereHas('role', function ($query) {
                $query->whereIn('slug', ['admin', 'cashier']);
            })
            ->findOrFail($id);
    }

    #[Locked]
    public ?int $statusUserId = null;

    #[Locked]
    public bool $targetStatus = false;

    /**
     * Open the status confirmation modal.
     */
    public function confirmStatusChange(int $id): void
    {
        Gate::authorize('manage-users');

        $user = $this->manageableUser($id);

        $this->statusUserId = $user->id;
        $this->targetStatus = ! $user->is_active;

        $this->dispatch('open-modal', 'confirm-user-status');
    }

    /**
     * Apply the confirmed status change.
     */
    public function updateStatus(): void
    {
        Gate::authorize('manage-users');

        if ($this->statusUserId === null) {
            return;
        }

        $user = $this->manageableUser($this->statusUserId);

        $user->is_active = $this->targetStatus;
        $user->save();

        if ($this->userId === $user->id) {
            $this->resetForm();
        }

        $this->dispatch('close-modal', 'confirm-user-status');

        session()->flash(
            'success',
            $user->is_active
                ? 'Pengguna berhasil diaktifkan.'
                : 'Pengguna berhasil dinonaktifkan.'
        );

        $this->reset('statusUserId', 'targetStatus');
    }

    /**
     * Load an Admin or Cashier into the form.
     */
    public function edit(int $id): void
    {
        Gate::authorize('manage-users');

        $user = $this->manageableUser($id);

        $this->resetForm();

        $this->userId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->roleId = (string) $user->role_id;
        $this->storeId = (string) $user->store_id;
    }

    /**
     * Reset the form to create mode.
     */
    public function resetForm(): void
    {
        $this->reset([
            'userId',
            'name',
            'email',
            'roleId',
            'storeId',
            'password',
            'password_confirmation',
        ]);

        $this->resetValidation();
    }

    /**
     * Render the user list and available form options.
     */
    public function with(): array
    {
        return [
            'statusUser' => $this->statusUserId !== null
                ? $this->manageableUser($this->statusUserId)
                : null,

            'users' => User::query()
                ->with(['role', 'store'])
                ->orderBy('name')
                ->paginate(10),

            'roles' => Role::query()
                ->whereIn('slug', ['admin', 'cashier'])
                ->orderBy('name')
                ->get(),

            'stores' => Store::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ];
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">

    {{-- Page Heading --}}
    <div>
        <h2 class="text-2xl font-semibold text-gray-900">
            Manajemen Pengguna
        </h2>

        <p class="mt-1 text-sm text-gray-600">
            Kelola pengguna dan penugasan role dalam sistem.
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

    {{-- User Form --}}
    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

        <div class="mb-5">
            <h3 class="text-lg font-semibold text-gray-900">
                {{ $userId !== null ? 'Edit Pengguna' : 'Tambah Pengguna' }}
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                {{ $userId !== null
                    ? 'Perbarui identitas dan penugasan pengguna.'
                    : 'Buat akun Admin atau Kasir untuk outlet aktif.' }}
            </p>
        </div>

        <form wire:submit="save" class="space-y-5">

            {{-- Name --}}
            <div>
                <x-input-label for="name" value="Nama Lengkap" />

                <x-text-input
                    wire:model="name"
                    id="name"
                    type="text"
                    class="mt-1 block w-full"
                    placeholder="Masukkan nama lengkap"
                    required
                    maxlength="255"
                />

                <x-input-error
                    :messages="$errors->get('name')"
                    class="mt-2"
                />
            </div>

            {{-- Email --}}
            <div>
                <x-input-label for="email" value="Email" />

                <x-text-input
                    wire:model="email"
                    id="email"
                    type="email"
                    class="mt-1 block w-full"
                    placeholder="Masukkan alamat email"
                    required
                    maxlength="255"
                />

                <x-input-error
                    :messages="$errors->get('email')"
                    class="mt-2"
                />

                @if ($userId !== null)
                    <p class="mt-2 text-xs text-gray-500">
                        Perubahan email memerlukan verifikasi ulang.
                    </p>
                @endif
            </div>

            <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                {{-- Role --}}
                <div>
                    <x-input-label for="roleId" value="Role" />

                    <select
                        wire:model="roleId"
                        id="roleId"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    >
                        <option value="">Pilih role</option>

                        @foreach ($roles as $role)
                            <option value="{{ $role->id }}">
                                {{ $role->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error
                        :messages="$errors->get('roleId')"
                        class="mt-2"
                    />
                </div>

                {{-- Store --}}
                <div>
                    <x-input-label for="storeId" value="Outlet" />

                    <select
                        wire:model="storeId"
                        id="storeId"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    >
                        <option value="">Pilih outlet</option>

                        @foreach ($stores as $store)
                            <option value="{{ $store->id }}">
                                {{ $store->name }}
                            </option>
                        @endforeach
                    </select>

                    <x-input-error
                        :messages="$errors->get('storeId')"
                        class="mt-2"
                    />
                </div>

            </div>

            {{-- Password: Create Mode Only --}}
            @if ($userId === null)
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">

                    <div>
                        <x-input-label
                            for="password"
                            value="Password Awal"
                        />

                        <x-text-input
                            wire:model="password"
                            id="password"
                            type="password"
                            class="mt-1 block w-full"
                            autocomplete="new-password"
                            required
                        />

                        <x-input-error
                            :messages="$errors->get('password')"
                            class="mt-2"
                        />
                    </div>

                    <div>
                        <x-input-label
                            for="password_confirmation"
                            value="Konfirmasi Password"
                        />

                        <x-text-input
                            wire:model="password_confirmation"
                            id="password_confirmation"
                            type="password"
                            class="mt-1 block w-full"
                            autocomplete="new-password"
                            required
                        />
                    </div>

                </div>

                <p class="text-xs text-gray-500">
                    Password minimal 8 karakter. Akun baru berstatus aktif
                    dan belum terverifikasi.
                </p>
            @endif

            {{-- Form Actions --}}
            <div class="flex flex-wrap items-center justify-end gap-3 border-t border-gray-200 pt-5">

                @if ($userId !== null)
                    <x-secondary-button
                        type="button"
                        wire:click="resetForm"
                    >
                        Batal
                    </x-secondary-button>
                @endif

                <x-primary-button
                    wire:loading.attr="disabled"
                    wire:target="save"
                >
                    <span wire:loading.remove wire:target="save">
                        {{ $userId !== null
                            ? 'Simpan Perubahan'
                            : 'Tambah Pengguna' }}
                    </span>

                    <span wire:loading wire:target="save">
                        Menyimpan...
                    </span>
                </x-primary-button>

            </div>
        </form>
    </div>

    {{-- User Table --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">

        <div class="border-b border-gray-200 p-5">
            <h3 class="text-lg font-semibold text-gray-900">
                Daftar Pengguna
            </h3>

            <p class="mt-1 text-sm text-gray-500">
                Seluruh pengguna yang terdaftar dalam sistem.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">

                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Pengguna
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Role
                        </th>

                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Outlet
                        </th>

                        <th class="px-6 py-3 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Status
                        </th>

                        <th class="px-6 py-3 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">
                            Aksi
                        </th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-gray-200 bg-white">

                    @forelse ($users as $user)
                        <tr wire:key="user-{{ $user->id }}">

                            <td class="px-6 py-4">
                                <div class="text-sm font-medium text-gray-900">
                                    {{ $user->name }}
                                </div>

                                <div class="mt-1 text-sm text-gray-500">
                                    {{ $user->email }}
                                </div>
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $user->role?->name ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                {{ $user->store?->name ?? '-' }}
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-center">
                                @if ($user->is_active)
                                    <span class="inline-flex rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-700">
                                        Aktif
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-600">
                                        Nonaktif
                                    </span>
                                @endif
                            </td>

                            <td class="whitespace-nowrap px-6 py-4 text-right">
                                @if (in_array($user->role?->slug, ['admin', 'cashier'], true))
                                    <div class="flex items-center justify-end gap-4">

                                        <button
                                            type="button"
                                            wire:click="edit({{ $user->id }})"
                                            wire:loading.attr="disabled"
                                            class="text-sm font-medium text-indigo-600 hover:text-indigo-800 disabled:opacity-50"
                                        >
                                            Edit
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="confirmStatusChange({{ $user->id }})"
                                            wire:loading.attr="disabled"
                                            class="text-sm font-medium disabled:opacity-50
                                                {{ $user->is_active
                                                    ? 'text-red-600 hover:text-red-800'
                                                    : 'text-green-600 hover:text-green-800' }}"
                                        >
                                            {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>

                                    </div>
                                @else
                                    <span class="text-sm text-gray-400">
                                        -
                                    </span>
                                @endif
                            </td>

                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-12 text-center">
                                <p class="text-sm font-medium text-gray-900">
                                    Belum ada pengguna.
                                </p>
                            </td>
                        </tr>
                    @endforelse

                </tbody>
            </table>
        </div>

        @if ($users->hasPages())
            <div class="border-t border-gray-200 px-6 py-4">
                {{ $users->links() }}
            </div>
        @endif

    </div>

    {{-- User Status Confirmation Modal --}}
    <x-modal name="confirm-user-status" maxWidth="md" focusable>c
        <div class="p-6">
            <h2 class="text-lg font-semibold text-gray-900">
                {{ $targetStatus
                    ? 'Aktifkan Pengguna'
                    : 'Nonaktifkan Pengguna' }}
            </h2>

            <p class="mt-2 text-sm text-gray-600">
                @if ($targetStatus)
                    Akun
                    <span class="font-semibold text-gray-900">
                        {{ $statusUser?->name }}
                    </span>
                    akan diaktifkan kembali.
                @else
                    Akun
                    <span class="font-semibold text-gray-900">
                        {{ $statusUser?->name }}
                    </span>
                    akan dinonaktifkan. Data pengguna dan riwayat
                    transaksi tetap tersimpan.
                @endif
            </p>

            <div class="mt-6 flex justify-end gap-3">
                <x-secondary-button
                    type="button"
                    x-on:click="$dispatch('close-modal', 'confirm-user-status')"
                >
                    Batal
                </x-secondary-button>

                <button
                    type="button"
                    wire:click="updateStatus"
                    wire:loading.attr="disabled"
                    wire:target="updateStatus"
                    class="inline-flex items-center rounded-md px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition disabled:opacity-50
                        {{ $targetStatus
                            ? 'bg-indigo-600 hover:bg-indigo-700'
                            : 'bg-red-600 hover:bg-red-700' }}"
                >
                    {{ $targetStatus ? 'Aktifkan' : 'Nonaktifkan' }}
                </button>
            </div>
        </div>
    </x-modal>

</div>
