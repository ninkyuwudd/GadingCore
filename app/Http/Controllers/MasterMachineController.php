<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\ResponseAPI;
use App\UseCases\MasterMachine as MasterMachineService;
use App\Validators\MasterMachineValidator;

class MasterMachineController extends Controller
{
    use ResponseAPI;

    private $service;
    protected $validator;

    public function __construct(MasterMachineService $service, MasterMachineValidator $validator)
    {
        $this->service = $service;
        $this->validator = $validator;
    }

    public function index(Request $request)
    {
        try {
            $items = $this->service->index($request->all());

            $response = [
                'master_machines_paginated' => $items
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
                'master_machine' => $item
            ];

            return $this->success(trans("messages.success"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
