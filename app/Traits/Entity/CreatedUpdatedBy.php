<?php
namespace App\Traits\Entity;

use Illuminate\Support\Facades\Auth;

trait CreatedUpdatedBy
{
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            $user = Auth::user();
            if (empty($user)) {
                $user_id = null;
            } else {
                $user_id = $user->id;
            }
            $model->created_by = $user_id;
            $model->updated_by = $user_id;
        });

        static::updating(function ($model) {
            $user = Auth::user();
            if (empty($user)) {
                $user_id = null;
            } else {
                $user_id = $user->id;
            }
            $model->updated_by = $user_id;
        });

        static::deleting(function ($model) {
            $user = Auth::user();
            if (empty($user)) {
                $user_id = null;
            } else {
                $user_id = $user->id;
            }
            $model->deleted_by = $user_id;
        });
    }
}
