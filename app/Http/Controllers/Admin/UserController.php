<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Prettus\Validator\Contracts\ValidatorInterface;
use App\Traits\ResponseAPI;
use App\UseCases\User as UserService;
use App\Validators\UserValidator;
use App\Constants\Role;
use App\Entities\User;
use Exception;

class UserController extends Controller
{
    use ResponseAPI;

    private $userUC;
    protected $validator;

    public function __construct(UserService $userUC, UserValidator $validator)
    {
        $this->userUC = $userUC;
        $this->validator = $validator;
    }

    public function index()
    {
        try {
            $params = request()->all();
            $user = auth()->user();
            if ($user->type !== Role::TYPE_SUPER_ADMIN) {
                $params['branch_ids'] = $user->branches->pluck('id')->toArray();
            }
            $users_paginated = $this->userUC->getPaginated($params);

            $response = compact('users_paginated');

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function detail(string $user_id)
    {
        $targetType = User::whereKey($user_id)->value('type');
        if ($targetType === Role::TYPE_CUSTOMER) {
            app(CustomerReportController::class)->customer($user_id);
        }
        try {
            $user = $this->userUC->getDetail($user_id);

            $response = compact('user');

            return $this->success(trans("messages.success"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function create(Request $request)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            $admin = auth()->user();

            $user = $this->userUC->create($request->all(), $admin);

            $response = compact('user');

            return $this->success(trans("messages.data_created"), $response);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();

            if ($errors->has('email')) {
                return $this->error(trans('messages.email_already_registered'), $e->getMessageBag(), 400);
            }
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, string $user_id)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $exist = $this->userUC->checkEmailWithoutId($request->all(), $user_id);

            if ($exist) {
                throw new Exception(trans('messages.email_already_registered'));
            }

            $user = $this->userUC->update($user_id, $request->all());

            $response = compact('user');

            return $this->success(trans("messages.data_updated"), $response);

        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();

            if ($errors->has('email')) {
                return $this->error(trans('messages.email_already_registered'), $e->getMessageBag(), 400);
            }
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);

        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function simpleSearch(Request $request)
    {
        try {
            $keyword = $request->get('keyword') ?? '';
            $type = $request->get('type') ?? Role::TYPE_CUSTOMER;

            // Filter Branch berdasarkan User Params
            $branchUserId = $request->get('userId');

            $user = auth()->user();

            $branches = [];
            if ($user->type !== Role::TYPE_SUPER_ADMIN) {
                $allowedBranches = $user->branches->pluck('id')->all();
                if ($branchUserId !== null) {
                    $branchUser = User::with('branches')->find($branchUserId);

                    if ($branchUser === null) throw new \Exception('User tidak ditemukan');

                    $branches = array_values(array_intersect($allowedBranches, $branchUser->branches->pluck('id')->all()));
                } else {
                    $branches = $allowedBranches;
                }
                if (empty($branches)) {
                    return $this->success(trans('messages.success'), ['users' => []]);
                }
            }

            if ($request->filled('branch_id')) {
                $requestedBranch = $request->input('branch_id');
                if ($user->type !== Role::TYPE_SUPER_ADMIN && !in_array($requestedBranch, $branches, true)) {
                    return $this->success(trans('messages.success'), ['users' => []]);
                }
                $branches = [$requestedBranch];
            }

            $users = $this->userUC->simpleSearch($keyword, $type, $branches);

            $response = compact('users');

            return $this->success(trans("messages.success"), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function getSelfProfile()
    {
        try {
            $user = $this->userUC->getDetail(auth()->id())->load('profile');

            $response = compact('user');

            return $this->success('messages.success', $response);
        } catch (\Exception $e) {
            return $this->error('messages.internal_error', $e->getMessage(), 500);
        }
    }

    public function selfProfileUpdate(Request $request)
    {
        try {
            $error = $this->validator->with($request->all())->passesOrFail('admin_update_profile');

            $user = $this->userUC->adminUpdateProfile(auth()->id(), $request->all());

            $response = compact('user');

            return $this->success(trans("messages.data_updated"), $response);
        } catch (\Prettus\Validator\Exceptions\ValidatorException $e) {
            $errors = $e->getMessageBag();

            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}
