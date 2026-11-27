<?php

namespace App\UseCases;

use App\Repositories\MachineRepository;
use Illuminate\Auth\Access\AuthorizationException;

class Machine
{
    public MachineRepository $repo;

    public function __construct(MachineRepository $repo)
    {
        $this->repo = $repo;
    }

    public function getList(array $request)
    {
        $params = [];
        if (isset($request['user_id'])) {
            $params['user_id'] = $request['user_id'];
        }
        $page = $request['page'] ?? 1;
        $size = $request['size'] ?? 10;

        return $this->repo->where($params)->orderBy('updated_at', 'desc')->paginate($size, ['*'], 'page', $page);
    }

    public function index($request)
    {
        return $this->repo->index($request);
    }

    public function find($id)
    {
        return $this->repo->with('masterMachine.machineCategory')->find($id);
    }

    public function create($data)
    {
        return $this->repo->create($data);
    }

    public function update($data, $id)
    {
        return $this->repo->update($data, $id);
    }

    public function delete($id)
    {
        return $this->repo->delete($id);
    }

    public function simpleSearch(string $user_id, string $keyword)
    {
        return $this->repo->simpleSearch($user_id, $keyword);
    }
}
