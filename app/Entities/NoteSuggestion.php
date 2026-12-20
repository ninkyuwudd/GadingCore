<?php

namespace App\Entities;

use Illuminate\Database\Eloquent\Model;

class NoteSuggestion extends Model
{
    protected $fillable = ['label', 'sort_order'];

    protected $casts = ['sort_order' => 'integer'];
}
