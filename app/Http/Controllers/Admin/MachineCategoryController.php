<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\ResponseAPI;
use App\UseCases\MachineCategory as MachineCategoryService;
use App\Validators\MachineCategoryValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

class MachineCategoryController extends Controller
{
    use ResponseAPI;

    private $service;
    protected $validator;

    public function __construct(MachineCategoryService $service, MachineCategoryValidator $validator)
    {
        $this->service = $service;
        $this->validator = $validator;
    }

    public function index(Request $request)
    {
        try {
            $items = $this->service->index($request->all());

            $response = [
                'machine_categories_paginated' => $items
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
                'machine' => $item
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

            $item = $this->service->create($request->all());

            $response = [
                'machine' => $item
            ];

            return $this->success(trans("messages.data_created"), $response);

        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $item = $this->service->update($request->all(), $id);

            $response = [
                'machine' => $item
            ];

            return $this->success(trans("messages.data_updated"), $response);

        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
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
