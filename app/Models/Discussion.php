<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A conversation between HQ (CEO / HESB Admin) and one company. */
#[Fillable(['company_id', 'user_id', 'subject', 'kind', 'metric', 'year', 'month', 'snapshot', 'status',
    'resolved_by', 'resolved_at', 'last_activity_at', 'last_message_by', 'last_message_id'])]
class Discussion extends Model
{
    /** kind => [label, badge class, icon] */
    public const KINDS = [
        'question' => ['Question', 'badge-brand', 'info'],
        'action' => ['Action required', 'badge-bad', 'alert'],
        'note' => ['Note', 'badge-muted', 'document'],
        'kudos' => ['Well done', 'badge-good', 'sparkles'],
    ];

    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'company_id' => 'integer',
            'last_message_by' => 'integer',
            'last_message_id' => 'integer',
            'year' => 'integer',
            'month' => 'integer',
            'resolved_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    public function lastAuthor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_message_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(DiscussionMessage::class)->orderBy('id');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(DiscussionRead::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Company users see their own company's discussions only; HQ sees all. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        return $user->isCompanyUser() ? $q->where('company_id', $user->company_id ?? 0) : $q;
    }

    /**
     * Discussions whose latest message is from someone else and newer than the last
     * message this user has seen (tracked by message id, so it is exact).
     */
    public function scopeUnreadFor(Builder $q, User $user): Builder
    {
        return $q->visibleTo($user)
            ->whereNotNull('last_message_id')
            ->where(fn ($w) => $w->whereNull('last_message_by')->orWhere('last_message_by', '!=', $user->id))
            ->whereNotExists(fn ($s) => $s->from('discussion_reads')
                ->whereColumn('discussion_reads.discussion_id', 'discussions.id')
                ->where('discussion_reads.user_id', $user->id)
                ->whereColumn('discussion_reads.last_message_id', '>=', 'discussions.last_message_id'));
    }

    /** Uses an eager-loaded `reads` relation filtered to this user when available. */
    public function isUnreadFor(User $user): bool
    {
        if ($this->last_message_by === $user->id) {
            return false;
        }
        $read = $this->relationLoaded('reads')
            ? $this->reads->firstWhere('user_id', $user->id)
            : $this->reads()->where('user_id', $user->id)->first();

        return $this->last_message_id !== null && (! $read || $read->last_message_id < $this->last_message_id);
    }

    /** Id of the last message this user had seen (0 = never opened). */
    public function lastReadMessageIdFor(User $user): int
    {
        return (int) $this->reads()->where('user_id', $user->id)->value('last_message_id');
    }

    public function markReadBy(User $user): void
    {
        DiscussionRead::updateOrCreate(
            ['discussion_id' => $this->id, 'user_id' => $user->id],
            ['read_at' => now(), 'last_message_id' => (int) $this->last_message_id],
        );
    }
}
