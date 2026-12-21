<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;

/** One AI call in the money ledger (reserved, then settled at its real cost). */
class BlogAiUsage extends Model
{
    protected $table = 'blog_ai_usage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['input_tokens' => 'integer', 'output_tokens' => 'integer', 'cost_micros' => 'integer', 'images' => 'integer', 'price_known' => 'boolean'];
    }
}
