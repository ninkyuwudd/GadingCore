<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Prettus\Validator\Contracts\ValidatorInterface;
use Prettus\Validator\Exceptions\ValidatorException;
use App\Validators\RoleValidator;
use App\Traits\ResponseAPI;
use App\UseCases\Role;
use App\UseCases\Module;

class RoleController extends Controller
{
    use ResponseAPI;

    private $roleUC;
    private $moduleUC;
    protected $validator;

    /**
     * RoleController constructor.
     *
     * @param Role $roleUC
     * @param Module $moduleUC
     * @param RoleValidator $validator
     */
    public function __construct(Role $roleUC, Module $moduleUC, RoleValidator $validator)
    {
        $this->roleUC = $roleUC;
        $this->moduleUC = $moduleUC;
        $this->validator = $validator;
    }

    public function index(Request $request)
    {
        try {
            $roles = $this->roleUC->getList($request->all());

            $response = compact('roles');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function detail(Request $request, string $role_id)
    {
        try {
            $role = $this->roleUC->find($role_id);
            // $modules = $this->moduleUC->getList();

            $response = compact('role');

            return $this->success(trans('messages.success'), $response);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function create(Request $request)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_CREATE);

            $role = $this->roleUC->create($request->all());

            $response = array(
                'role' => $role
            );

            return $this->success(trans('messages.role_data_created'), $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }

    public function update(Request $request, string $role_id)
    {
        try {
            $this->validator->with($request->all())->passesOrFail(ValidatorInterface::RULE_UPDATE);

            $role = $this->roleUC->update($role_id, $request->all());

            $response = array(
                'role' => $role
            );

            return $this->success(trans('messages.role_data_created'), $response);
        } catch (ValidatorException $e) {
            return $this->error(trans('messages.validation_error'), $e->getMessageBag(), 400);
        } catch (\Exception $e) {
            return $this->error(trans('messages.internal_error'), $e->getMessage(), 500);
        }
    }
}

