<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminExtendedCatalogTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Extended Super Admin',
            'email' => 'ext-super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_admin_can_crud_brands_inventory_and_homepage_sections(): void
    {
        // Brand CRUD
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.brands.store'), [
                'name' => 'Maarto ProCare',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.brands.index'));

        $brand = Brand::where('slug', 'maarto-procare')->firstOrFail();

        $cat = Category::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $cat->id,
            'brand_id' => $brand->id,
            'title' => 'ProCare Cleaner',
            'slug' => 'procare-cleaner',
            'price' => 299,
            'stock_qty' => 10,
            'is_active' => true,
        ]);

        // Brand cannot be deleted while product references it
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.brands.destroy', $brand))
            ->assertSessionHas('error');

        // Inventory adjustment creates StockAdjustment history
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.inventory.adjust', $product), [
                'new_qty' => 42,
                'reason' => 'Restock batch #1',
            ])
            ->assertRedirect();

        $this->assertSame(42, $product->fresh()->stock_qty);
        $this->assertDatabaseHas('stock_adjustments', [
            'product_id' => $product->id,
            'previous_qty' => 10,
            'new_qty' => 42,
            'change_qty' => 32,
        ]);

        // Homepage section CRUD
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.homepage-sections.store'), [
                'title' => 'Recommended Essentials',
                'type' => 'recommended',
                'sort_order' => 2,
                'is_active' => '1',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('homepage_sections', ['title' => 'Recommended Essentials']);
    }

    public function test_admin_can_moderate_and_delete_reviews_and_filter_dashboard(): void
    {
        $cat = Category::create(['name' => 'AC', 'slug' => 'ac', 'is_active' => true]);
        $product = Product::create(['category_id' => $cat->id, 'title' => 'AC Filter', 'slug' => 'ac-filter', 'price' => 199, 'stock_qty' => 5, 'is_active' => true]);
        $user = User::create(['name' => 'Cust', 'email' => 'cust-rev@example.com', 'status' => 'active']);

        $review = Review::create([
            'user_id' => $user->id,
            'reviewable_type' => Product::class,
            'reviewable_id' => $product->id,
            'rating' => 4,
            'comment' => 'Solid filter',
            'is_approved' => false,
            'status' => 'pending',
        ]);

        // Approve
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.reviews.moderate', $review), ['status' => 'approved'])
            ->assertRedirect();

        $this->assertTrue($review->fresh()->is_approved);
        $this->assertSame(1, $product->fresh()->rating_count);

        // Reject
        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.reviews.moderate', $review), ['status' => 'rejected'])
            ->assertRedirect();

        $this->assertFalse($review->fresh()->is_approved);
        $this->assertSame(0, $product->fresh()->rating_count);

        // Dashboard date-range filter
        $this->actingAs($this->superAdmin, 'admin')
            ->get(route('admin.dashboard', ['range' => '30d']))
            ->assertOk();
    }
}
