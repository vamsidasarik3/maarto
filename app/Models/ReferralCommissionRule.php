<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReferralCommissionRule extends Model
{
    protected $fillable = [
        'level',
        'commission_type',
        'commission_value',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'commission_value' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public static function seedDefaults(): void
    {
        $defaults = [
            1 => ['commission_type' => 'fixed', 'commission_value' => 100.00, 'is_active' => true],
            2 => ['commission_type' => 'fixed', 'commission_value' => 30.00, 'is_active' => true],
            3 => ['commission_type' => 'fixed', 'commission_value' => 10.00, 'is_active' => true],
        ];

        foreach ($defaults as $level => $attrs) {
            static::query()->firstOrCreate(
                ['level' => $level],
                $attrs
            );
        }
    }
}
