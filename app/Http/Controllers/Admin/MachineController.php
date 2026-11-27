<?php
namespace App\Http\Controllers\Admin;

use App\Traits\ResponseAPI;
use App\UseCases\Machine;
use Illuminate\Http\Request;
use App\Validators\MachineValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;
use App\Http\Controllers\Controller;

class MachineController extends Controller
{
    use ResponseAPI;

    private $service;
    protected $validator;

    /**
     * MachineController constructor.
     *
     * @param Machine $service
     * @param MachineValidator $validator
     */
    public function __construct(Machine $service, MachineValidator $validator)
    {
        $this->service = $service;
    }

    public function simpleSearch(Request $request)
    {
        try {
            $keyword = $request->input('keyword') ?? '';
            $user_id = $request->input('user_id') ?? '';
            $machines = $this->service->simpleSearch($user_id, $keyword);

            $response = compact('machines');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function index(Request $request)
    {
        try {
            $items = $this->service->index($request->all());

            $response = [
                'machines_paginated' => $items
            ];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function find($id)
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
}
