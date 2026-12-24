<?php

namespace Tests\Feature\Shifts;

use App\Models\CashierShift;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use App\Services\Sales\SaleCartService;
use App\Services\Shifts\CashierShiftService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CashierShiftServiceTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private User $cashier;

    private CashierShiftService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::query()->create([
            'name' => 'Test Store',
            'code' => 'TEST-STORE',
            'is_active' => true,
        ]);

        $this->cashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $this->service = app(CashierShiftService::class);
    }

    private function createUser(
        Store $store,
        string $roleSlug
    ): User {
        $role = Role::query()->firstOrCreate(
            ['slug' => $roleSlug],
            ['name' => ucfirst($roleSlug)]
        );

        return User::factory()->create([
            'role_id' => $role->id,
            'store_id' => $store->id,
            'email_verified_at' => now(),
        ]);
    }

    public function test_cashier_can_open_shift(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            150000
        );

        $this->assertSame(
            CashierShift::STATUS_OPEN,
            $shift->status
        );

        $this->assertSame(150000, $shift->opening_balance);
        $this->assertNotNull($shift->opened_at);
        $this->assertNull($shift->closed_at);
        $this->assertNull($shift->expected_balance);
        $this->assertNull($shift->actual_balance);
        $this->assertNull($shift->difference);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'store_id' => $this->store->id,
            'user_id' => $this->cashier->id,
            'opening_balance' => 150000,
            'status' => CashierShift::STATUS_OPEN,
        ]);

        $this->assertDatabaseCount('cashier_shifts', 1);
    }

    public function test_cashier_can_open_shift_with_zero_balance(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            0
        );

        $this->assertSame(0, $shift->opening_balance);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'opening_balance' => 0,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_negative_opening_balance_is_rejected(): void
    {
        try {
            $this->service->open(
                $this->cashier,
                -1000
            );

            $this->fail('Negative opening balance was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'opening_balance',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('cashier_shifts', 0);
    }

    public function test_maximum_opening_balance_is_accepted(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            99999999999999
        );

        $this->assertSame(
            99999999999999,
            $shift->opening_balance
        );

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'opening_balance' => 99999999999999,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_opening_balance_above_maximum_is_rejected(): void
    {
        try {
            $this->service->open(
                $this->cashier,
                100000000000000
            );

            $this->fail('Opening balance above maximum was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'opening_balance',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('cashier_shifts', 0);
    }

    public function test_cashier_cannot_open_two_shifts(): void
    {
        $firstShift = $this->service->open(
            $this->cashier,
            100000
        );

        try {
            $this->service->open(
                $this->cashier,
                200000
            );

            $this->fail('Duplicate open shift was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shift',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount('cashier_shifts', 1);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $firstShift->id,
            'opening_balance' => 100000,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_different_cashiers_can_open_shifts_in_same_store(): void
    {
        $secondCashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $firstShift = $this->service->open(
            $this->cashier,
            100000
        );

        $secondShift = $this->service->open(
            $secondCashier,
            200000
        );

        $this->assertNotSame(
            $firstShift->id,
            $secondShift->id
        );

        $this->assertDatabaseCount('cashier_shifts', 2);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $firstShift->id,
            'user_id' => $this->cashier->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $secondShift->id,
            'user_id' => $secondCashier->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_get_active_shift_returns_only_own_shift(): void
    {
        $secondCashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $this->assertNull(
            $this->service->getActiveShift($this->cashier)
        );

        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $activeShift = $this->service->getActiveShift(
            $this->cashier
        );

        $this->assertNotNull($activeShift);
        $this->assertSame($shift->id, $activeShift->id);

        $this->assertNull(
            $this->service->getActiveShift($secondCashier)
        );
    }

    public function test_cashier_can_close_shift_without_sales(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            150000
        );

        $closedShift = $this->service->close(
            $this->cashier,
            $shift->id,
            150000,
            '  Shift selesai.  '
        );

        $this->assertSame(
            CashierShift::STATUS_CLOSED,
            $closedShift->status
        );

        $this->assertSame(150000, $closedShift->expected_balance);
        $this->assertSame(150000, $closedShift->actual_balance);
        $this->assertSame(0, $closedShift->difference);
        $this->assertNotNull($closedShift->closed_at);
        $this->assertSame('Shift selesai.', $closedShift->closing_notes);

        $this->assertNull(
            $this->service->getActiveShift($this->cashier)
        );

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'expected_balance' => 150000,
            'actual_balance' => 150000,
            'difference' => 0,
        ]);
    }

    public function test_closing_shift_records_cash_shortage(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            150000
        );

        $closedShift = $this->service->close(
            $this->cashier,
            $shift->id,
            140000
        );

        $this->assertSame(150000, $closedShift->expected_balance);
        $this->assertSame(140000, $closedShift->actual_balance);
        $this->assertSame(-10000, $closedShift->difference);
        $this->assertNull($closedShift->closing_notes);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'difference' => -10000,
            'status' => CashierShift::STATUS_CLOSED,
        ]);
    }

    public function test_closing_shift_records_cash_surplus(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            150000
        );

        $closedShift = $this->service->close(
            $this->cashier,
            $shift->id,
            160000
        );

        $this->assertSame(150000, $closedShift->expected_balance);
        $this->assertSame(160000, $closedShift->actual_balance);
        $this->assertSame(10000, $closedShift->difference);
    }

    public function test_negative_actual_balance_is_rejected(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        try {
            $this->service->close(
                $this->cashier,
                $shift->id,
                -1000
            );

            $this->fail('Negative actual balance was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'actual_balance',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
            'actual_balance' => null,
            'closed_at' => null,
        ]);
    }

    public function test_closing_notes_cannot_exceed_1000_characters(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        try {
            $this->service->close(
                $this->cashier,
                $shift->id,
                100000,
                str_repeat('A', 1001)
            );

            $this->fail('Excessive closing notes were accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'closing_notes',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
            'closed_at' => null,
        ]);
    }

    public function test_cashier_cannot_close_another_cashiers_shift(): void
    {
        $secondCashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        try {
            $this->service->close(
                $secondCashier,
                $shift->id,
                100000
            );

            $this->fail('Another cashiers shift was closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shift',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'user_id' => $this->cashier->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_cashier_cannot_close_shift_from_another_store(): void
    {
        $otherStore = Store::query()->create([
            'name' => 'Other Store',
            'code' => 'OTHER-STORE',
            'is_active' => true,
        ]);

        $otherCashier = $this->createUser(
            $otherStore,
            'cashier'
        );

        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        try {
            $this->service->close(
                $otherCashier,
                $shift->id,
                100000
            );

            $this->fail('Cross-store shift closing was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shift',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'store_id' => $this->store->id,
            'status' => CashierShift::STATUS_OPEN,
        ]);
    }

    public function test_closed_shift_cannot_be_closed_again(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->service->close(
            $this->cashier,
            $shift->id,
            100000
        );

        try {
            $this->service->close(
                $this->cashier,
                $shift->id,
                200000
            );

            $this->fail('Closed shift was closed again.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shift',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_CLOSED,
            'expected_balance' => 100000,
            'actual_balance' => 100000,
            'difference' => 0,
        ]);
    }

    public function test_cashier_can_open_new_shift_after_closing_previous_shift(): void
    {
        $firstShift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->service->close(
            $this->cashier,
            $firstShift->id,
            100000
        );

        $secondShift = $this->service->open(
            $this->cashier,
            200000
        );

        $this->assertNotSame(
            $firstShift->id,
            $secondShift->id
        );

        $this->assertDatabaseCount('cashier_shifts', 2);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $firstShift->id,
            'status' => CashierShift::STATUS_CLOSED,
        ]);

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $secondShift->id,
            'status' => CashierShift::STATUS_OPEN,
            'opening_balance' => 200000,
        ]);

        $this->assertSame(
            $secondShift->id,
            $this->service->getActiveShift($this->cashier)?->id
        );
    }

    public function test_admin_can_open_and_close_own_shift(): void
    {
        $admin = $this->createUser(
            $this->store,
            'admin'
        );

        $shift = $this->service->open(
            $admin,
            50000
        );

        $closedShift = $this->service->close(
            $admin,
            $shift->id,
            50000
        );

        $this->assertSame($admin->id, $closedShift->user_id);

        $this->assertSame(
            CashierShift::STATUS_CLOSED,
            $closedShift->status
        );
    }

    public function test_owner_can_open_and_close_own_shift(): void
    {
        $owner = $this->createUser(
            $this->store,
            'owner'
        );

        $shift = $this->service->open(
            $owner,
            50000
        );

        $closedShift = $this->service->close(
            $owner,
            $shift->id,
            50000
        );

        $this->assertSame($owner->id, $closedShift->user_id);

        $this->assertSame(
            CashierShift::STATUS_CLOSED,
            $closedShift->status
        );
    }

    public function test_cashier_cannot_close_shift_with_pending_cart(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $cartService = app(SaleCartService::class);

        $draft = $cartService->getOrCreateDraft($this->cashier);

        $product = Product::factory()->create();

        $draft->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Test Product',
            'sku' => 'TEST-SHIFT-001',
            'quantity' => '1.000',
            'unit_price' => 25000,
            'unit_cost' => 15000,
            'discount_amount' => 0,
            'subtotal' => 25000,
        ]);

        try {
            $this->service->close(
                $this->cashier,
                $shift->id,
                100000
            );

            $this->fail('Shift with a pending cart was closed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey(
                'shift',
                $exception->errors()
            );
        }

        $this->assertDatabaseHas('cashier_shifts', [
            'id' => $shift->id,
            'status' => CashierShift::STATUS_OPEN,
            'closed_at' => null,
        ]);

        $this->assertDatabaseHas('sales', [
            'id' => $draft->id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }

    public function test_cashier_can_close_shift_with_empty_draft(): void
    {
        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $draft = app(SaleCartService::class)
            ->getOrCreateDraft($this->cashier);

        $this->assertFalse($draft->items()->exists());

        $closedShift = $this->service->close(
            $this->cashier,
            $shift->id,
            100000
        );

        $this->assertSame(
            CashierShift::STATUS_CLOSED,
            $closedShift->status
        );

        $this->assertDatabaseHas('sales', [
            'id' => $draft->id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }

    public function test_another_cashiers_draft_does_not_block_shift_closing(): void
    {
        $secondCashier = $this->createUser(
            $this->store,
            'cashier'
        );

        $shift = $this->service->open(
            $this->cashier,
            100000
        );

        $this->service->open(
            $secondCashier,
            200000
        );

        $draft = app(SaleCartService::class)
            ->getOrCreateDraft($secondCashier);

        $product = Product::factory()->create();

        $draft->items()->create([
            'product_id' => $product->id,
            'product_name' => 'Other Cashier Product',
            'sku' => 'TEST-SHIFT-002',
            'quantity' => '1.000',
            'unit_price' => 25000,
            'unit_cost' => 15000,
            'discount_amount' => 0,
            'subtotal' => 25000,
        ]);

        $closedShift = $this->service->close(
            $this->cashier,
            $shift->id,
            100000
        );

        $this->assertSame(
            CashierShift::STATUS_CLOSED,
            $closedShift->status
        );

        $this->assertDatabaseHas('sales', [
            'id' => $draft->id,
            'user_id' => $secondCashier->id,
            'status' => Sale::STATUS_DRAFT,
        ]);
    }
}
