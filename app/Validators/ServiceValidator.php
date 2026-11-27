<?php

namespace App\Validators;

use \Prettus\Validator\Contracts\ValidatorInterface;
use \Prettus\Validator\LaravelValidator;

/**
 * Class ServiceValidator.
 *
 * @package namespace App\Validators;
 */
class ServiceValidator extends LaravelValidator
{
    /**
     * Validation Rules
     *
     * @var array
     */
    protected $rules = [
        ValidatorInterface::RULE_CREATE => [
            'machine_id' => 'required|exists:machines,id',
            'booking_date' => 'required|date_format:Y-m-d',
            'booking_time' => 'required|date_format:H:i:s',
            'location' => 'nullable|string',
            'problem' => 'nullable|string',
            'photos' => 'nullable|array',
            'service_type' => 'required|string',
        ],
        ValidatorInterface::RULE_UPDATE => [
            'status' => 'string|in:processing,to_approval,complete,cancel',
            'schedule_datetime' => 'date_format:Y-m-d H:i:s',
            'service_type' => 'string',
            'customer.name' => 'string',
            'customer.email' => 'string|email',
            'customer.mobile_phone' => 'string',
            'customer.branch_id' => 'string',
            'customer.address_province_id' => 'integer',
            'customer.address_city_id' => 'string',
            'customer.address_district_id' => 'integer',
            'customer.address_vilage_id' => 'integer',
            'customer.address_province' => 'string',
            'customer.address_city' => 'string',
            'customer.address_district' => 'string',
            'customer.address_village' => 'string',
            'customer.address_detail' => 'string',
            'customer.address_postal_code' => 'string',
            'machine.machine_id' => 'string',
            'machine.master_machine_id' => 'string',
            'machine.serial_number' => 'string',
            'machine.purchased_date' => 'string',
        ],
        'customer_booking' => [
            'machine_id' => 'required|exists:machines,id',
            'booking_date' => 'required|date_format:Y-m-d',
            'booking_time' => 'required|date_format:H:i:s',
            'location' => 'required|string',
            'problem' => 'nullable|string',
            'photos' => 'nullable|array',
            'service_type' => 'required|string',
        ],
        'customer_update_booking' => [
            'booking_date' => 'required|date_format:Y-m-d',
            'booking_time' => 'required|date_format:H:i:s',
            'location' => 'required|string',
            'problem' => 'nullable|string',
            'service_type' => 'required|string',
            'photos' => 'nullable|array',
        ],
        'assign_technician' => [
            'user_technician_id' => 'required|exists:users,id',
        ],
        'processing' => [
            'location_log' => 'array',
            'location_log.location' => 'required|string',
            'location_log.geo_latitude' => 'required|numeric|between:-90,90',
            'location_log.geo_longitude' => 'required|numeric|between:-180,180',
            'location_log.accuracy_meters' => 'nullable|numeric|between:0,99999999',
            'photos' => 'array',
        ],
        'to_approval' => [
            'photos' => 'array',
        ],
        'validating' => [
            'feedback' => 'string|nullable',
            'description' => 'string|nullable',
            'photos' => 'array',
        ],
        'complete' => [
            'review' => 'array|nullable',
            'review.rating' => 'required|numeric|min:1|max:5',
            'review.review' => 'nullable|string',
        ],
        'cancel' => [
            'reason' => 'required|string',
        ],
        'reject_booking' => [
            'reason' => 'required|string',
        ],
        'update_list' => [
            'service_cost' => 'required|numeric',
            'list' => 'array',
            'list.*.id' => 'exists:service_lists,id',
            'list.*.sparepart_name' => 'required|string',
            'list.*.type' => 'required|string',
            'list.*.cost' => 'required|numeric',
            'list.*.amount' => 'required|numeric',
            'list.*.note' => 'string',
        ],
        'log_geo_location' => [
            'location' => 'required|string',
            'geo_latitude' => 'required|numeric|between:-90,90',
            'geo_longitude' => 'required|numeric|between:-180,180',
            'accuracy_meters' => 'nullable|numeric|between:0,99999999',
        ],
        'dashboard_params' => [
            'date_from' => 'date_format:Y-m-d',
            'date_to' => 'date_format:Y-m-d',
            'branch_id' => 'exists:branches,id',
            'technician_id' => 'exists:users,id',
        ]
    ];
}
