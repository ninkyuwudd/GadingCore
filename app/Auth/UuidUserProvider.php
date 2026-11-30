<?php

namespace App\Auth;

use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Support\Str;

class UuidUserProvider extends EloquentUserProvider
{
    public function retrieveById($identifier)
    {
        $model = $this->createModel();

        // Old JWTs may contain numeric MySQL IDs, which PostgreSQL cannot cast to UUID.
        if ($model->getConnection()->getDriverName() === 'pgsql'
            && (!is_string($identifier) || !Str::isUuid($identifier))) {
            return null;
        }

        return parent::retrieveById($identifier);
    }
}
