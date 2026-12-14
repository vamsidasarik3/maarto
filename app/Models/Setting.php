<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'type',
        'group',
    ];

    public function getCastedValueAttribute(): mixed
    {
        return match ($this->type) {
            'integer', 'int' => (int) $this->value,
            'boolean', 'bool' => filter_var($this->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($this->value ?? 'null', true),
            default => $this->value,
        };
    }
}
