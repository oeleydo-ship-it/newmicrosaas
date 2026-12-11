<?php

namespace App\Domain\Admin\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'value', 'is_secret', 'is_public'])]
class PlatformSetting extends Model
{
    protected function casts(): array
    {
        return ['is_secret' => 'boolean', 'is_public' => 'boolean'];
    }
}
