<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralSetting extends Model
{
    protected $fillable = [
        'is_enabled',
        'referral_code_prefix',
        'maximum_levels',
        'commission_trigger',
        'allow_direct_commission',
        'allow_multilevel_commission',
        'allow_referral_checkout_benefit',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'maximum_levels' => 'integer',
            'allow_direct_commission' => 'boolean',
            'allow_multilevel_commission' => 'boolean',
            'allow_referral_checkout_benefit' => 'boolean',
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->first();
        if (! $setting) {
            $setting = static::query()->create([
                'is_enabled' => true,
                'referral_code_prefix' => 'MAARTO',
                'maximum_levels' => 3,
                'commission_trigger' => 'registration',
                'allow_direct_commission' => true,
                'allow_multilevel_commission' => true,
                'allow_referral_checkout_benefit' => true,
            ]);
            ReferralCommissionRule::seedDefaults();
        }

        return $setting;
    }
}
