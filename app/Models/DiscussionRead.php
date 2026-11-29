<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** When a user last opened a discussion (drives unread badges). */
#[Fillable(['discussion_id', 'user_id', 'last_message_id', 'read_at'])]
class DiscussionRead extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return ['read_at' => 'datetime', 'last_message_id' => 'integer'];
    }
}
