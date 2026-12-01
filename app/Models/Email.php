<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Permission\Models\Role;

/** An email written by staff. A draft until it is sent, and it cannot be changed after that. */
class Email extends Model
{
    /** Stand-in addresses OzBays gave people whose email VATSIM did not share. Not theirs, so never emailed. */
    private const PLACEHOLDERS = ['no-reply@ganderoceanic.ca'];

    protected $fillable = ['subject', 'body', 'role_ids', 'essential', 'created_by', 'sent_by', 'sent_at'];

    protected function casts(): array
    {
        return [
            'role_ids' => 'array',
            'essential' => 'boolean',
            'sent_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(EmailRecipient::class);
    }

    public function isSent(): bool
    {
        return $this->sent_at !== null;
    }

    /** Active people in the chosen roles, whether or not they can be emailed. */
    public function audience(): Builder
    {
        return User::query()
            ->where('deleted', false)
            ->whereNull('suspended_at')
            ->when($this->role_ids !== null, fn (Builder $query) => $query->whereHas('roles', fn (Builder $query) => $query->whereIn('roles.id', $this->role_ids)));
    }

    /** The people it will actually go to. */
    public function sendable(): Builder
    {
        return $this->withAddress($this->audience())
            ->when(! $this->essential, fn (Builder $query) => $query->where('gdpr_subscribed_emails', '>', 0));
    }

    public function withAddress(Builder $query): Builder
    {
        return $query->whereNotNull('email')->where('email', '!=', '')->whereNotIn('email', self::PLACEHOLDERS);
    }

    /** "Everyone", or the names of its roles. */
    public function audienceName(): string
    {
        return $this->role_ids === null
            ? 'Everyone'
            : (Role::whereIn('id', $this->role_ids)->orderBy('position')->pluck('name')->join(', ') ?: 'No roles');
    }

    public function status(): string
    {
        return match (true) {
            ! $this->isSent() => 'Draft',
            $this->recipients()->where('status', EmailRecipient::WAITING)->exists() => 'Sending',
            default => 'Sent',
        };
    }
}
