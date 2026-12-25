<?php

use App\Services\Dashboard\DashboardService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

new #[Layout('layouts.app')] class extends Component
{
    #[Computed]
    public function dashboard(): array
    {
        return app(DashboardService::class)
            ->generate(auth()->user());
    }

    #[Computed]
    public function isCashier(): bool
    {
        return auth()->user()->hasRole('cashier');
    }

    public function rupiah(int|float|string $amount): string
    {
        return 'Rp'.number_format((float) $amount, 0, ',', '.');
    }
}; ?>

<div class="space-y-6 p-4 sm:p-6 lg:p-8">
    {{-- Page header --}}
    <div>
        <h1 class="text-2xl font-semibold text-gray-900">
            Dashboard
        </h1>

        @if ($this->dashboard['store'])
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <p class="text-sm font-medium text-gray-700">
                    {{ $this->dashboard['store']['name'] }}
                </p>

                <span class="text-gray-400" aria-hidden="true">
                    &bull;
                </span>

                <span class="text-sm text-gray-500">
                    {{ $this->dashboard['store']['code'] }}
                </span>
            </div>
        @endif

        <p class="mt-1 text-sm text-gray-600">
            Selamat datang, {{ auth()->user()->name }}.
        </p>
    </div>

    @if (! $this->dashboard['has_active_store'])
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-gray-900">
                Outlet belum tersedia
            </h2>

            <p class="mt-2 text-sm text-gray-600">
                Data dashboard belum dapat ditampilkan karena outlet belum aktif
                atau belum terhubung dengan akun ini.
            </p>
        </div>
    @else
        {{-- Owner and Admin --}}
        @if (! $this->isCashier && $this->dashboard['sales'] !== null)
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">
                    Ringkasan Outlet
                </h2>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Penjualan Bersih Hari Ini
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->rupiah($this->dashboard['sales']['net_sales']) }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Transaksi Hari Ini
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->dashboard['sales']['total_transactions'] }}
                        </p>
                    </div>

                    @if ($this->dashboard['expenses'] !== null)
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-600">
                                Pengeluaran Hari Ini
                            </p>

                            <p class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $this->rupiah($this->dashboard['expenses']['total_expenses']) }}
                            </p>
                        </div>
                    @endif

                    @if ($this->dashboard['inventory'] !== null)
                        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                            <p class="text-sm text-gray-600">
                                Nilai Inventaris
                            </p>

                            <p class="mt-2 text-2xl font-semibold text-gray-900">
                                {{ $this->rupiah($this->dashboard['inventory']->total_inventory_value) }}
                            </p>
                        </div>
                    @endif
                </div>
            </section>

            @if ($this->dashboard['inventory'] !== null)
                <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
                    <h2 class="text-lg font-semibold text-gray-900">
                        Ringkasan Stok
                    </h2>

                    <p class="mt-1 text-sm text-gray-600">
                        Kondisi stok produk aktif dengan ambang stok rendah 5.
                    </p>

                    <div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Stok Aman
                            </p>

                            <p class="mt-1 text-xl font-semibold text-gray-900">
                                {{ $this->dashboard['inventory']->healthy_stock_products }}
                            </p>
                        </div>

                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Stok Rendah
                            </p>

                            <p class="mt-1 text-xl font-semibold text-amber-600">
                                {{ $this->dashboard['inventory']->low_stock_products }}
                            </p>
                        </div>

                        <div class="rounded-lg bg-gray-50 p-4">
                            <p class="text-sm text-gray-600">
                                Stok Habis
                            </p>

                            <p class="mt-1 text-xl font-semibold text-red-600">
                                {{ $this->dashboard['inventory']->out_of_stock_products }}
                            </p>
                        </div>
                    </div>
                </section>
            @endif
        @endif

        {{-- Cashier --}}
        @if ($this->isCashier)
            <section class="space-y-3">
                <h2 class="text-lg font-semibold text-gray-900">
                    Ringkasan Kasir
                </h2>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Penjualan Saya Hari Ini
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->rupiah($this->dashboard['sales']['net_sales'] ?? 0) }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Transaksi Saya Hari Ini
                        </p>

                        <p class="mt-2 text-2xl font-semibold text-gray-900">
                            {{ $this->dashboard['sales']['total_transactions'] ?? 0 }}
                        </p>
                    </div>

                    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
                        <p class="text-sm text-gray-600">
                            Status Shift
                        </p>

                        @if ($this->dashboard['active_shift'])
                            <p class="mt-2 text-lg font-semibold text-green-600">
                                Shift Terbuka
                            </p>

                            <p class="mt-1 text-sm text-gray-500">
                                Dibuka:
                                {{ \Illuminate\Support\Carbon::parse($this->dashboard['active_shift']->opened_at)->format('d/m/Y H:i') }}
                            </p>
                        @else
                            <p class="mt-2 text-lg font-semibold text-gray-700">
                                Tidak Ada Shift Aktif
                            </p>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        {{-- Quick access --}}
        <section class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="text-lg font-semibold text-gray-900">
                Akses Cepat
            </h2>

            <div class="mt-4 flex flex-wrap gap-3">
                @can('access-pos')
                    <a
                        href="{{ route('pos.index') }}"
                        class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700"
                    >
                        Buka POS
                    </a>

                    <a
                        href="{{ route('pos.sales.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Riwayat Penjualan
                    </a>
                @endcan

                @can('view-reports')
                    <a
                        href="{{ route('reports.sales.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Laporan Penjualan
                    </a>

                    <a
                        href="{{ route('reports.profit.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Laporan Laba
                    </a>
                @endcan

                @can('view-inventory')
                    <a
                        href="{{ route('inventory.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Inventaris
                    </a>
                @endcan

                @can('manage-expenses')
                    <a
                        href="{{ route('expenses.index') }}"
                        class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                        Pengeluaran
                    </a>
                @endcan
            </div>
        </section>
    @endif
</div>
