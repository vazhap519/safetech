<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContactLeadAttachment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(ContactLead::class, 'contact_lead_id');
    }
}
