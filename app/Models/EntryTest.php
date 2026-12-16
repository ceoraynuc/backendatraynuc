<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EntryTest extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'source_urls' => 'array',
            'fields' => 'array',
            'rounds' => 'array',
            'is_active' => 'boolean',
            'marks_per_correct' => 'float',
            'negative_marking' => 'float',
        ];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(TestSection::class)->orderBy('sort_order');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class);
    }

    public function mocks(): HasMany
    {
        return $this->hasMany(Mock::class);
    }

    public function aggregateFormulas(): HasMany
    {
        return $this->hasMany(AggregateFormula::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
