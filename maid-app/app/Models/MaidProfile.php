<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['user_id', 'is_verified', 'background_check_status', 'rating'])]
class MaidProfile extends Model
{
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'rating' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'maid_id');
    }

    public function reviews(): HasManyThrough
    {
        return $this->hasManyThrough(Review::class, Booking::class, 'maid_id', 'booking_id');
    }

    /**
     * Recalculate the average rating from all reviews of this maid's bookings.
     */
    public function refreshRating(): void
    {
        $this->update([
            'rating' => round((float) $this->reviews()->avg('reviews.rating'), 2),
        ]);
    }
}
