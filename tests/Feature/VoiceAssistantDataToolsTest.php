<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\EventCategory;
use App\Models\EventPerformer;
use App\Models\EventRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceBooking;
use App\Models\User;
use App\Services\VoiceAssistant\MaartoToolRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantDataToolsTest extends TestCase
{
    use RefreshDatabase;

    private MaartoToolRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'test-key-data-tools',
            'voice_assistant.gemini.text_model' => 'gemini-3.8-flash',
        ]);

        $this->registry = app(MaartoToolRegistry::class);
    }

    public function test_search_products_filters_by_natural_language_brand_subcategory_and_price(): void
    {
        $appliances = Category::create(['name' => 'Home Appliances', 'slug' => 'home-appliances', 'is_active' => true]);
        $washers = Category::create(['parent_id' => $appliances->id, 'name' => 'Washing Machines', 'slug' => 'washing-machines', 'is_active' => true]);
        $brand = Brand::create(['name' => 'LG', 'slug' => 'lg', 'is_active' => true]);

        Product::create([
            'category_id' => $appliances->id,
            'subcategory_id' => $washers->id,
            'brand_id' => $brand->id,
            'title' => 'LG 7kg Front Load Washing Machine',
            'slug' => 'lg-7kg-washing-machine',
            'price' => 18500,
            'stock_qty' => 5,
            'variants' => ['Silver', 'White'],
            'rating_avg' => 4.6,
            'rating_count' => 12,
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $appliances->id,
            'subcategory_id' => $washers->id,
            'brand_id' => $brand->id,
            'title' => 'LG 10kg Premium Washing Machine',
            'slug' => 'lg-10kg-washing-machine',
            'price' => 32000,
            'stock_qty' => 3,
            'is_active' => true,
        ]);

        Product::create([
            'category_id' => $appliances->id,
            'subcategory_id' => $washers->id,
            'brand_id' => $brand->id,
            'title' => 'Hidden Inactive Washer',
            'slug' => 'hidden-inactive-washer',
            'price' => 12000,
            'stock_qty' => 10,
            'is_active' => false,
        ]);

        $tool = $this->registry->getAllowed('search_products', null);
        $res = $tool->execute([
            'query' => 'washing machine',
            'brand' => 'LG',
            'subcategory' => 'washing-machines',
            'max_price' => 20000,
            'in_stock_only' => true,
        ], null);

        $this->assertTrue($res['data']['found']);
        $this->assertSame(1, $res['data']['total_matching']);
        $this->assertSame('LG 7kg Front Load Washing Machine', $res['data']['products'][0]['title']);
        $this->assertSame(18500.0, $res['data']['products'][0]['price_inr']);
        $this->assertSame(['Silver', 'White'], $res['data']['products'][0]['variants']);

        // Zero match honesty
        $empty = $tool->execute(['query' => 'washing machine', 'max_price' => 1000], null);
        $this->assertFalse($empty['data']['found']);
        $this->assertSame(0, $empty['data']['total_matching']);
    }

    public function test_get_product_details_exposes_only_approved_reviews_without_pii(): void
    {
        $cat = Category::create(['name' => 'Kitchen', 'slug' => 'kitchen', 'is_active' => true]);
        $prod = Product::create([
            'category_id' => $cat->id,
            'title' => 'Maarto Mixer Grinder',
            'slug' => 'maarto-mixer-grinder',
            'price' => 3499,
            'tax_rate' => 18,
            'stock_qty' => 8,
            'variants' => ['500W', '750W'],
            'specifications' => ['warranty' => '2 Years'],
            'is_active' => true,
        ]);

        $reviewer = User::factory()->create(['name' => 'Asha Reddy', 'email' => 'asha.private@example.com', 'status' => 'active']);

        Review::create([
            'user_id' => $reviewer->id,
            'reviewable_type' => Product::class,
            'reviewable_id' => $prod->id,
            'rating' => 5,
            'title' => 'Powerful motor',
            'comment' => 'Works quietly every morning.',
            'is_approved' => true,
        ]);
        Review::create([
            'user_id' => $reviewer->id,
            'reviewable_type' => Product::class,
            'reviewable_id' => $prod->id,
            'rating' => 1,
            'title' => 'Unapproved spam',
            'comment' => 'Should never appear.',
            'is_approved' => false,
        ]);

        $tool = $this->registry->getAllowed('get_product_details', null);
        $res = $tool->execute(['slug' => 'maarto-mixer-grinder'], null);

        $this->assertTrue($res['data']['found']);
        $this->assertCount(1, $res['data']['recent_approved_reviews']);
        $this->assertSame('Asha', $res['data']['recent_approved_reviews'][0]['author']);
        $this->assertStringNotContainsString('asha.private@example.com', json_encode($res));
        $this->assertStringNotContainsString('Unapproved spam', json_encode($res));
    }

    public function test_search_categories_and_services_honestly_report_missing_provider_module(): void
    {
        $home = Category::create(['name' => 'Home Care', 'slug' => 'home-care', 'is_active' => true]);
        $elec = Category::create(['parent_id' => $home->id, 'name' => 'Electrical', 'slug' => 'electrical', 'is_active' => true]);
        Service::create([
            'category_id' => $home->id,
            'subcategory_id' => $elec->id,
            'title' => 'Electrician Inspection & Repair',
            'slug' => 'electrician-inspection-repair',
            'starting_price' => 299,
            'duration_minutes' => 45,
            'included_features' => ['Safety check', 'Minor wiring fix'],
            'addons' => ['Switch replacement'],
            'is_active' => true,
        ]);

        $catTool = $this->registry->getAllowed('search_categories', null);
        $catRes = $catTool->execute(['only_parents' => true], null);
        $this->assertTrue($catRes['data']['found']);
        $this->assertSame('Electrical', $catRes['data']['categories'][0]['subcategories'][0]['name']);

        $svcTool = $this->registry->getAllowed('search_services', null);
        $svcRes = $svcTool->execute(['query' => 'electrician'], null);
        $this->assertTrue($svcRes['data']['found']);
        $this->assertTrue($svcRes['data']['location_missing']);
        $this->assertFalse($svcRes['data']['service_providers_module_available']);
        $this->assertContains('09:00-11:00', $svcRes['data']['standard_booking_slots']);

        $detailTool = $this->registry->getAllowed('get_service_details', null);
        $detailRes = $detailTool->execute(['slug' => 'electrician-inspection-repair'], null);
        $this->assertTrue($detailRes['data']['found']);
        $this->assertSame(['Switch replacement'], $detailRes['data']['service']['addons']);
    }

    public function test_search_events_explains_enquiry_only_workflow(): void
    {
        $cat = EventCategory::create(['name' => 'Weddings', 'slug' => 'weddings', 'description' => 'Full celebration setups', 'is_active' => true]);
        EventPerformer::create([
            'event_category_id' => $cat->id,
            'name' => 'DJ Rhythm',
            'slug' => 'dj-rhythm',
            'category_label' => 'DJ & Music',
            'starting_price' => 15000,
            'is_active' => true,
        ]);

        $tool = $this->registry->getAllowed('search_events', null);
        $res = $tool->execute(['query' => 'DJ'], null);

        $this->assertTrue($res['data']['found']);
        $this->assertSame('consultation_enquiry_only', $res['data']['workflow']);
        $this->assertSame('DJ Rhythm', $res['data']['performers'][0]['name']);
        $this->assertSame(15000.0, $res['data']['performers'][0]['starting_price_inr']);
        $this->assertNotEmpty($res['data']['booking_requirements']);
    }

    public function test_private_customer_tools_hidden_from_guests_and_unverified_users(): void
    {
        $unverified = User::factory()->create([
            'status' => 'active',
            'email_verified_at' => null,
            'phone_verified_at' => null,
        ]);

        $guestTools = collect($this->registry->declarationsFor(null))->pluck('name')->all();
        $unverifiedTools = collect($this->registry->declarationsFor($unverified))->pluck('name')->all();

        foreach (['list_my_orders', 'get_my_order_details', 'list_my_bookings', 'get_my_booking_details', 'list_my_event_requests'] as $privateTool) {
            $this->assertNotContains($privateTool, $guestTools);
            $this->assertNotContains($privateTool, $unverifiedTools);
            $this->assertNull($this->registry->getAllowed($privateTool, null));
            $this->assertNull($this->registry->getAllowed($privateTool, $unverified));
        }

        // Arbitrary/SQL tool names are always rejected
        $this->assertNull($this->registry->getAllowed('execute_sql', $unverified));
    }

    public function test_verified_customer_only_sees_own_orders_bookings_events_and_no_verification_pin(): void
    {
        $alice = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
        $bob = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);

        $orderA = Order::create([
            'order_number' => 'MRT-ORD-ALICE01',
            'user_id' => $alice->id,
            'subtotal' => 1000,
            'discount_amount' => 100,
            'tax_amount' => 162,
            'delivery_charge' => 0,
            'total_amount' => 1062,
            'payable_amount' => 1062,
            'payment_status' => 'paid',
            'status' => 'shipped',
            'tracking_number' => 'TRK-9911',
            'address_snapshot' => ['label' => 'Home', 'city' => 'Hyderabad', 'address_line_1' => '123 Secret Lane', 'phone' => '9876543210'],
        ]);
        OrderItem::create([
            'order_id' => $orderA->id,
            'product_title' => 'Filter Cartridge',
            'quantity' => 2,
            'unit_price' => 500,
            'line_total' => 1000,
        ]);

        Order::create([
            'order_number' => 'MRT-ORD-BOB0001',
            'user_id' => $bob->id,
            'subtotal' => 500,
            'total_amount' => 500,
            'payable_amount' => 500,
            'payment_status' => 'paid',
            'status' => 'delivered',
        ]);

        $cat = Category::create(['name' => 'Cleaning', 'slug' => 'cleaning', 'is_active' => true]);
        $svc = Service::create(['category_id' => $cat->id, 'title' => 'Sofa Cleaning', 'slug' => 'sofa-cleaning', 'starting_price' => 699, 'is_active' => true]);

        ServiceBooking::create([
            'booking_number' => 'MRT-BOOK-ALICE1',
            'user_id' => $alice->id,
            'service_id' => $svc->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_slot' => '11:00-13:00',
            'total_amount' => 699,
            'status' => 'confirmed',
            'technician_name' => 'Raju',
            'technician_phone' => '9999988888',
            'verification_pin' => '4829',
        ]);

        ServiceBooking::create([
            'booking_number' => 'MRT-BOOK-BOB001',
            'user_id' => $bob->id,
            'service_id' => $svc->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_slot' => '14:00-16:00',
            'total_amount' => 699,
            'status' => 'confirmed',
        ]);

        $evtCat = EventCategory::create(['name' => 'Birthday', 'slug' => 'birthday', 'is_active' => true]);
        EventRequest::create([
            'request_number' => 'MRT-EVT-ALICE01',
            'user_id' => $alice->id,
            'event_category_id' => $evtCat->id,
            'customer_name' => 'Alice',
            'mobile_number' => '9000011111',
            'event_date' => now()->addDays(10)->toDateString(),
            'address' => 'Secret Party Hall',
            'city' => 'Hyderabad',
            'status' => 'pending',
        ]);

        // Alice can fetch her own order (without secret street/phone)
        $orderDetail = $this->registry->getAllowed('get_my_order_details', $alice)
            ->execute(['order_number' => 'MRT-ORD-ALICE01'], $alice);
        $this->assertTrue($orderDetail['data']['found']);
        $this->assertSame('shipped', $orderDetail['data']['order']['status']);
        $this->assertStringNotContainsString('123 Secret Lane', json_encode($orderDetail));
        $this->assertStringNotContainsString('9876543210', json_encode($orderDetail));

        // Alice CANNOT access Bob's order
        $bobOrderAttempt = $this->registry->getAllowed('get_my_order_details', $alice)
            ->execute(['order_number' => 'MRT-ORD-BOB0001'], $alice);
        $this->assertFalse($bobOrderAttempt['data']['found']);

        // Alice's booking hides verification_pin & technician_phone
        $bookingDetail = $this->registry->getAllowed('get_my_booking_details', $alice)
            ->execute(['booking_number' => 'MRT-BOOK-ALICE1'], $alice);
        $this->assertTrue($bookingDetail['data']['found']);
        $this->assertSame('Raju', $bookingDetail['data']['booking']['technician_name']);
        $this->assertStringNotContainsString('4829', json_encode($bookingDetail));
        $this->assertStringNotContainsString('9999988888', json_encode($bookingDetail));

        // Alice CANNOT access Bob's booking
        $bobBookingAttempt = $this->registry->getAllowed('get_my_booking_details', $alice)
            ->execute(['booking_number' => 'MRT-BOOK-BOB001'], $alice);
        $this->assertFalse($bobBookingAttempt['data']['found']);

        // Event request reports is_confirmed = false when pending
        $evtRes = $this->registry->getAllowed('list_my_event_requests', $alice)->execute([], $alice);
        $this->assertTrue($evtRes['data']['found']);
        $this->assertFalse($evtRes['data']['event_requests'][0]['is_confirmed']);
    }

    public function test_orchestrator_audits_denied_private_tool_calls_from_guests(): void
    {
        Http::fakeSequence()
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [[
                            'functionCall' => [
                                'name' => 'list_my_orders',
                                'args' => [],
                            ],
                        ]],
                    ],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => [
                        'role' => 'model',
                        'parts' => [['text' => 'Please sign in and verify your account to view your orders.']],
                    ],
                ]],
            ]);

        $res = $this->postJson('/voice-assistant/message', [
            'message' => 'Show my orders',
            'language' => 'en-IN',
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('ai_messages', [
            'role' => 'tool',
            'tool_name' => 'list_my_orders',
            'content' => 'Executed tool list_my_orders (denied)',
        ]);
    }
}
