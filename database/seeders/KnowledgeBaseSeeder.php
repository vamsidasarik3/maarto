<?php

namespace Database\Seeders;

use App\Models\AiKnowledgeEntry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class KnowledgeBaseSeeder extends Seeder
{
    public function run(): void
    {
        // Seed admin RBAC permissions for Knowledge Base & Assistant management
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['voice_assistant.view', 'voice_assistant.manage'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'admin']);
        }
        $superAdmin = Role::where('name', 'Super Admin')->where('guard_name', 'admin')->first();
        if ($superAdmin) {
            $superAdmin->givePermissionTo(['voice_assistant.view', 'voice_assistant.manage']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $entries = [
            [
                'category' => 'orders',
                'slug' => 'how-to-place-an-order',
                'title' => 'How to Place a Product Order',
                'content' => 'Browse Products, choose any required variant and quantity, add items to your Shopping Cart, open Checkout, select or add a saved delivery address, apply any eligible coupon or wallet balance, choose an enabled payment method, and place your order.',
                'keywords' => ['order', 'buy', 'checkout', 'place order', 'purchase', 'cart'],
                'source_url' => '/browse?type=products',
                'sort_order' => 1,
            ],
            [
                'category' => 'orders',
                'slug' => 'how-to-track-order',
                'title' => 'How to Track Your Order',
                'content' => 'Sign in and visit My Orders to view real-time order status, payment status, courier carrier, tracking number, and downloadable invoice. You can also ask me to check your latest order once signed in.',
                'keywords' => ['track', 'tracking', 'status', 'shipment', 'where is my order'],
                'source_url' => '/my-orders',
                'sort_order' => 2,
            ],
            [
                'category' => 'booking',
                'slug' => 'how-to-book-a-service',
                'title' => 'How to Book a Home Service',
                'content' => 'Browse Services, pick the service you need, select a future date and one of the standard time slots (09:00-11:00, 11:00-13:00, 14:00-16:00, 16:00-18:00), choose your saved address and any optional add-ons, and submit the booking. A verified technician is assigned after confirmation, and you receive a booking reference number.',
                'keywords' => ['book', 'booking', 'service', 'slot', 'appointment', 'technician', 'schedule'],
                'source_url' => '/browse?type=services',
                'sort_order' => 3,
            ],
            [
                'category' => 'booking',
                'slug' => 'extra-parts-approval-rule',
                'title' => 'Service Pricing & Extra Parts Approval',
                'content' => 'Service bookings carry upfront starting prices. If a technician identifies any additional spare parts or scope changes during a visit, they must propose them digitally and obtain your explicit approval in My Bookings before proceeding.',
                'keywords' => ['extra parts', 'spare parts', 'pricing', 'approval', 'charges'],
                'source_url' => '/my-bookings',
                'sort_order' => 4,
            ],
            [
                'category' => 'payment',
                'slug' => 'available-payment-methods',
                'title' => 'Available Payment Methods',
                'content' => 'Supported checkout options are controlled live by Maarto store settings (Cash on Delivery, Maarto Wallet balance, and online payments via Razorpay when enabled). Card numbers and CVV details are never stored on Maarto servers.',
                'keywords' => ['payment', 'pay', 'cod', 'cash on delivery', 'upi', 'card', 'razorpay', 'wallet'],
                'source_url' => '/cart',
                'sort_order' => 5,
            ],
            [
                'category' => 'delivery',
                'slug' => 'delivery-charges-info',
                'title' => 'Delivery Charges & Free Shipping',
                'content' => 'Delivery charges, free-delivery thresholds, and any pincode-specific delivery rules are calculated dynamically at checkout from live Maarto store settings. Check the live store values attached to this answer for exact current rates.',
                'keywords' => ['delivery', 'shipping', 'charges', 'fee', 'free delivery', 'pincode'],
                'source_url' => '/cart',
                'sort_order' => 6,
            ],
            [
                'category' => 'cancellation',
                'slug' => 'how-to-cancel-order-or-booking',
                'title' => 'Order & Service Cancellation Policy',
                'content' => 'Product orders can be cancelled before shipment for a full refund. Service bookings may be cancelled or rescheduled prior to technician dispatch. To request cancellation on an active order or booking, please open a Customer Support ticket with your reference number.',
                'keywords' => ['cancel', 'cancellation', 'reschedule', 'stop order'],
                'source_url' => '/refund-policy',
                'sort_order' => 7,
            ],
            [
                'category' => 'refund',
                'slug' => 'refund-policy-summary',
                'title' => 'Refund Policy & Timelines',
                'content' => 'Eligible prepaid cancellations and approved damaged/defective returns are refunded to your Maarto Wallet or original payment method. Wallet credits reflect immediately upon approval; gateway refunds (card/UPI/netbanking) typically settle in 5–7 business days depending on your bank.',
                'keywords' => ['refund', 'money back', 'return', 'defective', 'damaged', 'timeline'],
                'source_url' => '/refund-policy',
                'sort_order' => 8,
            ],
            [
                'category' => 'privacy',
                'slug' => 'privacy-policy-summary',
                'title' => 'Privacy Policy',
                'content' => 'Maarto collects only data required for home services, product orders, and event enquiries. Saved addresses are strictly isolated per authenticated customer. Referral views display only names, levels, and join dates—never private emails or phone numbers.',
                'keywords' => ['privacy', 'data', 'security', 'personal information'],
                'source_url' => '/privacy-policy',
                'sort_order' => 9,
            ],
            [
                'category' => 'terms',
                'slug' => 'terms-and-conditions-summary',
                'title' => 'Terms & Conditions',
                'content' => 'Maarto connects customers with verified home service professionals, curated products, and event performers. Customers must maintain accurate contact details. Event performer requests are consultation enquiries confirmed by the Maarto Events team.',
                'keywords' => ['terms', 'conditions', 'rules', 'policy'],
                'source_url' => '/terms',
                'sort_order' => 10,
            ],
            [
                'category' => 'support',
                'slug' => 'contact-customer-support',
                'title' => 'How to Contact Customer Support',
                'content' => 'Signed-in verified customers can raise and track support tickets directly from the Help & Support page (categories: booking, order, wallet, referral, account, general). You can also contact Maarto using the live support email and phone from store settings.',
                'keywords' => ['support', 'help', 'contact', 'ticket', 'complaint', 'human', 'agent', 'issue'],
                'source_url' => '/support',
                'sort_order' => 11,
            ],
            [
                'category' => 'faq',
                'slug' => 'event-enquiry-faq',
                'title' => 'How Event Performer Enquiries Work',
                'content' => 'Choose an event category, select one or more performers, submit your date, venue, guest count, and budget range, and you will receive an MRT-EVT reference number. Final performer availability and pricing are confirmed by the Maarto Events team.',
                'keywords' => ['event', 'performer', 'dj', 'wedding', 'birthday', 'enquiry'],
                'source_url' => '/events',
                'sort_order' => 12,
            ],
        ];

        foreach ($entries as $entry) {
            AiKnowledgeEntry::firstOrCreate(
                ['slug' => $entry['slug']],
                array_merge($entry, ['language' => 'en-IN', 'is_active' => true])
            );
        }
    }
}
