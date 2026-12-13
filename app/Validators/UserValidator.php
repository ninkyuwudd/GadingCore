<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class UserValidator.
 *
 * @package namespace App\Validators;
 */
class UserValidator extends LaravelValidator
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
            // 'password' => 'required|string|min:6',
            'mobile_number' => 'required|string',
            // 'company_name' => 'string',
            'branch_ids' => 'array|required',
            'branch_ids.*' => 'string|required',
            'role_id' => 'required|integer',
            'type' => 'required|string',
        ],
        ValidatorInterface::RULE_UPDATE => [
            'full_name' => 'required|string',
            'email' => 'required|email',
            'mobile_number' => 'required|string',
            'branch_ids' => 'array|required',
            'branch_ids.*' => 'string|required',
            'role_id' => 'required|integer',
            'type' => 'required|string',
        ],
        'admin_update_profile' => [
            'full_name' => 'required|string',
            'email' => 'required|email',
            'mobile_number' => 'required|string',
            'image_path' => 'string',
        ],
        'login' => [
            'username' => 'required|email',
            'password' => 'required|string|min:6'
        ],
        'customer_registration' => [
            'full_name' => 'required|string',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:6',
            'mobile_number' => 'required|string',
            'company_name' => 'nullable|string',
        ],
        'customer_fill_profile_data' => [
            'full_name' => 'required|string',
            'email' => 'required|email',
            'mobile_number' => 'required|string',
            'company_name' => 'nullable|string',
            'image_path' => 'string',
        ],
        'customer_fill_address_data' => [
            'address_detail' => 'required|string', // 'Jalan Jendral Sudirman No. 1'
            'address_province' => 'required|string',
            'address_city'  => 'required|string',
            'address_district' => 'required|string',
            'address_village' => 'required|string',
            'address_postal_code' => 'required|string',
            'address_city_id' => 'required|integer',
            'address_province_id' => 'required|integer',
            'address_district_id' => 'required|integer',
            'address_village_id' => 'required|integer',
            // Optional: a customer's city may have no branch. The admin picks
            // the branch when accepting the booking.
            'branch_id' => 'nullable|string|exists:branches,id',
            'geo_latitude' => 'required|decimal:3,10',
            'geo_longitude' => 'required|decimal:3,10',
        ],
        'request_reset_password' => [
            'account' => 'required|string',
            'otp_type' => 'required|string|in:EMAIL,WHATSAPP'
        ],
        'reset_password' => [
            'account' => 'required|string',
            'otp_type' => 'required|string|in:EMAIL,WHATSAPP',
            'otp' => 'required|string',
            'new_password' => 'required|string|min:6',
            'confirm_password' => 'required|string|min:6|same:new_password'
        ],
        'change_password' => [
            'old_password' => 'required',
            'new_password' => 'required|string|min:6',
            'confirm_password' => 'required|string|min:6|same:new_password'
        ],
        'request_otp' => [
            'otp_type' => 'required|string|in:EMAIL,WHATSAPP'
        ]
    ];
}
