<?php

use App\Livewire\Actions\Logout;
use Livewire\Volt\Component;

new class extends Component
{
    /**
     * Log the current user out of the application.
     */
    public function logout(Logout $logout): void
    {
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<div
    x-data="{
        name: @js(auth()->user()->name)
    }"
    x-on:profile-updated.window="name = $event.detail.name"
>
    {{-- Account Dropdown --}}
    <x-dropdown align="right" width="48">
        <x-slot name="trigger">
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-md px-2 py-1.5 text-sm font-medium text-gray-700 transition hover:bg-gray-100 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
            >
                {{-- Default Avatar --}}
                <span
                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-sm font-semibold uppercase text-indigo-700"
                    x-text="name.trim().charAt(0)"
                    aria-hidden="true"
                ></span>

                {{-- Account Name --}}
                <span x-text="name"></span>

                {{-- Dropdown Chevron --}}
                <svg
                    class="h-4 w-4 text-gray-500"
                    xmlns="http://www.w3.org/2000/svg"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    aria-hidden="true"
                >
                    <path
                        fill-rule="evenodd"
                        d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.17l3.71-3.94a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z"
                        clip-rule="evenodd"
                    />
                </svg>
            </button>
        </x-slot>

        <x-slot name="content">
            {{-- Profile --}}
            <x-dropdown-link
                :href="route('profile')"
                wire:navigate
            >
                {{ __('Profile') }}
            </x-dropdown-link>

            {{-- Log Out --}}
            <button
                type="button"
                x-on:click="$dispatch('open-modal', 'confirm-logout')"
                class="block w-full px-4 py-2 text-start text-sm leading-5 text-gray-700 transition hover:bg-gray-100 focus:bg-gray-100 focus:outline-none"
            >
                {{ __('Log Out') }}
            </button>
        </x-slot>
    </x-dropdown>

    {{-- Logout Confirmation Modal --}}
    @teleport('body')
        <x-modal name="confirm-logout" maxWidth="md" focusable>
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">
                    {{ __('Confirm Log Out') }}
                </h2>

                <p class="mt-1 text-sm text-gray-600">
                    {{ __('Are you sure you want to log out of NusaPOS?') }}
                </p>

                <div class="mt-6 flex justify-end">
                    <x-secondary-button
                        type="button"
                        x-on:click="$dispatch('close')"
                    >
                        {{ __('Cancel') }}
                    </x-secondary-button>

                    <x-danger-button
                        type="button"
                        class="ms-3"
                        wire:click="logout"
                        wire:loading.attr="disabled"
                        wire:target="logout"
                    >
                        {{ __('Log Out') }}
                    </x-danger-button>
                </div>
            </div>
        </x-modal>
    @endteleport
</div>
