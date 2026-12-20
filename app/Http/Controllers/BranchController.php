<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use App\UseCases\Branch;
use App\Validators\ServiceValidator;
use Illuminate\Http\Request;
use App\Validators\BranchValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

class BranchController extends Controller
{
    use ResponseAPI;

    private $branchUC;
    protected $validator;

    /**
     * BranchController constructor.
     *
     * @param Branch $branchUC
     * @param BranchValidator $validator
     */
    public function __construct(Branch $branchUC, BranchValidator $validator)
    {
        $this->branchUC = $branchUC;
        $this->validator = $validator;
    }

    public function getList(Request $request)
    {
        try {
            $branches_paginated = $this->branchUC->getList($request->all());

            $response = compact('branches_paginated');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getDetail(Request $request, string $branch_id)
    {
        try {
            $branch = $this->branchUC->find($branch_id);

            $response = compact('branch');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getByCity(Request $request)
    {
        try {
            $city_id = $request->input('city_id');
            $city = $request->input('city');

            $params = [
                'city_id' => $city_id,
                'city' => $city,
                'coverage_only' => $request->boolean('coverage_only'),
            ];

            $branches = $this->branchUC->getByCity($params);

            $response = compact('branches');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function create(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);
            $request->validate(['code' => 'nullable|digits:3|unique:branches,code'], [
                'code.digits' => 'Kode cabang harus 3 angka, contoh 001.',
                'code.unique' => 'Kode cabang sudah dipakai cabang lain.',
            ]);

            $branch = $this->branchUC->create($request->all());

            $response = array(
                'branch' => $branch
            );

            return $this->success(trans('messages.branch_data_created'), $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->error(collect($e->errors())->flatten()->first(), $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, string $branch_id)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);
            $request->validate(['code' => 'nullable|digits:3|unique:branches,code,' . $branch_id], [
                'code.digits' => 'Kode cabang harus 3 angka, contoh 001.',
                'code.unique' => 'Kode cabang sudah dipakai cabang lain.',
            ]);

            $branch = $this->branchUC->update($branch_id, $request->all());

            $response = array(
                'branch' => $branch
            );

            return $this->success(trans('messages.data_updated'), $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->error(collect($e->errors())->flatten()->first(), $e->errors(), 422);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
