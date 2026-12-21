<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
    'start_otp',
    'started_at',
    'completion_otp',
    'completed_at',
])]
class Booking extends Model
{
    protected function casts(): array
    {
        return [
            'scheduled_for' => 'datetime',
            'total_price' => 'decimal:2',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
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

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class)
            ->withPivot(['quantity', 'unit_price'])
            ->withTimestamps();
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

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }

    /**
     * Whether the given user is the customer or the assigned maid of this booking.
     */
    public function involves(User $user): bool
    {
        if ($this->customer_id === $user->id) {
            return true;
        }

        return $this->maid_id !== null && $this->maid?->user_id === $user->id;
    }
}
