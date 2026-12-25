<?php

use App\Models\CashierShift;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Locked]
    public CashierShift $cashierShift;

    public function mount(CashierShift $cashierShift): void
    {
        $this->cashierShift = CashierShift::query()
            ->where('store_id', auth()->user()->store_id)
            ->with('user:id,name')
            ->findOrFail($cashierShift->id);
    }

    private function formatRupiah(int|float|string|null $amount): string
    {
        if ($amount === null) {
            return '-';
        }

        $sign = $amount < 0 ? '-' : '';

        return $sign.'Rp'.number_format(abs((float) $amount), 0, ',', '.');
    }
};
?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a
                href="{{ route('pos.shifts.history.index') }}"
                wire:navigate
                class="inline-flex items-center gap-2 text-sm font-medium text-gray-500 transition hover:text-indigo-600"
            >
                <svg
                    class="h-4 w-4"
                    fill="none"
                    stroke="currentColor"
                    viewBox="0 0 24 24"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M15 18l-6-6 6-6"
                    />
                </svg>

                Back to Shift History
            </a>

            <h1 class="mt-3 text-2xl font-semibold text-gray-900">
                Cashier Shift Detail
            </h1>

            <p class="mt-1 text-sm text-gray-600">
                Review shift information and cash reconciliation.
            </p>
        </div>
    </div>

    {{-- Shift Detail --}}
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        {{-- Detail Header --}}
        <div class="border-b border-gray-200 px-5 py-6 sm:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <p class="text-sm font-medium uppercase tracking-wider text-gray-500">
                        Cashier Shift
                    </p>

                    <h2 class="mt-2 text-xl font-bold text-gray-900">
                        Shift #{{ $cashierShift->id }}
                    </h2>

                    <p class="mt-2 text-sm text-gray-500">
                        NusaPOS Cash Register Shift
                    </p>
                </div>

                <div>
                    @switch($cashierShift->status)
                        @case(CashierShift::STATUS_OPEN)
                            <span class="inline-flex rounded-full bg-green-100 px-3 py-1.5 text-sm font-medium text-green-700">
                                Open
                            </span>
                            @break

                        @case(CashierShift::STATUS_CLOSED)
                            <span class="inline-flex rounded-full bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700">
                                Closed
                            </span>
                            @break

                        @default
                            <span class="inline-flex rounded-full bg-yellow-100 px-3 py-1.5 text-sm font-medium text-yellow-700">
                                Unknown
                            </span>
                    @endswitch
                </div>
            </div>
        </div>

        {{-- Shift Information --}}
        <div class="border-b border-gray-200 px-5 py-6 sm:px-8">
            <h3 class="mb-4 text-base font-semibold text-gray-900">
                Shift Information
            </h3>

            <div class="grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Cashier
                    </p>

                    <p class="mt-2 text-sm font-medium text-gray-900">
                        {{ $cashierShift->user?->name ?? '-' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Shift Status
                    </p>

                    <p class="mt-2 text-sm font-medium capitalize text-gray-900">
                        {{ $cashierShift->status }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Opened At
                    </p>

                    <p class="mt-2 text-sm font-medium text-gray-900">
                        {{ $cashierShift->opened_at?->format('d F Y, H:i') ?? '-' }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Closed At
                    </p>

                    <p class="mt-2 text-sm font-medium text-gray-900">
                        {{ $cashierShift->closed_at?->format('d F Y, H:i') ?? '-' }}
                    </p>
                </div>
            </div>
        </div>

        {{-- Cash Reconciliation --}}
        <div class="border-b border-gray-200 bg-gray-50 px-5 py-6 sm:px-8">
            <h3 class="text-base font-semibold text-gray-900">
                Cash Reconciliation
            </h3>

            <p class="mt-1 text-sm text-gray-600">
                Compare the expected cash balance with the actual cash counted.
            </p>

            <div class="mt-5 grid grid-cols-1 gap-5 sm:grid-cols-2">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Opening Balance
                    </p>

                    <p class="mt-2 text-lg font-semibold text-gray-900">
                        {{ $this->formatRupiah($cashierShift->opening_balance) }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Expected Balance
                    </p>

                    <p class="mt-2 text-lg font-semibold text-gray-900">
                        {{ $this->formatRupiah($cashierShift->expected_balance) }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Actual Balance
                    </p>

                    <p class="mt-2 text-lg font-semibold text-gray-900">
                        {{ $this->formatRupiah($cashierShift->actual_balance) }}
                    </p>
                </div>

                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">
                        Difference
                    </p>

                    @if ($cashierShift->difference === null)
                        <p class="mt-2 text-lg font-semibold text-gray-500">
                            -
                        </p>
                    @elseif ($cashierShift->difference < 0)
                        <p class="mt-2 text-lg font-semibold text-red-700">
                            {{ $this->formatRupiah($cashierShift->difference) }}
                        </p>

                        <p class="mt-1 text-sm font-medium text-red-700">
                            Cash Shortage
                        </p>
                    @elseif ($cashierShift->difference > 0)
                        <p class="mt-2 text-lg font-semibold text-green-700">
                            {{ $this->formatRupiah($cashierShift->difference) }}
                        </p>

                        <p class="mt-1 text-sm font-medium text-green-700">
                            Cash Surplus
                        </p>
                    @else
                        <p class="mt-2 text-lg font-semibold text-gray-900">
                            {{ $this->formatRupiah($cashierShift->difference) }}
                        </p>

                        <p class="mt-1 text-sm font-medium text-green-700">
                            Cash Balance Matched
                        </p>
                    @endif
                </div>
            </div>
        </div>

        {{-- Closing Notes --}}
        <div class="px-5 py-6 sm:px-8">
            <h3 class="mb-4 text-base font-semibold text-gray-900">
                Closing Notes
            </h3>

            <p class="whitespace-pre-wrap text-sm text-gray-700">{{ $cashierShift->closing_notes ?: '-' }}</p>
        </div>
    </div>
</div>
