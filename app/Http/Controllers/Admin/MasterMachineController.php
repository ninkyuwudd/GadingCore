<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\ResponseAPI;
use App\UseCases\MasterMachine as MasterMachineService;
use App\Validators\MasterMachineValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;
use App\UseCases\MachineImport;
use App\Constants\Role;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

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
                'master_machine_paginated' => $items
            ];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function import(Request $request, MachineImport $importer)
    {
        $user = auth()->user();
        $authorized = $user->type === Role::TYPE_SUPER_ADMIN || $user->roles->contains(function ($role) {
            $menus = json_decode($role->access_menus ?? '[]', true) ?: [];
            return collect($menus)->contains(fn ($menu) => ($menu['name'] ?? '') === 'machine'
                && in_array('ADD', $menu['actions'] ?? [], true));
        });
        if (!$authorized) {
            return $this->error('Tidak memiliki hak untuk mengimpor mesin', [], 403);
        }

        $validation = Validator::make($request->all(), [
            'file' => 'required|file|mimes:xls,xlsx|max:5120',
            'use_code_as_barcode' => 'required|boolean',
            'commit' => 'required|boolean',
            'subgroups' => 'nullable|array|max:100',
            'subgroups.*' => 'required|string|max:255|distinct',
        ]);
        if ($validation->fails()) {
            return $this->error('File atau pilihan impor tidak valid', $validation->errors(), 422);
        }

        try {
            // Large local workbooks can take longer than a normal request.
            @set_time_limit(300);
            $result = $importer->run($request->file('file')->getRealPath(), $request->boolean('use_code_as_barcode'), $request->boolean('commit'), $request->input('subgroups', []));
            return $this->success('Pemeriksaan impor selesai', $result);
        } catch (\InvalidArgumentException $e) {
            return $this->error($e->getMessage(), [], 422);
        } catch (\Throwable $e) {
            report($e);
            return $this->error('File tidak dapat diproses', [], 500);
        }
    }

    public function importTemplate()
    {
        return response()->streamDownload(function () {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('SORT RESULT');
            $sheet->fromArray([['KodeBrg', 'NamaBrg', 'NamaKategori', 'Barcode']]);
            foreach (['A', 'B', 'C', 'D'] as $column) $sheet->getColumnDimension($column)->setWidth(25);
            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, 'template-impor-mesin.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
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

    public function create(Request $request)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            $item = $this->service->create($request->all());

            $response = [
                'master_machine' => $item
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
                'master_machine' => $item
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
