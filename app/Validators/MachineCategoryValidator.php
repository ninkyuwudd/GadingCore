<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class UserValidator.
 *
 * @package namespace App\Validators;
 */
class MachineCategoryValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'name' => 'required|string',
            'is_active' => 'required|boolean',
        ],
        ValidatorInterface::RULE_UPDATE => [
            'name' => 'required|string',
            'is_active' => 'required|boolean',
        ]
    ];
}
