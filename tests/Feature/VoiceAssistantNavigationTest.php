<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\VoiceAssistant\ActionPayloadValidator;
use App\Services\VoiceAssistant\Tools\OpenPageTool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAssistantNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'voice_assistant.enabled' => true,
            'voice_assistant.gemini.api_key' => 'test-key-nav',
            'voice_assistant.gemini.text_model' => 'gemini-3.8-flash',
        ]);
    }

    public function test_all_public_approved_destinations_resolve_to_existing_routes(): void
    {
        $tool = app(OpenPageTool::class);

        $expected = [
            'home' => '/',
            'products' => '/browse?type=products',
            'services' => '/browse?type=services',
            'events' => '/events',
            'cart' => '/cart',
        ];

        foreach ($expected as $destination => $expectedUrl) {
            $res = $tool->executeWithContext(['destination' => $destination], null, null);
            $this->assertTrue($res['data']['navigated'], "Destination {$destination} should navigate for guests.");
            $this->assertSame($expectedUrl, $res['data']['url']);
            $this->assertSame('open_page', $res['actions'][0]['type']);
            $this->assertTrue($res['actions'][0]['auto']);
        }
    }

    public function test_protected_destinations_block_guests_and_unverified_but_allow_verified_customers(): void
    {
        $tool = app(OpenPageTool::class);
        $unverified = User::factory()->create(['status' => 'active', 'email_verified_at' => null, 'phone_verified_at' => null]);
        $verified = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);

        $expected = [
            'orders' => '/my-orders',
            'bookings' => '/my-bookings',
            'support' => '/support',
        ];

        foreach ($expected as $destination => $expectedUrl) {
            // Guest
            $guestRes = $tool->executeWithContext(['destination' => $destination], null, null);
            $this->assertFalse($guestRes['data']['navigated']);
            $this->assertTrue($guestRes['data']['requires_login']);
            $this->assertFalse($guestRes['actions'][0]['auto']);
            $this->assertSame('/login', $guestRes['actions'][0]['url']);

            // Unverified customer
            $unvRes = $tool->executeWithContext(['destination' => $destination], $unverified, null);
            $this->assertFalse($unvRes['data']['navigated']);
            $this->assertTrue($unvRes['data']['requires_verification']);
            $this->assertSame('/email/verify', $unvRes['actions'][0]['url']);

            // Verified customer
            $verRes = $tool->executeWithContext(['destination' => $destination], $verified, null);
            $this->assertTrue($verRes['data']['navigated']);
            $this->assertSame($expectedUrl, $verRes['data']['url']);
            $this->assertTrue($verRes['actions'][0]['auto']);
        }
    }

    public function test_contextual_second_result_navigation_and_go_back(): void
    {
        $cat = Category::create(['name' => 'Appliances', 'slug' => 'appliances', 'is_active' => true]);
        Product::create([
            'category_id' => $cat->id,
            'title' => 'First Washing Machine',
            'slug' => 'first-washing-machine',
            'price' => 15000,
            'stock_qty' => 4,
            'is_featured' => true,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $cat->id,
            'title' => 'Second Washing Machine',
            'slug' => 'second-washing-machine',
            'price' => 18000,
            'stock_qty' => 2,
            'is_featured' => false,
            'is_active' => true,
        ]);

        Http::fakeSequence()
            // Turn 1: search_products
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'search_products', 'args' => ['query' => 'washing machine']]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'I found two washing machines.']]],
                ]],
            ])
            // Turn 2: "Show me the second one"
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'open_page', 'args' => ['destination' => 'result_item', 'result_index' => 2]]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Opening the second washing machine now.']]],
                ]],
            ])
            // Turn 3: "Go back"
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'open_page', 'args' => ['destination' => 'back']]]]],
                ]],
            ])
            ->push([
                'candidates' => [[
                    'content' => ['role' => 'model', 'parts' => [['text' => 'Going back to the previous page.']]],
                ]],
            ]);

        $guest = ['maarto_va_guest_key' => 'guest-nav-context'];

        $r1 = $this->withSession($guest)->postJson('/voice-assistant/message', [
            'message' => 'Find washing machines',
            'language' => 'en-IN',
        ]);
        $r1->assertOk();
        $uuid = $r1->json('conversation_uuid');

        $r2 = $this->withSession($guest)->postJson('/voice-assistant/message', [
            'message' => 'Show me the second one',
            'conversation_uuid' => $uuid,
            'language' => 'en-IN',
        ]);
        $r2->assertOk()
            ->assertJsonPath('actions.0.type', 'open_page')
            ->assertJsonPath('actions.0.destination', 'result_item')
            ->assertJsonPath('actions.0.url', '/products/second-washing-machine')
            ->assertJsonPath('actions.0.auto', true);

        $r3 = $this->withSession($guest)->postJson('/voice-assistant/message', [
            'message' => 'Go back',
            'conversation_uuid' => $uuid,
            'language' => 'en-IN',
        ]);
        $r3->assertOk()
            ->assertJsonPath('actions.0.type', 'go_back')
            ->assertJsonPath('actions.0.auto', true);
    }

    public function test_disallowed_destinations_and_evil_urls_are_rejected(): void
    {
        $tool = app(OpenPageTool::class);

        $bad = $tool->executeWithContext(['destination' => 'admin'], null, null);
        $this->assertFalse($bad['data']['navigated']);
        $this->assertEmpty($bad['actions']);

        $validator = new ActionPayloadValidator();
        $clean = $validator->sanitize([
            ['type' => 'open_page', 'destination' => 'admin', 'url' => '/admin/dashboard'],
            ['type' => 'open_page', 'destination' => 'result_item', 'url' => '/admin/users'],
            ['type' => 'open_page', 'destination' => 'products', 'url' => 'https://evil.example'],
            ['type' => 'open_page', 'destination' => 'result_item', 'url' => '/products/lg-washer'],
            ['type' => 'go_back', 'label' => 'Back'],
        ]);

        $this->assertCount(2, $clean);
        $this->assertSame('/products/lg-washer', $clean[0]['url']);
        $this->assertSame('go_back', $clean[1]['type']);
    }

    public function test_result_item_without_previous_results_fails_safely(): void
    {
        $tool = app(OpenPageTool::class);
        $res = $tool->executeWithContext(['destination' => 'result_item', 'result_index' => 2], null, null);

        $this->assertFalse($res['data']['navigated']);
        $this->assertSame('no_previous_results', $res['data']['reason']);
        $this->assertEmpty($res['actions']);
    }
}
