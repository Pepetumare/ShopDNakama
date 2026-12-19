<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiftCardTemplate extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['face_value' => 'integer', 'version' => 'integer', 'is_active' => 'boolean'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(GiftCardBatch::class, 'template_id');
    }
}
