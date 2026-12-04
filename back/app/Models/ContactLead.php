<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class ContactLead extends Model
{
    use HasFactory;

    protected $attributes = ['status' => 'new'];

    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    protected $fillable = [
        'name',
        'first_name',
        'last_name',
        'company',
        'phone',
        'email',
        'address',
        'service',
        'service_slug',
        'service_package_id',
        'project_size',
        'property_type',
        'details',
        'package_snapshot',
        'calculation_snapshot',
        'message',
        'source',
        'status',
        'lead_score',
        'priority',
        'ip_hash',
        'user_agent',
        'privacy_accepted_at',
        'submission_key',
        'submission_payload_hash',
    ];

    protected static function booted(): void
    {
        // Older production databases may still have a restrictive FK. Clearing
        // the optional relation first keeps Filament and direct model deletes
        // reliable even before a legacy constraint repair is deployed.
        static::deleting(function (ContactLead $lead): void {
            $lead->aiConversations()->update(['contact_lead_id' => null]);
            $lead->loadMissing('attachments');
            foreach ($lead->attachments as $attachment) {
                Storage::disk($attachment->disk)->delete($attachment->path);
            }
        });
    }

    public function aiConversations(): HasMany
    {
        return $this->hasMany(AiConversation::class);
    }

    protected function casts(): array
    {
        return [
            'details' => 'array',
            'package_snapshot' => 'array',
            'calculation_snapshot' => 'array',
            'lead_score' => 'integer',
            'privacy_accepted_at' => 'datetime',
        ];
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ContactLeadAttachment::class);
    }
}
