<?php

namespace Database\Seeders;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoAddressSeeder extends Seeder
{
    public function run(): void
    {
        $demoUsers = User::query()
            ->where('email', 'like', '%@maarto.in')
            ->orderBy('id')
            ->get()
            ->keyBy('email');

        if ($demoUsers->isEmpty()) {
            return;
        }

        $addresses = [
            [
                'email' => 'demo.customer@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Aarav Sharma',
                'phone' => '9876543210',
                'address_line_1' => 'Plot 42, Road No 3, Gayatri Nagar',
                'address_line_2' => 'Near Hanuman Temple',
                'landmark' => 'Opp. BN Reddy Bus Stop',
                'locality' => 'BN Reddy Nagar',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500070',
                'is_default' => true,
            ],
            [
                'email' => 'demo.customer@maarto.in',
                'label' => '[DEMO] Work',
                'recipient_name' => 'Aarav Sharma',
                'phone' => '9876543210',
                'address_line_1' => 'Level 4, Cyber Pearl Tower B',
                'address_line_2' => 'HITEC City Main Road',
                'landmark' => 'Near Mindspace Circle',
                'locality' => 'Madhapur',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500081',
                'is_default' => false,
            ],
            [
                'email' => 'demo.priya@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Priya Reddy',
                'phone' => '9848011223',
                'address_line_1' => 'Flat 302, Sri Sai Residency',
                'address_line_2' => 'Saroornagar Main Road',
                'landmark' => 'Near LB Nagar Metro Station',
                'locality' => 'LB Nagar',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500074',
                'is_default' => true,
            ],
            [
                'email' => 'demo.rohan@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Rahul Verma',
                'phone' => '9848022334',
                'address_line_1' => 'H.No 16-11-740, Gaddiannaram',
                'address_line_2' => 'Chaitanyapuri Lane 2',
                'landmark' => 'Near Mega Theatre',
                'locality' => 'Dilsukhnagar',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500060',
                'is_default' => true,
            ],
            [
                'email' => 'demo.ananya@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Ananya Rao',
                'phone' => '9848033445',
                'address_line_1' => 'Flat 504, Vertex Lakeview',
                'address_line_2' => 'KPHB Phase 6',
                'landmark' => 'Near Forum Sujana Mall',
                'locality' => 'Kukatpally',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500072',
                'is_default' => true,
            ],
            [
                'email' => 'demo.karthik@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Karthik Nair',
                'phone' => '9848044556',
                'address_line_1' => 'Villa 18, My Home Avatar',
                'address_line_2' => 'ISB Road, Financial District',
                'landmark' => 'Near Wipro Circle',
                'locality' => 'Gachibowli',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500032',
                'is_default' => true,
            ],
            [
                'email' => 'demo.sneha@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Sneha Kapoor',
                'phone' => '9848055667',
                'address_line_1' => 'Flat 201, Aparna Serenity',
                'address_line_2' => 'Botanical Garden Road',
                'landmark' => 'Near AMB Cinemas',
                'locality' => 'Kondapur',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500084',
                'is_default' => true,
            ],
            [
                'email' => 'demo.vikram@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Vikram Patel',
                'phone' => '9848066778',
                'address_line_1' => '7-1-621, Sanjeeva Reddy Nagar',
                'address_line_2' => 'Main Road, Lane 4',
                'landmark' => 'Near Ameerpet Metro Interchange',
                'locality' => 'Ameerpet',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500038',
                'is_default' => true,
            ],
            [
                'email' => 'demo.meera@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Meera Iyer',
                'phone' => '9848077889',
                'address_line_1' => 'Flat 608, Candeur 40',
                'address_line_2' => 'Bollaram Road',
                'landmark' => 'Near Miyapur Cross Roads',
                'locality' => 'Miyapur',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500049',
                'is_default' => true,
            ],
            [
                'email' => 'demo.siddharth@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Rohit Deshmukh',
                'phone' => '9848088990',
                'address_line_1' => 'Plot 19, Prashanth Nagar',
                'address_line_2' => 'Warangal Highway',
                'landmark' => 'Near Uppal Stadium',
                'locality' => 'Uppal',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500039',
                'is_default' => true,
            ],
            [
                'email' => 'demo.divya@maarto.in',
                'label' => '[DEMO] Home',
                'recipient_name' => 'Divya Menon',
                'phone' => '9848099001',
                'address_line_1' => 'Flat 105, Green Park Towers',
                'address_line_2' => 'Vanasthalipuram Road',
                'landmark' => 'Near Rythu Bazaar',
                'locality' => 'BN Reddy Nagar',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500070',
                'is_default' => true,
            ],
            [
                'email' => 'demo.nikhil@maarto.in',
                'label' => '[DEMO] Other',
                'recipient_name' => 'Arjun Kulkarni',
                'phone' => '9848010203',
                'address_line_1' => 'Plot 88, Road No 12',
                'address_line_2' => 'Ayyappa Society',
                'landmark' => 'Near YSR Statue',
                'locality' => 'Madhapur',
                'city' => 'Hyderabad',
                'state' => 'Telangana',
                'postal_code' => '500081',
                'is_default' => true,
            ],
        ];

        foreach ($addresses as $data) {
            $user = $demoUsers->get($data['email']);
            if (!$user) {
                continue;
            }

            CustomerAddress::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'label' => $data['label'],
                ],
                [
                    'recipient_name' => $data['recipient_name'],
                    'phone' => $data['phone'],
                    'address_line_1' => $data['address_line_1'],
                    'address_line_2' => $data['address_line_2'],
                    'landmark' => $data['landmark'],
                    'locality' => $data['locality'],
                    'city' => $data['city'],
                    'state' => $data['state'],
                    'postal_code' => $data['postal_code'],
                    'country' => 'India',
                    'latitude' => null,
                    'longitude' => null,
                    'place_id' => null,
                    'is_default' => $data['is_default'],
                ]
            );
        }
    }
}
