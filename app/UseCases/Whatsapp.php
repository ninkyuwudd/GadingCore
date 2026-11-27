<?php

namespace App\UseCases;

use Exception;
use Illuminate\Support\Facades\Http;

class Whatsapp {
    public function send($phonenumber, $message) {
        try {
            Http::post(env('NOTIFICATION_URL') . '/whatsapp', [
                'phonenumber' => $phonenumber,
                'message' => $message
            ]);
        } catch (Exception $e) {}
    }
}
