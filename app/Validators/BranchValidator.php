<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class BranchValidator.
 *
 * @package namespace App\Validators;
 */
class BranchValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'name' => 'required|string',
            'description' => 'required|string',
            'city_ids' => 'present|array',
            'city_ids.*' => 'exists:cities,id',
            'is_active' => 'boolean'
        ],
        ValidatorInterface::RULE_UPDATE => [
            'name' => 'required|string',
            'description' => 'required|string',
            'city_ids' => 'present|array',
            'city_ids.*' => 'exists:cities,id',
            'is_active' => 'boolean'
        ],
    ];
}
