<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProfessionalReferenceShare extends Model
{
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function reference(): BelongsTo
    {
        return $this->belongsTo(ProfessionalReference::class, 'professional_reference_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class, 'contact_request_id');
    }

    #[Scope]
    protected function readableBy(Builder $query, User $viewer): void
    {
        $query->where('expires_at', '>', now())
            ->whereHas('reference', fn ($ref) => $ref->where('status', 'received')->whereNotNull('consented_at')
                ->whereHas('profile', fn ($profile) => $profile->whereHas('contactRequests', fn ($contact) => $contact
                    ->whereColumn('contact_requests.id', 'professional_reference_shares.contact_request_id')
                    ->where('sender_id', $viewer->id)->professionalConnection())));
    }
}
