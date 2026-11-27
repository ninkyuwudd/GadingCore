<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class MachineValidator.
 *
 * @package namespace App\Validators;
 */
class MachineValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'master_machine_id' => 'required|string',
            'serial_number' => 'required|string',
            'purchased_date' => 'required|date'
        ],
        ValidatorInterface::RULE_UPDATE => [
            'master_machine_id' => 'required|string',
            'serial_number' => 'required|string',
            'purchased_date' => 'required|date'
        ],
    ];
}
