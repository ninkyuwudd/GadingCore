<?php
namespace App\Constants;

/**
 * Status constants
 *
 * 100 => pending
 * 200 => accepted
 * 300 => on_going
 * 310 => on_going
 * 400 => on_process
 * 500 => waiting_approval
 * 600 => finish
 * 900 => rejected
 * 901 => canceled
 *
 */
class Status
{
    const UNDEFINED = 0;
    const PENDING = 100;
    const ACCEPTED = 200;
    const ONGOING = 300;
    const ONGOING2 = 310;
    const PROCESSING = 400;
    const VALIDATING = 500;
    const FINISHED = 600;
    const REJECTED = 900;
    const CANCELED = 901;

    /**
     * Get label of status
     * labels = [ 'pending', 'accepted', 'on_going', 'on_process', 'waiting_approval', 'finish', 'rejected', 'canceled']
     * @var array
     */
    public static $labels = array(
        self::UNDEFINED => 'undefined',
        self::PENDING => 'pending',
        self::ACCEPTED => 'accepted',
        self::ONGOING => 'on_going',
        self::ONGOING2 => 'on_going',
        self::PROCESSING => 'on_process',
        self::VALIDATING => 'waiting_approval',
        self::FINISHED => 'finish',
        self::CANCELED => 'cancel',
        self::REJECTED => 'rejected',
    );

    public static function getKey($value)
    {
        return array_search($value, self::$labels);
    }

    public static function getValues()
    {
        return [
            self::PENDING,
            self::ACCEPTED,
            self::ONGOING,
            self::ONGOING2,
            self::PROCESSING,
            self::VALIDATING,
            self::FINISHED,
            self::CANCELED
        ];
    }
}
