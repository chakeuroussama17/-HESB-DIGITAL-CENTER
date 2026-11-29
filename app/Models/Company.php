<?php

namespace App\Models;

use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['name', 'code', 'color', 'is_active', 'in_group_total'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'in_group_total' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function ampTargets(): HasMany
    {
        return $this->hasMany(AmpTarget::class);
    }

    public function customLines(): HasMany
    {
        return $this->hasMany(FinancialLine::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    /**
     * Active companies that make up the group totals. Excludes headquarters
     * (HESB), which has no production and different data.
     */
    public function scopeInGroup(Builder $q): Builder
    {
        return $q->where('is_active', true)->where('in_group_total', true);
    }

    /** Active companies kept out of the group totals, for the "excludes …" notes. */
    public static function excludedFromGroup(): Collection
    {
        return static::active()->where('in_group_total', false)->orderBy('name')->get(['id', 'name', 'code']);
    }
}
