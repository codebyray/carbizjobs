<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class SupportReply extends Model
{
    protected $attributes = ['active' => true, 'revision' => 1];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'revision' => 'integer'];
    }

    public function draft(string $requester, SupportTicket $ticket): string
    {
        return strtr($this->body, [
            '[first_name]' => Str::before(trim($requester), ' '),
            '[ticket_number]' => $ticket->number(),
        ]);
    }
}
