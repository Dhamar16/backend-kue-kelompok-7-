<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteService
{
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }

        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    public static function sendMessage(string $phone, string $message): array
    {
        $token = config('services.fonnte.token');

        if (empty($token)) {
            Log::warning('FONNTE_TOKEN belum diisi di .env');
            return [
                'ok' => false,
                'message' => 'Token Fonnte belum dikonfigurasi.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => $token,
            ])->asForm()->post('https://api.fonnte.com/send', [
                'target' => self::normalizePhone($phone),
                'message' => $message,
                'countryCode' => '62',
            ]);

            $body = $response->json();

            if (!$response->successful() || empty($body['status'])) {
                Log::error('Gagal kirim WhatsApp via Fonnte', [
                    'status' => $response->status(),
                    'body' => $body,
                ]);

                return [
                    'ok' => false,
                    'message' => $body['reason'] ?? 'Gagal mengirim pesan WhatsApp.',
                ];
            }

            return [
                'ok' => true,
                'data' => $body,
            ];
        } catch (\Throwable $e) {
            Log::error('Exception Fonnte: ' . $e->getMessage());

            return [
                'ok' => false,
                'message' => 'Tidak dapat terhubung ke layanan WhatsApp.',
            ];
        }
    }
}