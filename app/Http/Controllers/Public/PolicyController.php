<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class PolicyController extends Controller
{
    public function privacy(): View
    {
        return view('public.policies.show', [
            'title' => 'Privacy Policy',
            'subtitle' => 'How Maarto collects, uses, and safeguards your personal data.',
            'updatedAt' => 'December 2026',
            'sections' => [
                [
                    'heading' => '1. Information We Collect',
                    'body' => 'We collect only the information required to deliver home services, product orders, and event enquiries, including your name, mobile number, email address, saved service addresses, and booking details.',
                ],
                [
                    'heading' => '2. How We Use Your Data',
                    'body' => 'Your data is used to verify accounts via OTP or email, assign verified technicians, process orders and wallet credits, send booking/order updates, and provide customer support.',
                ],
                [
                    'heading' => '3. Payment & Address Security',
                    'body' => 'Online payments are processed through authorized payment gateways (such as Razorpay) without storing card numbers or CVV details on Maarto servers. Saved addresses are isolated per authenticated customer.',
                ],
                [
                    'heading' => '4. Referral & Account Privacy',
                    'body' => 'Referral network views display only member names, referral levels, and join dates—never private email addresses or phone numbers.',
                ],
            ],
        ]);
    }

    public function terms(): View
    {
        return view('public.policies.show', [
            'title' => 'Terms & Conditions',
            'subtitle' => 'Terms governing the use of the Maarto marketplace, services, products, and events.',
            'updatedAt' => 'December 2026',
            'sections' => [
                [
                    'heading' => '1. Marketplace Scope',
                    'body' => 'Maarto connects customers with verified home service professionals, curated home care products, and event performers.',
                ],
                [
                    'heading' => '2. Bookings, Pricing & Extra Parts',
                    'body' => 'Service bookings carry transparent upfront pricing. Any additional spare parts or scope changes identified during a visit require customer approval before execution.',
                ],
                [
                    'heading' => '3. Accounts & Acceptable Use',
                    'body' => 'Customers are responsible for maintaining accurate contact information and safeguarding account access. Abuse of referral codes, coupons, or OTP systems may result in account suspension.',
                ],
                [
                    'heading' => '4. Event Enquiries',
                    'body' => 'Event performer requests are handled as consultation enquiries; final performer availability and pricing are confirmed by the Maarto events team.',
                ],
            ],
        ]);
    }

    public function refund(): View
    {
        return view('public.policies.show', [
            'title' => 'Refund & Cancellation Policy',
            'subtitle' => 'Guidelines for product returns, service cancellations, and wallet/gateway refunds.',
            'updatedAt' => 'December 2026',
            'sections' => [
                [
                    'heading' => '1. Service Booking Cancellations',
                    'body' => 'Service bookings may be cancelled or rescheduled prior to technician dispatch. Eligible prepaid amounts are refunded to your Maarto Wallet or original payment method.',
                ],
                [
                    'heading' => '2. Product Orders & Returns',
                    'body' => 'Orders cancelled before shipment are eligible for a full refund. Damaged or defective items may be reported via Help & Support for replacement or refund.',
                ],
                [
                    'heading' => '3. Refund Timelines',
                    'body' => 'Wallet credits are reflected immediately upon approval. Gateway refunds (card/UPI/netbanking) typically settle within 5–7 business days depending on your bank.',
                ],
            ],
        ]);
    }
}
