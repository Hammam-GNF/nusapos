<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Store;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $role): User
    {
        $roleModel = Role::create([
            'name' => ucfirst($role),
            'slug' => $role,
        ]);

        return User::factory()->create([
            'role_id' => $roleModel->id,
            'email_verified_at' => now(),
        ]);
    }

    private function createStore(): void
    {
        Store::create([
            'name' => 'Toko Testing',
            'code' => 'TOKO-TEST',
        ]);
    }

    private function createProductRelations(): array
    {
        return [
            'category' => Category::factory()->create(),
            'brand' => Brand::factory()->create(),
            'unit' => Unit::factory()->create(),
        ];
    }

    public function test_owner_can_access_product_management(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $response = $this->actingAs($owner)
            ->get(route('catalog.products.index'));

        $response->assertOk();
        $response->assertSee('Product Management');
    }

    public function test_admin_can_access_product_management(): void
    {
        $this->createStore();

        $admin = $this->createUserWithRole('admin');

        $response = $this->actingAs($admin)
            ->get(route('catalog.products.index'));

        $response->assertOk();
    }

    public function test_cashier_cannot_access_product_management(): void
    {
        $this->createStore();

        $cashier = $this->createUserWithRole('cashier');

        $response = $this->actingAs($cashier)
            ->get(route('catalog.products.index'));

        $response->assertForbidden();
    }

    public function test_guest_cannot_access_product_management(): void
    {
        $response = $this->get(route('catalog.products.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_owner_can_create_product(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $relations = $this->createProductRelations();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', 'SKU-000001')
            ->set('barcode', '8991234567890')
            ->set('category_id', $relations['category']->id)
            ->set('brand_id', $relations['brand']->id)
            ->set('unit_id', $relations['unit']->id)
            ->set('description', 'Mineral water 600ml')
            ->set('purchase_price', 3000)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'name' => 'Mineral Water',
            'sku' => 'SKU-000001',
            'barcode' => '8991234567890',
            'category_id' => $relations['category']->id,
            'brand_id' => $relations['brand']->id,
            'unit_id' => $relations['unit']->id,
            'purchase_price' => 3000,
            'selling_price' => 5000,
            'is_active' => true,
        ]);
    }

    public function test_product_can_be_created_without_optional_relations(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Unbranded Product')
            ->set('sku', 'SKU-OPTIONAL')
            ->set('barcode', '')
            ->set('category_id', '')
            ->set('brand_id', '')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 0)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'name' => 'Unbranded Product',
            'sku' => 'SKU-OPTIONAL',
            'barcode' => null,
            'category_id' => null,
            'brand_id' => null,
            'unit_id' => $unit->id,
        ]);
    }

    public function test_product_name_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', '')
            ->set('sku', 'SKU-001')
            ->set('unit_id', $unit->id)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'name' => 'required',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_name_cannot_exceed_255_characters(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', str_repeat('a', 256))
            ->set('sku', 'SKU-001')
            ->set('unit_id', $unit->id)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'name' => 'max',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_sku_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', '')
            ->set('unit_id', $unit->id)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'sku' => 'required',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_sku_must_be_unique(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $relations = $this->createProductRelations();

        Product::factory()->create([
            'sku' => 'SKU-DUPLICATE',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Another Product')
            ->set('sku', 'SKU-DUPLICATE')
            ->set('unit_id', $relations['unit']->id)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'sku' => 'unique',
            ]);

        $this->assertDatabaseCount('products', 1);
    }

    public function test_product_barcode_must_be_unique(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $relations = $this->createProductRelations();

        Product::factory()->create([
            'barcode' => '8991234567890',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Another Product')
            ->set('sku', 'SKU-ANOTHER')
            ->set('barcode', '8991234567890')
            ->set('unit_id', $relations['unit']->id)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'barcode' => 'unique',
            ]);

        $this->assertDatabaseCount('products', 1);
    }

    public function test_multiple_products_can_have_null_barcode(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        $component = Volt::test('pages.catalog.products.index');

        $component
            ->set('name', 'Product One')
            ->set('sku', 'SKU-ONE')
            ->set('barcode', '')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->call('save')
            ->assertHasNoErrors();

        $component
            ->set('name', 'Product Two')
            ->set('sku', 'SKU-TWO')
            ->set('barcode', '')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('products', 2);

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-ONE',
            'barcode' => null,
        ]);

        $this->assertDatabaseHas('products', [
            'sku' => 'SKU-TWO',
            'barcode' => null,
        ]);
    }

    public function test_product_unit_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', 'SKU-001')
            ->set('unit_id', '')
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'unit_id' => 'required',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_purchase_price_must_not_be_negative(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', 'SKU-001')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', -1000)
            ->set('selling_price', 5000)
            ->call('save')
            ->assertHasErrors([
                'purchase_price' => 'min',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_selling_price_is_required(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', 'SKU-001')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', '')
            ->call('save')
            ->assertHasErrors([
                'selling_price' => 'required',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_selling_price_must_not_be_negative(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Mineral Water')
            ->set('sku', 'SKU-001')
            ->set('unit_id', $unit->id)
            ->set('selling_price', -1000)
            ->call('save')
            ->assertHasErrors([
                'selling_price' => 'min',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_can_be_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $relations = $this->createProductRelations();

        $product = Product::factory()->create([
            'name' => 'Old Product',
            'sku' => 'SKU-OLD',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('name', 'Updated Product')
            ->set('sku', 'SKU-UPDATED')
            ->set('unit_id', $relations['unit']->id)
            ->set('category_id', $relations['category']->id)
            ->set('brand_id', $relations['brand']->id)
            ->set('purchase_price', 4000)
            ->set('selling_price', 6000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product',
            'sku' => 'SKU-UPDATED',
            'unit_id' => $relations['unit']->id,
            'category_id' => $relations['category']->id,
            'brand_id' => $relations['brand']->id,
            'purchase_price' => 4000,
            'selling_price' => 6000,
        ]);

        $this->assertDatabaseCount('products', 1);
    }

    public function test_product_can_keep_its_own_sku_and_barcode_when_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $product = Product::factory()->create([
            'sku' => 'SKU-KEEP',
            'barcode' => '8991111111111',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('name', 'Updated Product')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Updated Product',
            'sku' => 'SKU-KEEP',
            'barcode' => '8991111111111',
        ]);
    }

    public function test_product_cannot_use_another_products_sku(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Product::factory()->create([
            'sku' => 'SKU-EXISTING',
        ]);

        $product = Product::factory()->create([
            'sku' => 'SKU-ORIGINAL',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('sku', 'SKU-EXISTING')
            ->call('save')
            ->assertHasErrors([
                'sku' => 'unique',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'sku' => 'SKU-ORIGINAL',
        ]);
    }

    public function test_product_cannot_use_another_products_barcode(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Product::factory()->create([
            'barcode' => '8992222222222',
        ]);

        $product = Product::factory()->create([
            'barcode' => '8993333333333',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('barcode', '8992222222222')
            ->call('save')
            ->assertHasErrors([
                'barcode' => 'unique',
            ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'barcode' => '8993333333333',
        ]);
    }

    public function test_product_can_be_deactivated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $product = Product::factory()->create([
            'is_active' => true,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('toggleStatus', $product->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_active' => false,
        ]);
    }

    public function test_product_can_be_activated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $product = Product::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('toggleStatus', $product->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_active' => true,
        ]);
    }

    public function test_product_search_filters_by_name(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Product::factory()->create([
            'name' => 'Mineral Water',
        ]);

        Product::factory()->create([
            'name' => 'Instant Noodles',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('search', 'Mineral Water')
            ->assertSee('Mineral Water')
            ->assertDontSee('Instant Noodles');
    }

    public function test_product_search_filters_by_sku(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Product::factory()->create([
            'name' => 'Mineral Water',
            'sku' => 'SKU-WATER',
        ]);

        Product::factory()->create([
            'name' => 'Instant Noodles',
            'sku' => 'SKU-NOODLES',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('search', 'SKU-WATER')
            ->assertSee('Mineral Water')
            ->assertDontSee('Instant Noodles');
    }

    public function test_product_search_filters_by_barcode(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        Product::factory()->create([
            'name' => 'Mineral Water',
            'barcode' => '8991234567890',
        ]);

        Product::factory()->create([
            'name' => 'Instant Noodles',
            'barcode' => '8999876543210',
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('search', '8991234567890')
            ->assertSee('Mineral Water')
            ->assertDontSee('Instant Noodles');
    }

    public function test_product_can_be_created_with_an_image(): void
    {
        Storage::fake('public');

        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $image = UploadedFile::fake()->image('product.jpg');

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Product With Image')
            ->set('sku', 'SKU-IMAGE')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->set('image', $image)
            ->call('save')
            ->assertHasNoErrors();

        $product = Product::where('sku', 'SKU-IMAGE')->firstOrFail();

        $this->assertNotNull($product->image);

        Storage::disk('public')->assertExists($product->image);
    }

    public function test_product_image_must_be_an_image_file(): void
    {
        Storage::fake('public');

        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $file = UploadedFile::fake()->create(
            'document.pdf',
            100,
            'application/pdf'
        );

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Invalid Image Product')
            ->set('sku', 'SKU-INVALID-IMAGE')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->set('image', $file)
            ->call('save')
            ->assertHasErrors([
                'image' => 'image',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_image_cannot_exceed_2_mb(): void
    {
        Storage::fake('public');

        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();

        $image = UploadedFile::fake()
            ->image('large-product.jpg')
            ->size(2049);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Large Image Product')
            ->set('sku', 'SKU-LARGE-IMAGE')
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->set('image', $image)
            ->call('save')
            ->assertHasErrors([
                'image' => 'max',
            ]);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_replacing_product_image_deletes_old_image(): void
    {
        Storage::fake('public');

        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $oldImage = UploadedFile::fake()->image('old-product.jpg');
        $oldPath = $oldImage->store('products', 'public');

        $product = Product::factory()->create([
            'image' => $oldPath,
        ]);

        Storage::disk('public')->assertExists($oldPath);

        $newImage = UploadedFile::fake()->image('new-product.jpg');

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('image', $newImage)
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();

        $this->assertNotEquals($oldPath, $product->image);

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($product->image);
    }

    public function test_existing_product_image_is_kept_when_no_new_image_is_uploaded(): void
    {
        Storage::fake('public');

        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $image = UploadedFile::fake()->image('existing-product.jpg');
        $imagePath = $image->store('products', 'public');

        $product = Product::factory()->create([
            'image' => $imagePath,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('name', 'Updated Without Image')
            ->call('save')
            ->assertHasNoErrors();

        $product->refresh();

        $this->assertSame($imagePath, $product->image);

        Storage::disk('public')->assertExists($imagePath);
    }

    public function test_product_can_keep_existing_inactive_category_when_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $category = Category::factory()->create([
            'is_active' => false,
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('name', 'Updated Product')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'category_id' => $category->id,
        ]);
    }

    public function test_product_can_keep_existing_inactive_brand_when_updated(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');

        $brand = Brand::factory()->create([
            'is_active' => false,
        ]);

        $product = Product::factory()->create([
            'brand_id' => $brand->id,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->call('edit', $product->id)
            ->set('name', 'Updated Product')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'brand_id' => $brand->id,
        ]);
    }

    public function test_product_cannot_be_assigned_to_an_inactive_category(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();
        $category = Category::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Product With Inactive Category')
            ->set('sku', 'SKU-INACTIVE-CATEGORY')
            ->set('category_id', $category->id)
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->call('save')
            ->assertHasErrors(['category_id']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_cannot_be_assigned_to_an_inactive_brand(): void
    {
        $this->createStore();

        $owner = $this->createUserWithRole('owner');
        $unit = Unit::factory()->create();
        $brand = Brand::factory()->create([
            'is_active' => false,
        ]);

        $this->actingAs($owner);

        Volt::test('pages.catalog.products.index')
            ->set('name', 'Product With Inactive Brand')
            ->set('sku', 'SKU-INACTIVE-BRAND')
            ->set('brand_id', $brand->id)
            ->set('unit_id', $unit->id)
            ->set('purchase_price', 1000)
            ->set('selling_price', 2000)
            ->call('save')
            ->assertHasErrors(['brand_id']);

        $this->assertDatabaseCount('products', 0);
    }
}
