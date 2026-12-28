<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationTemplate extends Model
{
    public const CHANNELS = ['in_app', 'sms', 'fcm'];

    protected $fillable = [
        'event_type',
        'channel',
        'category',
        'title',
        'message',
        'placeholders',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'placeholders' => 'array',
            'is_enabled' => 'boolean',
        ];
    }

    /**
     * Strictly literal placeholder substitution ({key} -> scalar string).
     * Never evaluates PHP, Blade, or arbitrary expressions.
     *
     * @param  array<string, scalar|null>  $context
     * @return array{title: string, message: string}
     */
    public function render(array $context): array
    {
        return self::renderStrings($this->title, $this->message, $context);
    }

    /**
     * @param  array<string, scalar|null>  $context
     * @return array{title: string, message: string}
     */
    public static function renderStrings(string $title, string $message, array $context): array
    {
        $map = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value)) {
                $cleanKey = preg_replace('/[^A-Za-z0-9_]/', '', (string) $key);
                if ($cleanKey !== '') {
                    $map['{' . $cleanKey . '}'] = trim(strip_tags((string) $value));
                }
            }
        }

        return [
            'title' => mb_substr(strtr($title, $map), 0, 180),
            'message' => mb_substr(strtr($message, $map), 0, 1000),
        ];
    }

    /**
     * Centralized default notification templates for all Batch 02A events.
     *
     * @return array<string, array{category: string, title: string, message: string, placeholders: array<int, string>, channels: array<int, string>}>
     */
    public static function defaultCatalog(): array
    {
        return [
            // Orders & Payments
            'order_placed' => [
                'category' => 'order',
                'title' => 'Order Placed',
                'message' => 'Your order {order_number} for Rs.{amount} has been placed successfully.',
                'placeholders' => ['order_number', 'amount', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'payment_succeeded' => [
                'category' => 'payment',
                'title' => 'Payment Received',
                'message' => 'Payment of Rs.{amount} for order {order_number} was successful.',
                'placeholders' => ['order_number', 'amount', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'payment_failed' => [
                'category' => 'payment',
                'title' => 'Payment Failed',
                'message' => 'Payment for order {order_number} could not be completed. Please retry from My Orders.',
                'placeholders' => ['order_number', 'amount', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'order_confirmed' => [
                'category' => 'order',
                'title' => 'Order Confirmed',
                'message' => 'Your order {order_number} has been confirmed and is being prepared.',
                'placeholders' => ['order_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'order_dispatched' => [
                'category' => 'order',
                'title' => 'Order Dispatched',
                'message' => 'Your order {order_number} has been dispatched. Status: {status}.',
                'placeholders' => ['order_number', 'status', 'courier'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'shipment_out_for_delivery' => [
                'category' => 'order',
                'title' => 'Out for Delivery',
                'message' => 'Your order {order_number} is out for delivery today.',
                'placeholders' => ['order_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'order_delivered' => [
                'category' => 'order',
                'title' => 'Order Delivered',
                'message' => 'Your order {order_number} has been delivered. Thank you for shopping with Maarto!',
                'placeholders' => ['order_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'order_cancelled' => [
                'category' => 'order',
                'title' => 'Order Cancelled',
                'message' => 'Your order {order_number} has been cancelled. {note}',
                'placeholders' => ['order_number', 'status', 'note'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'refund_initiated' => [
                'category' => 'payment',
                'title' => 'Refund Initiated',
                'message' => 'A refund of Rs.{amount} for order {order_number} has been initiated.',
                'placeholders' => ['order_number', 'amount', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'refund_processed' => [
                'category' => 'payment',
                'title' => 'Refund Processed',
                'message' => 'Your refund of Rs.{amount} for order {order_number} has been processed.',
                'placeholders' => ['order_number', 'amount', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],

            // Service Bookings
            'booking_created' => [
                'category' => 'booking',
                'title' => 'Booking Submitted',
                'message' => 'Your service booking {booking_number} has been submitted and is pending confirmation.',
                'placeholders' => ['booking_number', 'service_name', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'booking_confirmed' => [
                'category' => 'booking',
                'title' => 'Booking Confirmed',
                'message' => 'Your booking {booking_number} is confirmed.',
                'placeholders' => ['booking_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'technician_assigned' => [
                'category' => 'booking',
                'title' => 'Technician Assigned',
                'message' => 'Technician {technician_name} has been assigned to booking {booking_number}.',
                'placeholders' => ['booking_number', 'technician_name', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'booking_status_updated' => [
                'category' => 'booking',
                'title' => 'Booking {status}',
                'message' => 'Your booking {booking_number} status is now {status}.',
                'placeholders' => ['booking_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'booking_extra_parts_proposed' => [
                'category' => 'booking',
                'title' => 'Approval Needed: Extra Parts',
                'message' => 'Additional part {part_name} (Rs.{amount}) was proposed for booking {booking_number}. Please review and approve.',
                'placeholders' => ['booking_number', 'part_name', 'amount'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'booking_extra_parts_responded' => [
                'category' => 'booking',
                'title' => 'Extra Parts Update',
                'message' => 'Your extra parts decision ({status}) for booking {booking_number} has been recorded.',
                'placeholders' => ['booking_number', 'status'],
                'channels' => ['in_app', 'fcm'],
            ],

            // Events
            'event_request_submitted' => [
                'category' => 'event',
                'title' => 'Event Request Received',
                'message' => 'Your event request {request_number} has been received by the Maarto Events team.',
                'placeholders' => ['request_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'event_status_updated' => [
                'category' => 'event',
                'title' => 'Event Request Updated',
                'message' => 'Your event request {request_number} status is now {status}.',
                'placeholders' => ['request_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],

            // Referrals & Wallet
            'referral_registered' => [
                'category' => 'referral',
                'title' => 'New Referral Registered',
                'message' => '{referred_name} joined Maarto using your referral code.',
                'placeholders' => ['referred_name'],
                'channels' => ['in_app', 'fcm'],
            ],
            'referral_welcome' => [
                'category' => 'referral',
                'title' => 'Referral Applied',
                'message' => 'You joined Maarto using {referrer_name} referral invite.',
                'placeholders' => ['referrer_name'],
                'channels' => ['in_app'],
            ],
            'referral_commission_credited' => [
                'category' => 'wallet',
                'title' => 'Referral Commission Credited',
                'message' => 'Rs.{amount} referral commission has been credited to your Maarto Wallet.',
                'placeholders' => ['amount', 'reference'],
                'channels' => ['in_app', 'fcm'],
            ],
            'wallet_credit' => [
                'category' => 'wallet',
                'title' => 'Wallet Credited',
                'message' => 'Rs.{amount} has been credited to your Maarto Wallet. Ref: {reference}.',
                'placeholders' => ['amount', 'reference'],
                'channels' => ['in_app', 'fcm'],
            ],
            'wallet_debit' => [
                'category' => 'wallet',
                'title' => 'Wallet Debited',
                'message' => 'Rs.{amount} was used from your Maarto Wallet. Ref: {reference}.',
                'placeholders' => ['amount', 'reference'],
                'channels' => ['in_app', 'fcm'],
            ],
            'wallet_refund' => [
                'category' => 'wallet',
                'title' => 'Wallet Refunded',
                'message' => 'Rs.{amount} has been refunded to your Maarto Wallet. Ref: {reference}.',
                'placeholders' => ['amount', 'reference'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
            'wallet_transaction_failed' => [
                'category' => 'wallet',
                'title' => 'Wallet Transaction Issue',
                'message' => 'A wallet transaction ({reference}) could not be completed. Please contact support if needed.',
                'placeholders' => ['reference', 'status'],
                'channels' => ['in_app'],
            ],
            'promotional_offer' => [
                'category' => 'promotion',
                'title' => '{title}',
                'message' => '{message}',
                'placeholders' => ['title', 'message'],
                'channels' => ['in_app', 'fcm'],
            ],
            'support_ticket_updated' => [
                'category' => 'general',
                'title' => 'Support Ticket Update',
                'message' => 'Your support ticket {ticket_number} has been updated ({status}).',
                'placeholders' => ['ticket_number', 'status'],
                'channels' => ['in_app', 'sms', 'fcm'],
            ],
        ];
    }

    public static function seedDefaults(): void
    {
        foreach (self::defaultCatalog() as $eventType => $def) {
            foreach ($def['channels'] as $channel) {
                self::firstOrCreate(
                    ['event_type' => $eventType, 'channel' => $channel],
                    [
                        'category' => $def['category'],
                        'title' => $def['title'],
                        'message' => $def['message'],
                        'placeholders' => $def['placeholders'],
                        'is_enabled' => true,
                    ]
                );
            }
        }
    }
}
