<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicDiscoveryAndDetailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogSeeder::class);
    }

    public function test_homepage_loads_dynamic_categories_and_featured_services(): void
    {
        // Products section is hidden when fewer than 4 active products exist
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Full Home Deep Cleaning')
            ->assertDontSee('Home Care Products');

        // Once at least 4 active products exist, Products section appears
        $cat = Category::active()->firstOrFail();
        for ($i = 1; $i <= 3; $i++) {
            Product::create([
                'category_id' => $cat->id,
                'title' => "Extra Cleaner {$i}",
                'slug' => "extra-cleaner-{$i}",
                'sku' => "EXT-{$i}",
                'price' => 299 + $i,
                'stock_qty' => 5,
                'is_active' => true,
                'is_featured' => true,
            ]);
        }

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Home Care Products')
            ->assertSee('Eco Surface &amp; Floor Cleaner Kit', false);
    }

    public function test_search_and_autocomplete_return_matching_database_records(): void
    {
        $this->get(route('search', ['q' => 'Split AC']))
            ->assertOk()
            ->assertSee('Split AC Foam-Jet Service');

        $this->getJson(route('search.autocomplete', ['q' => 'Split']))
            ->assertOk()
            ->assertJsonFragment(['label' => 'Split AC Foam-Jet Service']);
    }

    public function test_browse_filters_and_sorting_work(): void
    {
        $this->get(route('browse', [
            'type' => 'services',
            'category' => 'ac-repair',
            'min_price' => 500,
            'max_price' => 700,
        ]))
            ->assertOk()
            ->assertSee('Split AC Foam-Jet Service')
            ->assertDontSee('Full Home Deep Cleaning');
    }

    public function test_service_and_product_detail_pages_show_approved_reviews_only(): void
    {
        $service = Service::where('slug', 'split-ac-jet-service')->firstOrFail();
        $product = Product::where('slug', 'eco-surface-cleaner-kit')->firstOrFail();

        $user = User::create(['name' => 'Verified Buyer', 'email' => 'buyer@example.com', 'status' => 'active']);

        Review::create([
            'user_id' => $user->id,
            'reviewable_type' => Service::class,
            'reviewable_id' => $service->id,
            'rating' => 5,
            'comment' => 'Approved AC Review',
            'is_approved' => true,
        ]);

        Review::create([
            'user_id' => $user->id,
            'reviewable_type' => Service::class,
            'reviewable_id' => $service->id,
            'rating' => 1,
            'comment' => 'Unapproved Hidden Review',
            'is_approved' => false,
        ]);

        $this->get(route('services.show', $service->slug))
            ->assertOk()
            ->assertSee('Approved AC Review')
            ->assertDontSee('Unapproved Hidden Review');

        $this->get(route('products.show', $product->slug))
            ->assertOk()
            ->assertSee('Eco Surface & Floor Cleaner Kit');

        $this->get(route('services.show', 'non-existent-service'))->assertNotFound();
    }
}
