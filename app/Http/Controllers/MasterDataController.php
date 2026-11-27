<?php

namespace App\Http\Controllers;

use App\Traits\ResponseAPI;
use App\UseCases\MasterData;
use Illuminate\Http\Request;

class MasterDataController extends Controller
{
    use ResponseAPI;

    private $masterDataUC;

    /**
     * MasterDataController constructor.
     *
     * @param MasterData $masterDataUC
     */
    public function __construct(MasterData $masterDataUC)
    {
        $this->masterDataUC = $masterDataUC;
    }

    public function getCities(Request $request)
    {
        try {
            $limit = $request->input('limit', $this->masterDataUC::DEFAULT_LIMIT);
            $cities_paginated = $this->masterDataUC->getCities($request->all());

            $response = compact('cities_paginated');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getMstMachines(Request $request)
    {
        try {
            $keyword = $request->input('keyword', null);
            $limit = $request->input('limit', $this->masterDataUC::DEFAULT_LIMIT);
            $mst_machines = $this->masterDataUC->searchMstMachines([
                'keyword' => $keyword,
                'limit' => (int) $limit
            ]);

            $response = compact('mst_machines');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function findMstMachineByBarcode($barcode)
    {
        try {
            $mst_machine = $this->masterDataUC->findMstMachineByBarcode($barcode);

            $response = compact('mst_machine');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
