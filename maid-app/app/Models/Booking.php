<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'customer_id',
    'maid_id',
    'service_id',
    'address_id',
    'scheduled_for',
    'status',
    'total_price',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'total_price' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function maid(): BelongsTo
    {
        return $this->belongsTo(MaidProfile::class, 'maid_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(BookingTask::class);
    }

    public function proofPhotos(): HasMany
    {
        return $this->hasMany(ProofPhoto::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}

