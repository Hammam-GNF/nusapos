<?php

namespace App\Services\Dashboard;

use App\Models\User;
use App\Services\Reports\ExpenseReportService;
use App\Services\Reports\InventoryReportService;
use App\Services\Reports\SalesReportService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Support\Facades\Gate;

class DashboardService
{
    public function __construct(
        private readonly SalesReportService $salesReportService,
        private readonly ExpenseReportService $expenseReportService,
        private readonly InventoryReportService $inventoryReportService,
        private readonly CashierShiftService $cashierShiftService,
    ) {}

    public function generate(User $user): array
    {
        $gate = Gate::forUser($user);

        $gate->authorize('access-dashboard');

        $store = $user->store()
            ->where('is_active', true)
            ->first();

        $data = [
            'has_active_store' => $store !== null,
            'store' => $store ? [
                'name' => $store->name,
                'code' => $store->code,
            ] : null,
            'date' => now()->toDateString(),
            'sales' => null,
            'expenses' => null,
            'inventory' => null,
            'active_shift' => null,
        ];

        if (! $store) {
            return $data;
        }

        $storeId = (int) $store->id;
        $today = $data['date'];

        if ($gate->allows('view-reports')) {
            $data['sales'] = $this->salesReportService->generate(
                $storeId,
                $today,
                $today,
            );
        } elseif ($user->hasRole('cashier')) {
            $data['sales'] = $this->salesReportService->generate(
                $storeId,
                $today,
                $today,
                (int) $user->id,
            );
        }

        if ($gate->allows('manage-expenses')) {
            $data['expenses'] = $this->expenseReportService->generate(
                $storeId,
                $today,
                $today,
            );
        }

        if ($gate->allows('manage-inventory')) {
            $data['inventory'] = $this->inventoryReportService->summary(
                $storeId,
                5,
            );
        }

        if ($gate->allows('access-pos')) {
            $data['active_shift'] = $this->cashierShiftService
                ->getActiveShift($user);
        }

        return $data;
    }
}
