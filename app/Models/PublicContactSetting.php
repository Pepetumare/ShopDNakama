<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PublicContactSetting extends Model
{
    protected $fillable = [
        'id',
        'address', 'map_embed_url', 'directions_url',
        'instagram_url', 'instagram_enabled',
        'facebook_url', 'facebook_enabled',
        'tiktok_url', 'tiktok_enabled',
        'whatsapp_number', 'whatsapp_enabled',
    ];

    protected function casts(): array
    {
        return [
            'instagram_enabled' => 'boolean',
            'facebook_enabled' => 'boolean',
            'tiktok_enabled' => 'boolean',
            'whatsapp_enabled' => 'boolean',
        ];
    }
}
