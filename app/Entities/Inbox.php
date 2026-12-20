<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inbox extends Model
{
    use HasFactory;

    protected $table = 'inboxes';

    public $incrementing = false;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'user_id',
        'from_user_id',
        'type',
        'is_read',
        'title',
        'body',
        'data'
    ];

    public function user() {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function fromUser() {
        return $this->belongsTo(User::class, 'from_user_id')->withTrashed();
    }
}
