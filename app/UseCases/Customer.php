<?php

namespace App\UseCases;

use App\Mail\UserCreatedMail;
use App\Repositories\CustomerRepository;
use Exception;
use Illuminate\Support\Facades\Mail;

class Customer
{
    public CustomerRepository $repo;

    public function __construct(CustomerRepository $repo)
    {
        $this->repo = $repo;
    }

    public function index($request)
    {
        return $this->repo->index($request);
    }

    public function create($data)
    {
        $user = auth()->user();

        $randomPassword = substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ'), 0, 6);

        $item = $this->repo->create(
            array_merge($data, ['password' => $randomPassword])
        );

        if (!empty($item)) {
            $mail = array(
                'user_name' => $item->name,
                'company_name' => config('app.name'),
                'created_by_name' => $user->name,
                'user_email' => $item->email,
                'user_password' => $randomPassword,
            );

            $responseMail = Mail::to($item->email)->send(new UserCreatedMail($mail));
        }

        return $item;
    }

    public function update($data, $id)
    {
        return $this->repo->update($data, $id);
    }

    public function find($id)
    {
        return $this->repo->with(['machines.masterMachine', 'branches', 'customer', 'profile'])->find($id);
    }

    public function delete($id)
    {
        return $this->repo->delete($id);
    }

    public function checkEmailOrMobileNumber($data)
    {
        $item = $this->repo->where('email', $data['email'])->orWhere('mobile_number', $data['mobile_number'])->first();

        return $item !== null;
    }

    public function checkEmailOrMobileNumberWithoutId($data, $id)
    {
        $item = $this->repo
                    ->where(function ($query) use ($data) {
                        $query->where('email', $data['email'])
                        ->orWhere('mobile_number', $data['mobile_number']);
                    })
                    ->where('id', '!=', $id)
                    ->first();

        return $item !== null;
    }
}
