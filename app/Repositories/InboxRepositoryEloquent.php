<?php

namespace App\Repositories;

use Prettus\Repository\Eloquent\BaseRepository;
use Prettus\Repository\Criteria\RequestCriteria;
use App\Repositories\InboxRepository;
use App\Entities\Inbox;
use App\Validators\InboxValidator;
use Illuminate\Support\Str;

/**
 * Class InboxRepositoryEloquent.
 *
 * @package namespace App\Repositories;
 */
class InboxRepositoryEloquent extends BaseRepository implements InboxRepository
{
    /**
     * Specify Model class name
     *
     * @return string
     */
    public function model()
    {
        return Inbox::class;
    }

    /**
    * Specify Validator class name
    *
    * @return mixed
    */
    public function validator()
    {

        return InboxValidator::class;
    }


    /**
     * Boot up the repository, pushing criteria
     */
    public function boot()
    {
        $this->pushCriteria(app(RequestCriteria::class));
    }

    public function index($data)
    {
        $model = $this->model->orderBy('created_at', 'desc');

        $model = $model->where('user_id', $data['user_id']);

        $page = $data['page'] ?? 1;
        $size = $data['size'] ?? null;

        return $model->paginate($size, ['*'], 'page', $page ?? 1);
    }

    public function read($id, $userId)
    {
        $item = $this->model->where('user_id', $userId)->find($id);
        if (!$item) return null;

        $item->update([
            'is_read' => true
        ]);

        return $item;
    }

    public function readAll($data)
    {
        $this->model->where('user_id', $data['user_id'])->where('is_read', false)->update([
            'is_read' => true
        ]);

        return [];
    }

    public function unreadCount($data)
    {
        return $this->model->where('user_id', $data['user_id'])->where('is_read', false)->count();
    }

    public function readCount($data)
    {
        return $this->model->where('user_id', $data['user_id'])->where('is_read', true)->count();
    }
}
