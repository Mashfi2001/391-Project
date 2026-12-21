<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['booking_id', 'reporter_id', 'reason', 'description', 'status', 'outcome', 'admin_notes', 'resolved_by', 'resolved_at'])]
class Report extends Model
{
    /** @var array<string, string> */
    public const REASONS = [
        'tasks_not_done' => 'Tasks were not completed',
        'no_show' => 'Other party did not show up',
        'payment_issue' => 'Payment problem',
        'property_damage' => 'Damage or missing items',
        'misconduct' => 'Rude or unsafe behaviour',
        'other' => 'Other',
    ];

    /** @var array<string, string> */
    public const OUTCOMES = [
        'dismissed' => 'Dismissed (no change)',
        'favour_customer' => 'In favour of customer (cancel booking)',
        'favour_maid' => 'In favour of maid (work counts as done)',
    ];

    protected function casts(): array
    {
        return [
            'resolved_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProofPhoto::class);
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? ucfirst($this->reason);
    }
}
