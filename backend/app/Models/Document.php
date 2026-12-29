<?php

namespace App\Models;

use App\Support\WorkingTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Document extends Model
{
    public const SELF_APPROVAL_MESSAGE = 'You cannot approve a document you created. Send it to the person who approves it.';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'tracking_code',
        'qr_token',
        'title',
        'category_id',
        'confidentiality_tier',
        'lifecycle_status',
        'copy_format',
        'physical_reference',
        'physical_page_count',
        'sla_due_at',
        'origin_office_id',
        'origin_user_id',
        'current_office_id',
        'current_holder_id',
        'submitted_school_id',
    ];

    protected function casts(): array
    {
        return [
            'physical_page_count' => 'integer',
            'sla_due_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Kept apart from updated_at, which any later change moves: archiving next month must not make on-time work late.
        static::saving(function (Document $doc): void {
            if ($doc->isDirty('lifecycle_status')) {
                $doc->finished_at = in_array($doc->lifecycle_status, ['approved', 'archived'], true) ? ($doc->finished_at ?? now()) : null;
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DocumentCategory::class, 'category_id');
    }

    public function originOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'origin_office_id');
    }

    public function originUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'origin_user_id');
    }

    public function currentOffice(): BelongsTo
    {
        return $this->belongsTo(Office::class, 'current_office_id');
    }

    public function currentHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'current_holder_id');
    }

    public function submittedSchool(): BelongsTo
    {
        return $this->belongsTo(School::class, 'submitted_school_id');
    }

    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'document_participants', 'document_id', 'user_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class, 'document_id')->orderBy('version_number');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(RoutingTransaction::class, 'document_id')->orderBy('sent_at');
    }

    public function externalMilestones(): HasMany
    {
        return $this->hasMany(ExternalMilestone::class, 'document_id')->orderBy('occurred_at');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(DocumentComment::class, 'document_id')->orderBy('created_at');
    }

    public function involvesOffice(string $officeId): bool
    {
        if ($this->origin_office_id === $officeId || $this->current_office_id === $officeId) {
            return true;
        }

        return $this->transactions->contains(function (RoutingTransaction $tx) use ($officeId): bool {
            return $tx->from_office_id === $officeId || $tx->to_office_id === $officeId;
        });
    }

    public function isParticipant(string $userId): bool
    {
        if ($this->origin_user_id === $userId || $this->current_holder_id === $userId) {
            return true;
        }

        if ($this->participants->contains('id', $userId)) {
            return true;
        }

        return $this->transactions->contains(function (RoutingTransaction $tx) use ($userId): bool {
            return $tx->from_user_id === $userId || $tx->to_user_id === $userId;
        });
    }

    /** Short code printed under the QR for when scanning fails. Unlike the tracking number, it can't be guessed. */
    public function receiveCode(): string
    {
        return strtoupper(substr($this->qr_token, 0, 4).'-'.substr($this->qr_token, 4, 4));
    }

    public function matchesSlipCode(string $code): bool
    {
        $clean = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        return $this->qr_token !== '' && (hash_equals(strtolower($this->qr_token), $clean)
            || hash_equals(strtolower(substr($this->qr_token, 0, 8)), $clean));
    }

    /** Same rules as AccessPolicyService::authorizeFullCustody, as a query, so lists never load every document. */
    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        $participant = fn (Builder $q) => $q
            ->where('origin_user_id', $actor->id)
            ->orWhere('current_holder_id', $actor->id)
            ->orWhereHas('participants', fn ($p) => $p->where('users.id', $actor->id))
            ->orWhereHas('transactions', fn ($t) => $t->where('from_user_id', $actor->id)->orWhere('to_user_id', $actor->id));
        $office = fn (Builder $q) => $q->involvingOffice($actor->office_id);

        return $query->where(function (Builder $q) use ($actor, $participant, $office): void {
            $q->where($participant);
            if ($actor->role === 'records_officer') {
                $q->orWhere('confidentiality_tier', 'standard_internal');
            }
            $tiers = $actor->role === 'unit_head' ? ['standard_internal', 'restricted'] : ['standard_internal'];
            $q->orWhere(fn (Builder $o) => $o->whereIn('confidentiality_tier', $tiers)->where($office));
        });
    }

    /** Same rule as involvesOffice, as a query. */
    public function scopeInvolvingOffice(Builder $query, string $officeId): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('origin_office_id', $officeId)
            ->orWhere('current_office_id', $officeId)
            ->orWhereHas('transactions', fn ($t) => $t->where('from_office_id', $officeId)->orWhere('to_office_id', $officeId)));
    }

    /** Open documents first, then the newest finished ones. */
    public function scopeOpenFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE WHEN lifecycle_status IN ('approved', 'archived') THEN 1 ELSE 0 END")
            ->orderByDesc('created_at');
    }

    public function latestTransaction(): ?RoutingTransaction
    {
        return $this->transactions->last();
    }

    public function slaState(): string
    {
        if (in_array($this->lifecycle_status, ['approved', 'archived'], true)) {
            return 'on_track';
        }

        if ($this->sla_due_at->isPast()) {
            return 'overdue';
        }

        return $this->sla_due_at->lessThanOrEqualTo(WorkingTime::addHours(now(), 6)) ? 'at_risk' : 'on_track';
    }

    public function hasDigitalFile(): bool
    {
        return $this->versions->isNotEmpty();
    }

    public function physicalSummary(): ?string
    {
        if ($this->copy_format === 'digital' && ! $this->physical_reference && ! $this->physical_page_count) {
            return null;
        }

        $parts = [];
        if ($this->physical_reference) {
            $parts[] = "Ref: {$this->physical_reference}";
        }
        if ($this->physical_page_count) {
            $parts[] = "{$this->physical_page_count} pp.";
        }

        if ($parts !== []) {
            return implode(' · ', $parts);
        }

        return $this->copy_format === 'hard_copy' ? 'Physical Folder' : 'Hybrid Physical + Digital';
    }
}
