<?php

namespace App\Constants;
class Service
{
    public const LIST_TYPE_OTHER = 0;
    public const LIST_TYPE_SPAREPART = 1;
    public const LIST_TYPE_SERVICE = 2;

    public static $listTypeLabels = array(
        self::LIST_TYPE_OTHER => 'other',
        self::LIST_TYPE_SPAREPART => 'sparepart',
        self::LIST_TYPE_SERVICE => 'service'
    );

    public static function getKey($value)
    {
        return array_search($value, self::$listTypeLabels);
    }
}
