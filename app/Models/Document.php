<?php

namespace App\Models;

use App\Models\Concerns\HasFileUrl;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    use HasFileUrl;

    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean'];

    public function financialReportCategory(): BelongsTo
    {
        return $this->belongsTo(FinancialReportCategory::class);
    }

    public function sakipCategory(): BelongsTo
    {
        return $this->belongsTo(SakipCategory::class);
    }

    public function scopeCategory($query, string $category)
    {
        return $query->where('category', $category)->where('is_active', true)
            ->orderBy('sort_order')->orderByDesc('year')->orderBy('id');
    }
}
