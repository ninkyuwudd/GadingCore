<?php

namespace App\UseCases;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class Whatsapp {
    public function send($phonenumber, $message) {
        $token = config('services.fonnte.token');
        if (!$token) {
            throw new RuntimeException('Layanan WhatsApp belum dikonfigurasi.', 500);
        }

        $target = preg_replace('/[\s()\-]/', '', (string) $phonenumber);
        if (!preg_match('/^\+?[0-9]{8,15}$/', $target)) {
            throw new RuntimeException('Nomor WhatsApp tidak valid.', 500);
        }
        $target = ltrim($target, '+');

        try {
            $response = Http::timeout(10)->withHeaders(['Authorization' => $token])->asForm()->post('https://api.fonnte.com/send', [
                'target' => $target,
                'message' => $message
            ])->throw();
            if ($response->json('status') !== true) {
                throw new RuntimeException('Fonnte menolak permintaan pengiriman.');
            }
        } catch (Throwable $e) {
            Log::warning('Pengiriman pesan WhatsApp gagal.', ['exception' => get_class($e)]);
            throw new RuntimeException('Pengiriman pesan WhatsApp gagal.', 500);
        }
    }
}
