<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\ResponseAPI;
use App\UseCases\Customer as CustomerService;
use App\Validators\CustomerValidator;
use Exception;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

class CustomerController extends Controller
{
    use ResponseAPI;

    private $service;
    protected $validator;

    public function __construct(CustomerService $service, CustomerValidator $validator)
    {
        $this->service = $service;
        $this->validator = $validator;
    }

    public function index(Request $request)
    {
        try {
            $items = $this->service->index($request->all());

            $response = [
                'users_paginated' => $items
            ];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function find ($id)
    {
        try {
            $item = $this->service->find($id);

            $response = [
                'user' => $item
            ];

            return $this->success(trans("messages.success"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function create(Request $request)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            $exist = $this->service->checkEmailOrMobileNumber($request->all());

            if ($exist) {
                throw new Exception(trans('messages.email_or_mobile_number_already_registered'));
            }

            $item = $this->service->create($request->all());

            $response = [
                'user' => $item
            ];

            return $this->success(trans("messages.data_created"), $response);

        } catch (ValidatorException $e) {
            $errors = $e->getMessageBag();

            if ($errors->has('email')) {
                return $this->error(trans('messages.email_already_registered'), $e->getMessageBag(), 400);
            }

            if ($errors->has('mobile_number')) {
                return $this->error(trans('messages.mobile_number_already_registered'), $e->getMessageBag(), 400);
            }

            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->error($e->getMessage(), $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $exist = $this->service->checkEmailOrMobileNumberWithoutId($request->all(), $id);

            if ($exist) {
                throw new Exception(trans('messages.email_or_mobile_number_already_registered'));
            }

            $item = $this->service->update($request->all(), $id);

            $response = [
                'user' => $item
            ];

            return $this->success(trans("messages.data_updated"), $response);

        } catch (ValidatorException $e) {
            $errors = $e->getMessageBag();

            if ($errors->has('email')) {
                return $this->error(trans('messages.email_already_registered'), $e->getMessageBag(), 400);
            }

            if ($errors->has('mobile_number')) {
                return $this->error(trans('messages.mobile_number_already_registered'), $e->getMessageBag(), 400);
            }

            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->error($e->getMessage(), $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function delete($id)
    {
        try {
            $item = $this->service->delete($id);

            $response = [];

            return $this->success(trans("messages.data_deleted"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
