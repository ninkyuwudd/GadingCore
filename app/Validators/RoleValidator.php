<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class BranchValidator.
 *
 * @package namespace App\Validators;
 */
class RoleValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'name_alias' => 'required|string',
            'description' => 'required|string',
            'is_active' => 'boolean'
        ],
        ValidatorInterface::RULE_UPDATE => [
            'name_alias' => 'required|string',
            'description' => 'required|string',
            'is_active' => 'boolean',
            'access_menus' => 'array'
        ],
    ];
}
