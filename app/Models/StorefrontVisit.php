<?php

namespace App\Models;

use Database\Factories\StorefrontVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $visited_on
 * @property string $visitor_hash Changes every day, so a person cannot be followed over time.
 * @property string $path
 * @property string|null $source
 * @property int $views
 * @property Carbon|null $last_seen_at
 */
#[Fillable(['visited_on', 'visitor_hash', 'path', 'source', 'views', 'last_seen_at'])]
#[Hidden(['visitor_hash'])]
class StorefrontVisit extends Model
{
    /** @use HasFactory<StorefrontVisitFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['views' => 'integer', 'last_seen_at' => 'datetime'];
    }
}
