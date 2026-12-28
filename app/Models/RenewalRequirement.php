<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RenewalRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'renewal_case_id',
        'type',
        'name',
        'status',
        'due_at',
        'submitted_at',
        'reviewed_at',
        'notes',
        'document_path',
        'document_name',
        'updated_by',
    ];

    protected $casts = [
        'due_at' => 'date',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    public function renewalCase(): BelongsTo
    {
        return $this->belongsTo(RenewalCase::class);
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->type === 'other' ? ($this->name ?: 'Other') : $this->type;
    }
}
