<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class UserValidator.
 *
 * @package namespace App\Validators;
 */
class MasterMachineValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'code' => 'required|string',
            'name' => 'required|string',
            'photo_img' => 'nullable|string',
            'barcode_img' => 'nullable|string',
            'machine_category_id' => 'required|string',
            'is_active' => 'required|boolean',
            'barcode_code' => 'required|string'
        ],
        ValidatorInterface::RULE_UPDATE => [
            'code' => 'required|string',
            'name' => 'required|string',
            'photo_img' => 'nullable|string',
            'barcode_img' => 'nullable|string',
            'machine_category_id' => 'required|string',
            'is_active' => 'required|boolean',
            'barcode_code' => 'required|string'
        ]
    ];
}
