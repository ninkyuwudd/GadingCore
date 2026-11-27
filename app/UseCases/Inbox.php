<?php

namespace App\UseCases;

use App\Repositories\InboxRepository;

class Inbox
{
    public InboxRepository $repo;

    public function __construct(InboxRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index($request)
    {
        return $this->repo->index($request);
    }

    public function create($data)
    {
        return $this->repo->create($data);
    }

    public function update($data, $id)
    {
        return $this->repo->update($data, $id);
    }

    public function find($id)
    {
        return $this->repo->find($id);
    }

    public function delete($id)
    {
        return $this->repo->delete($id);
    }

    public function read($id, $userId)
    {
        return $this->repo->read($id, $userId);
    }

    public function readAll($request)
    {
        return $this->repo->readAll($request);
    }

    public function unreadCount($request)
    {
        return $this->repo->unreadCount($request);
    }

    public function readCount($request)
    {
        return $this->repo->readCount($request);
    }
}
