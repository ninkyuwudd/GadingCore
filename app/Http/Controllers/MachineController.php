<?php
namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use App\UseCases\Machine as MachineService;
use App\Validators\ServiceValidator;
use Illuminate\Http\Request;
use App\Validators\MachineValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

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
    public function __construct(MachineService $service, MachineValidator $validator)
    {
        $this->service = $service;
        $this->validator = $validator;
    }

    public function getList(Request $request)
    {
        try {
            $user_id = auth()->user()->id;
            $input = $request->all();
            $input['user_id'] = $user_id;
            $machines_paginated = $this->service->getList($input);

            $response = compact('machines_paginated');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function index(Request $request)
    {
        try {
            $user_id = auth()->user()->id;

            $items = $this->service->index(array_merge($request->all(), ['user_id' => $user_id]));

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

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function create(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            $user_id = auth()->user()->id;

            $item = $this->service->create(array_merge($request->all(), ['user_id' => $user_id]));

            $response = [
                'machine' => $item
            ];

            return $this->success(trans('messages.data_created'), $response);
        } catch (ValidatorException $e) {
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
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $user_id = auth()->user()->id;

            $item = $this->service->update(array_merge($request->all(), ['user_id' => $user_id]), $id);

            $response = [
                'machine' => $item
            ];

            return $this->success(trans('messages.machine_data_created'), $response);
        } catch (ValidatorException $e) {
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
            // Customers delete only their own machines, and not while a booking
            // for it is still running. The row is kept (soft delete) for history.
            $machine = \App\Entities\Machine::find($id);
            if (!$machine || $machine->user_id !== auth()->id()) {
                return $this->error('Mesin tidak ditemukan.', [], 404);
            }
            $open = \Illuminate\Support\Facades\DB::table('services')->where('machine_id', $id)
                ->whereIn('status', [\App\Constants\Status::PENDING, \App\Constants\Status::ACCEPTED,
                    \App\Constants\Status::ONGOING, \App\Constants\Status::ONGOING2,
                    \App\Constants\Status::PROCESSING, \App\Constants\Status::VALIDATING])
                ->exists();
            if ($open) {
                return $this->error('Mesin ini masih punya pesanan yang belum selesai.', [], 422);
            }
            $machine->deleted_by = auth()->id();
            $machine->save();
            $item = $machine->delete();

            $response = [];

            return $this->success(trans("messages.data_deleted"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function simpleSearch(Request $request)
    {
        try {
            $keyword = $request->input('keyword') ?? '';
            $user_id = auth()->user()->id;
            $machines = $this->service->simpleSearch($user_id, $keyword);

            $response = compact('machines');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
