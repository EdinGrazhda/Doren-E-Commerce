<?php

namespace App\Models;

use Database\Factories\CrawlerVisitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $visited_on
 * @property string $crawler
 * @property string $path
 * @property int $hits
 * @property Carbon|null $last_seen_at
 */
#[Fillable(['visited_on', 'crawler', 'path', 'hits', 'last_seen_at'])]
class CrawlerVisit extends Model
{
    /** @use HasFactory<CrawlerVisitFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['hits' => 'integer', 'last_seen_at' => 'datetime'];
    }
}
