<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Claim extends Model
{
    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $fillable = [
        'user_id',
        'full_name', 'designation', 'department', 'staff_no', 'bank_account',
        'vehicle_reg_no', 'vehicle_type', 'vehicle_model', 'vehicle_capacity', 'vehicle_ownership',
        'trip_from', 'trip_to', 'trip_date', 'trip_end_date', 'trip_job',
        'total_amount', 'submitted_at', 'claim_month', 'claim_year',
        'declared_at', 'claimant_signature', 'claim_no',
    ];

    // status / rejection_reason / reviewed_* and every director_* / sign_* / legacy_* column are deliberately
    // NOT in $fillable: only AdminController sets them, via forceFill().

    public const STAGE_LABELS = [
        'pending' => 'Pending',
        'awaiting' => 'Awaiting Approval',
        'approved' => 'Approved',
        'rejected' => 'Rejected',
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'trip_date' => 'date',
            'trip_end_date' => 'date',
            'reviewed_at' => 'datetime',
            'declared_at' => 'datetime',
            'director_signed_at' => 'datetime',
            'legacy_approved' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClaimItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClaimAttachment::class);
    }

    public function scopeForPeriod(Builder $query, $month, $year): Builder
    {
        return $query
            ->when($month, fn ($q) => $q->where('claim_month', $month))
            ->when($year, fn ($q) => $q->where('claim_year', $year));
    }

    // Verified by the admin, waiting for the director's signature.
    public function scopeAwaiting(Builder $query): Builder
    {
        return $query->where('status', 'approved')
            ->where('legacy_approved', false)
            ->whereNull('director_signed_at');
    }

    // Verified by the admin AND signed by the director (or approved before the signing workflow existed).
    public function scopeFullyApproved(Builder $query): Builder
    {
        return $query->where('status', 'approved')
            ->where(fn (Builder $q) => $q->where('legacy_approved', true)->orWhereNotNull('director_signed_at'));
    }

    // pending | awaiting | approved | rejected
    public function getStageAttribute(): string
    {
        if ($this->status !== 'approved') {
            return $this->status;
        }

        return ($this->legacy_approved || $this->director_signed_at) ? 'approved' : 'awaiting';
    }

    public function getStageLabelAttribute(): string
    {
        return self::STAGE_LABELS[$this->stage] ?? ucfirst($this->status);
    }

    // Random 6-digit number shown everywhere as the claim number (not a running number).
    public function getClaimNumberAttribute(): string
    {
        return $this->claim_no ?: str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** A random 6-digit number that no other claim has. */
    public static function generateClaimNo(): string
    {
        for ($i = 0; $i < 50; $i++) {
            $no = (string) random_int(100000, 999999);
            if (! static::where('claim_no', $no)->exists()) {
                return $no;
            }
        }

        throw new \RuntimeException('Could not create a claim number. Please try again.');
    }

    // Categories of the valid (not disallowed) lines only.
    public function getCategoriesListAttribute(): string
    {
        return $this->items->where('disallowed', false)->pluck('category')->unique()->implode(', ');
    }

    // Lines the admin disallowed. Staff only see them once the claim has been APPROVED.
    public function getDisallowedLinesAttribute()
    {
        if ($this->status !== 'approved') {
            return collect();
        }

        return $this->items->where('disallowed', true)->values();
    }

    // What staff see as the total: approved claims show the approved (valid) total, others the full claimed amount.
    public function getStaffTotalAttribute(): float
    {
        return $this->status === 'approved' ? (float) $this->total_amount : $this->claimed_total;
    }

    // Categories staff see: everything they claimed.
    public function getStaffCategoriesAttribute(): string
    {
        return $this->items->pluck('category')->unique()->implode(', ');
    }

    // Sum of every line as originally claimed.
    public function getClaimedTotalAttribute(): float
    {
        return round((float) $this->items->sum('amount'), 2);
    }

    // total_amount always equals the sum of the valid (not disallowed) lines.
    public function recalculateTotal(): void
    {
        $this->total_amount = round((float) $this->items()->where('disallowed', false)->sum('amount'), 2);
        $this->save();
    }

    /**
     * Data for the read-only claim pop-up (admin review and staff history).
     * Staff never see disallow marks unless the claim is approved.
     */
    public function reviewPayload(bool $forStaff = false): array
    {
        $showMarks = ! $forStaff || $this->status === 'approved';

        return [
            'id' => $this->id,
            'claim_number' => $this->claim_number,
            'period' => strtoupper(\Carbon\Carbon::create($this->claim_year, $this->claim_month, 1)->format('F Y')),
            'status' => $this->status,
            'stage' => $this->stage,
            'stage_label' => $this->stage_label,
            'rejection_reason' => $this->rejection_reason,
            'full_name' => $this->full_name,
            'designation' => $this->designation,
            'department' => $this->department,
            'staff_no' => $this->staff_no,
            'bank_account' => $this->bank_account,
            'vehicle_reg_no' => $this->vehicle_reg_no,
            'vehicle_type' => $this->vehicle_type,
            'vehicle_model' => $this->vehicle_model,
            'vehicle_capacity' => $this->vehicle_capacity,
            'vehicle_ownership' => $this->vehicle_ownership,
            'trip_from' => $this->trip_from,
            'trip_to' => $this->trip_to,
            'trip_date' => $this->trip_date ? $this->trip_date->format('d/m/Y') : null,
            'trip_end_date' => $this->trip_end_date ? $this->trip_end_date->format('d/m/Y') : null,
            'trip_job' => $this->trip_job,
            'total_amount' => $forStaff ? $this->staff_total : (float) $this->total_amount,
            'claimed_total' => $this->claimed_total,
            'items' => $this->items->mapWithKeys(fn ($i) => [
                $i->item_key => [
                    'id' => $i->id,
                    'description' => $i->description,
                    'unit_input' => (float) $i->unit_input,
                    'amount' => (float) $i->amount,
                    'breakdown' => $i->breakdown,
                    'disallowed' => $showMarks && (bool) $i->disallowed,
                    'disallow_reason' => $showMarks ? $i->disallow_reason : null,
                ],
            ]),
            'per_line' => $this->attachments->whereNotNull('item_key')->isNotEmpty(),
            'attachments' => $this->attachments->map(fn ($a) => [
                'id' => $a->id,
                'item_key' => $a->item_key,
                'name' => $a->original_name,
                'type' => $a->file_type,
                'url' => route('claims.attachment', $a),
            ]),
        ];
    }
}
