<?php

namespace App\Services\Shifts;

use App\Models\CashierShift;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CashierShiftService
{
    public function getActiveShift(User $user): ?CashierShift
    {
        Gate::forUser($user)->authorize('access-pos');

        return CashierShift::query()
            ->where('user_id', $user->id)
            ->where('store_id', $user->store_id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();
    }

    public function open(
        User $user,
        int $openingBalance,
    ): CashierShift {
        if ($openingBalance < 0) {
            throw ValidationException::withMessages([
                'opening_balance' => 'The opening balance must not be negative.',
            ]);
        }

        if ($openingBalance > 99999999999999) {
            throw ValidationException::withMessages([
                'opening_balance' => 'The opening balance must not exceed Rp99.999.999.999.999.',
            ]);
        }

        return DB::transaction(function () use (
            $user,
            $openingBalance,
        ): CashierShift {
            [$lockedUser, $store] = $this->lockUserAndStore($user);

            $existingShift = CashierShift::query()
                ->where('user_id', $lockedUser->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if ($existingShift) {
                throw ValidationException::withMessages([
                    'shift' => 'The user still has an active shift.',
                ]);
            }

            return CashierShift::create([
                'store_id' => $store->id,
                'user_id' => $lockedUser->id,
                'opening_balance' => $openingBalance,
                'status' => CashierShift::STATUS_OPEN,
                'opened_at' => now(),
            ]);
        }, 3);
    }

    public function close(
        User $user,
        int $shiftId,
        int $actualBalance,
        ?string $closingNotes = null,
    ): CashierShift {
        if ($actualBalance < 0) {
            throw ValidationException::withMessages([
                'actual_balance' => 'The actual balance must not be negative.',
            ]);
        }

        $closingNotes = trim($closingNotes ?? '');

        if (mb_strlen($closingNotes) > 1000) {
            throw ValidationException::withMessages([
                'closing_notes' => 'Closing notes must not exceed 1,000 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $user,
            $shiftId,
            $actualBalance,
            $closingNotes,
        ): CashierShift {
            [$lockedUser, $store] = $this->lockUserAndStore($user);

            $shift = CashierShift::query()
                ->whereKey($shiftId)
                ->where('user_id', $lockedUser->id)
                ->where('store_id', $store->id)
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                throw ValidationException::withMessages([
                    'shift' => 'Shift not found.',
                ]);
            }

            if ($shift->status !== CashierShift::STATUS_OPEN) {
                throw ValidationException::withMessages([
                    'shift' => 'Shift sudah ditutup.',
                ]);
            }

            $hasPendingDraft = Sale::query()
                ->where('user_id', $lockedUser->id)
                ->where('store_id', $store->id)
                ->where('status', Sale::STATUS_DRAFT)
                ->whereHas('items')
                ->exists();

            if ($hasPendingDraft) {
                throw ValidationException::withMessages([
                    'shift' => 'Selesaikan atau kosongkan keranjang sebelum menutup shift.',
                ]);
            }

            $cashSales = $this->calculateCashSales($shift);

            $expectedBalance = $shift->opening_balance + $cashSales;

            $difference = $actualBalance - $expectedBalance;

            $shift->update([
                'expected_balance' => $expectedBalance,
                'actual_balance' => $actualBalance,
                'difference' => $difference,
                'status' => CashierShift::STATUS_CLOSED,
                'closed_at' => now(),
                'closing_notes' => $closingNotes !== ''
                    ? $closingNotes
                    : null,
            ]);

            return $shift->fresh([
                'store',
                'user',
            ]);
        }, 3);
    }

    private function calculateCashSales(CashierShift $shift): int
    {
        return (int) Payment::query()
            ->where('status', Payment::STATUS_PAID)
            ->whereHas('paymentMethod', function ($query): void {
                $query->where('code', 'cash');
            })
            ->whereHas('sale', function ($query) use ($shift): void {
                $query
                    ->where('cashier_shift_id', $shift->id)
                    ->where('store_id', $shift->store_id)
                    ->where('user_id', $shift->user_id);
            })
            ->sum('amount');
    }

    private function lockUserAndStore(User $user): array
    {
        $lockedUser = User::query()
            ->lockForUpdate()
            ->find($user->id);

        if (! $lockedUser) {
            throw ValidationException::withMessages([
                'user' => 'User not found.',
            ]);
        }

        $store = $lockedUser->store()
            ->lockForUpdate()
            ->first();

        if (! $store || ! $store->is_active) {
            throw ValidationException::withMessages([
                'store' => 'The user does not have an active store.',
            ]);
        }

        Gate::forUser($lockedUser)->authorize('access-pos');

        return [$lockedUser, $store];
    }
}
