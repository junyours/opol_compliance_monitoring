<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClearanceCertificate extends Model
{
    use HasFactory;

    protected $fillable = [
        'establishment_id',
        'clearance_number',
        'establishment_name',
        'business_type_name',
        'proponent',
        'address',
        'issued_at',
        'expires_at',
        'pdf_path',
        'issued_by',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'expires_at' => 'date',
    ];

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
