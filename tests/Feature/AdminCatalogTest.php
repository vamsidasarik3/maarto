<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);

        $this->superAdmin = AdminUser::create([
            'name' => 'Catalog Super Admin',
            'email' => 'cat-super@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $this->superAdmin->assignRole('Super Admin');
    }

    public function test_admin_can_manage_categories_subcategories_services_and_products(): void
    {
        // Create parent category
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.categories.store'), [
                'name' => 'Home Cleaning',
                'sort_order' => 1,
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $parent = Category::where('slug', 'home-cleaning')->firstOrFail();

        // Create subcategory
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.categories.store'), [
                'parent_id' => $parent->id,
                'name' => 'Sofa Cleaning',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.categories.index'));

        $sub = Category::where('slug', 'sofa-cleaning')->firstOrFail();

        // Deleting parent category with subcategory is blocked safely
        $this->actingAs($this->superAdmin, 'admin')
            ->delete(route('admin.categories.destroy', $parent))
            ->assertSessionHas('error');
        $this->assertNotSoftDeleted('categories', ['id' => $parent->id]);

        // Create service
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.services.store'), [
                'category_id' => $parent->id,
                'subcategory_id' => $sub->id,
                'title' => '3-Seater Sofa Shampoo',
                'starting_price' => 799,
                'duration_minutes' => 60,
                'features_text' => "Dry vacuuming\nFoam extraction",
                'is_active' => '1',
                'is_featured' => '1',
            ])
            ->assertRedirect(route('admin.services.index'));

        $this->assertDatabaseHas('services', ['title' => '3-Seater Sofa Shampoo']);

        // Create product
        $this->actingAs($this->superAdmin, 'admin')
            ->post(route('admin.products.store'), [
                'category_id' => $parent->id,
                'title' => 'Fabric Protector Spray',
                'sku' => 'MRT-SPRAY-1',
                'price' => 399,
                'stock_qty' => 25,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', ['sku' => 'MRT-SPRAY-1']);
    }

    public function test_review_moderation_recalculates_average_rating(): void
    {
        $cat = Category::create(['name' => 'AC', 'slug' => 'ac', 'is_active' => true]);
        $service = Service::create([
            'category_id' => $cat->id,
            'title' => 'AC Service',
            'slug' => 'ac-service',
            'starting_price' => 499,
            'is_active' => true,
        ]);

        $customer = User::create([
            'name' => 'Reviewer',
            'email' => 'rev@example.com',
            'status' => 'active',
        ]);

        $review = Review::create([
            'user_id' => $customer->id,
            'reviewable_type' => Service::class,
            'reviewable_id' => $service->id,
            'rating' => 5,
            'comment' => 'Great job!',
            'is_approved' => false,
        ]);

        $this->actingAs($this->superAdmin, 'admin')
            ->patch(route('admin.reviews.toggle', $review))
            ->assertRedirect();

        $service->refresh();
        $this->assertSame(1, $service->rating_count);
        $this->assertEquals(5.0, (float) $service->rating_avg);
    }

    public function test_unauthorized_admin_cannot_access_catalog_routes(): void
    {
        $support = AdminUser::create([
            'name' => 'Support Only',
            'email' => 'sup-cat@example.com',
            'password' => Hash::make('StrongPass123'),
            'status' => 'active',
        ]);
        $support->assignRole('Support Staff');

        $this->actingAs($support, 'admin')->get(route('admin.categories.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.services.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.products.index'))->assertForbidden();
        $this->actingAs($support, 'admin')->get(route('admin.banners.index'))->assertForbidden();
    }
}
