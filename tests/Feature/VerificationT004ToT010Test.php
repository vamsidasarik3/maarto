<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use App\Models\AdminUser;
use Tests\TestCase;

class VerificationT004ToT010Test extends TestCase
{
    use RefreshDatabase;

    public function test_t004_branded_404_page_and_no_cache_headers_on_authenticated_routes(): void
    {
        $this->get('/this-route-does-not-exist-404')
            ->assertNotFound()
            ->assertSee('Page Not Found')
            ->assertSee('Maarto');

        $customer = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => now(),
        ]);

        $response = $this->actingAs($customer, 'web')->get(route('dashboard'));
        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_t006_otp_user_without_password_gets_otp_hint_on_email_login(): void
    {
        User::factory()->create([
            'email' => 'otpuser@example.com',
            'phone' => '+919876500001',
            'auth_provider' => 'otp',
            'password' => null,
            'status' => 'active',
        ]);

        $this->post(route('login.submit'), [
            'email' => 'otpuser@example.com',
            'password' => 'SomePassword1',
        ])->assertSessionHasErrors('email');

        $errors = session('errors')->get('email');
        $this->assertStringContainsString('Mobile OTP', $errors[0]);
    }

    public function test_t007_onboarding_skip_persists_and_completed_user_is_not_reprompted(): void
    {
        $customer = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => now(),
            'onboarding_completed_at' => null,
        ]);

        $this->actingAs($customer, 'web')
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertSee('Step 1 of 2');

        $this->actingAs($customer, 'web')
            ->post(route('onboarding.store'), ['skip' => '1'])
            ->assertRedirect(route('dashboard'));

        $customer->refresh();
        $this->assertNotNull($customer->onboarding_completed_at);

        // Revisiting /onboarding should redirect to dashboard
        $this->actingAs($customer, 'web')
            ->get(route('onboarding.show'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_t008_profile_phone_uniqueness_verification_reset_and_image_removal(): void
    {
        Storage::fake('public');

        $other = User::factory()->create(['phone' => '+919876511111']);
        $customer = User::factory()->create([
            'phone' => '+919876522222',
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        // Duplicate phone rejected
        $this->actingAs($customer, 'web')
            ->put(route('profile.update'), [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => '+91 98765 11111',
            ])
            ->assertSessionHasErrors('phone');

        // Upload image
        $file = UploadedFile::fake()->image('avatar.jpg', 200, 200);
        $this->actingAs($customer, 'web')
            ->put(route('profile.update'), [
                'name' => 'Updated Customer',
                'email' => $customer->email,
                'phone' => '+919876533333',
                'profile_image' => $file,
            ])
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('Updated Customer', $customer->name);
        $this->assertNull($customer->phone_verified_at);
        $this->assertNotNull($customer->profile_image);
        Storage::disk('public')->assertExists($customer->profile_image);

        $oldPath = $customer->profile_image;

        // Remove image
        $this->actingAs($customer, 'web')
            ->put(route('profile.update'), [
                'name' => 'Updated Customer',
                'email' => $customer->email,
                'phone' => $customer->phone,
                'remove_profile_image' => '1',
            ])
            ->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertNull($customer->profile_image);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_t009_category_prevents_circular_hierarchy_and_supports_image_removal(): void
    {
        Storage::fake('public');

        $perm = Permission::firstOrCreate(['name' => 'categories.edit', 'guard_name' => 'admin']);
        $role = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'admin']);
        $role->givePermissionTo($perm);

        $admin = AdminUser::create([
            'name' => 'Cat Admin',
            'email' => 'catadmin@maarto.test',
            'password' => 'SecretPass123!',
            'status' => 'active',
        ]);
        $admin->assignRole($role);

        $imagePath = UploadedFile::fake()->image('cat.jpg')->store('categories', 'public');
        $parent = Category::create([
            'name' => 'Home Cleaning',
            'slug' => 'home-cleaning',
            'image' => $imagePath,
            'is_active' => true,
        ]);
        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Sofa Cleaning',
            'slug' => 'sofa-cleaning',
            'is_active' => true,
        ]);

        // Circular hierarchy: setting parent's parent_id to its own child must fail
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $parent), [
                'name' => 'Home Cleaning',
                'slug' => 'home-cleaning',
                'parent_id' => $child->id,
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('parent_id');

        // Remove image
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $parent), [
                'name' => 'Home Cleaning',
                'slug' => 'home-cleaning',
                'remove_image' => '1',
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $parent->refresh();
        $this->assertNull($parent->image);
        Storage::disk('public')->assertMissing($imagePath);

        // Uploading category image without image_alt fails validation
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $parent), [
                'name' => 'Home Cleaning',
                'slug' => 'home-cleaning',
                'image' => UploadedFile::fake()->image('cleaning.png', 500, 600),
                'is_active' => '1',
            ])
            ->assertSessionHasErrors('image_alt');

        // Uploading with image_alt stores cropped 720x800 WebP
        $this->actingAs($admin, 'admin')
            ->put(route('admin.categories.update', $parent), [
                'name' => 'Home Cleaning',
                'slug' => 'home-cleaning',
                'image' => UploadedFile::fake()->image('cleaning.png', 500, 600),
                'image_alt' => 'Home cleaning technician with vacuum',
                'is_active' => '1',
            ])
            ->assertSessionHasNoErrors();

        $parent->refresh();
        $this->assertSame('Home cleaning technician with vacuum', $parent->image_alt);
        $this->assertStringEndsWith('.webp', (string) $parent->image);
        Storage::disk('public')->assertExists($parent->image);
    }

    public function test_t010_category_and_browse_pagination_excludes_inactive_products(): void
    {
        $category = Category::create([
            'name' => 'Appliances',
            'slug' => 'appliances',
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'title' => 'Active Vacuum Cleaner',
            'slug' => 'active-vacuum',
            'sku' => 'VAC-001',
            'price' => 4999,
            'stock_qty' => 5,
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $category->id,
            'title' => 'Hidden Inactive Mop',
            'slug' => 'hidden-mop',
            'sku' => 'MOP-001',
            'price' => 999,
            'stock_qty' => 5,
            'is_active' => false,
        ]);

        $this->get(route('categories.show', $category->slug))
            ->assertOk()
            ->assertSee('Active Vacuum Cleaner')
            ->assertDontSee('Hidden Inactive Mop');

        $this->get(route('browse', ['type' => 'products', 'category' => $category->slug]))
            ->assertOk()
            ->assertSee('Active Vacuum Cleaner')
            ->assertDontSee('Hidden Inactive Mop');
    }
}
