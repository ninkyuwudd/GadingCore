<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class UserValidator.
 *
 * @package namespace App\Validators;
 */
class CustomerValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'full_name' => 'required|string',
            'email' => 'required|email|unique:users',
            'mobile_number' => ['required', 'string', 'unique:users', 'regex:/^(\+62|62|0)8[1-9][0-9]{5,11}$/'],
            'company_name' => 'required|string',
            'branch_id' => 'required|string|exists:branches,id',
            'address_detail' => 'nullable|string',
            'address_province' => 'nullable|string',
            'address_city'  => 'nullable|string',
            'address_district' => 'nullable|string',
            'address_village' => 'nullable|string',
            'address_postal_code' => 'nullable|string',
            'address_city_id' => 'nullable|integer',
            'address_province_id' => 'nullable|integer',
            'address_district_id' => 'nullable|integer',
            'address_village_id' => 'nullable|integer',

            'machines' => 'array',
            'machines.*.master_machine_id' => 'required|string',
            'machines.*.serial_number' => 'required|string',
            'machines.*.purchased_date' => 'required|date'
        ],
        ValidatorInterface::RULE_UPDATE => [
            'full_name' => 'required|string',
            'email' => 'required|email',
            'mobile_number' => ['required', 'string', 'regex:/^(\+62|62|0)8[1-9][0-9]{5,11}$/'],
            'company_name' => 'required|string',
            'branch_id' => 'required|string|exists:branches,id',
            'address_detail' => 'nullable|string',
            'address_province' => 'nullable|string',
            'address_city'  => 'nullable|string',
            'address_district' => 'nullable|string',
            'address_village' => 'nullable|string',
            'address_postal_code' => 'nullable|string',
            'address_city_id' => 'nullable|integer',
            'address_province_id' => 'nullable|integer',
            'address_district_id' => 'nullable|integer',
            'address_village_id' => 'nullable|integer',

            'machines' => 'array',
            'machines.*.master_machine_id' => 'required|string',
            'machines.*.serial_number' => 'required|string',
            'machines.*.purchased_date' => 'required|date'
        ]
    ];
}
