<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Traits\ResponseAPI;
use App\UseCases\Inbox as InboxService;
use App\Validators\InboxValidator;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;

class InboxController extends Controller
{
    use ResponseAPI;

    private $service;
    protected $validator;

    public function __construct(InboxService $service, InboxValidator $validator)
    {
        $this->service = $service;
        $this->validator = $validator;
    }

    public function index(Request $request)
    {
        try {
            $params = $request->all();
            $user = auth()->user();

            $params['user_id'] = $user->id;

            $items = $this->service->index($params);

            $items->getCollection()->transform(function ($item) {
                $item->data = $item->data !== null && $item->data !== "" ? json_decode($item->data) : $item->data;

                return $item;
            });

            $response = [
                'inbox_paginated' => $items
            ];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function count(Request $request)
    {
        try {
            $params = $request->all();
            $user = auth()->user();

            $params['user_id'] = $user->id;

            $response = [
                'inbox_unread' => $this->service->unreadCount($params),
                'inbox_read' => $this->service->readCount($params)
            ];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function read(Request $request, $id)
    {
        try {
            if (!$this->service->read($id, auth()->id())) {
                return $this->error('Notifikasi tidak ditemukan', [], 404);
            }

            $response = [];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function readAll(Request $request)
    {
        try {
            $user = auth()->user();

            $params['user_id'] = $user->id;

            $this->service->readAll($params);

            $response = [];

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }
}
