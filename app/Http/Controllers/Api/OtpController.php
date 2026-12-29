<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;
use App\Services\FonnteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class OtpController extends Controller
{
    public function send(Request $request)
    {
        $user = $request->user();

        if ($user->phone_verified_at) {
            return response()->json([
                'message' => 'Nomor WhatsApp Anda sudah terverifikasi.',
            ], 422);
        }

        if (empty($user->phone)) {
            return response()->json([
                'message' => 'Nomor WhatsApp belum diisi di profil.',
            ], 422);
        }

        $phone = FonnteService::normalizePhone($user->phone);

        // Cooldown 60 detik agar tidak spam
        $recentOtp = OtpCode::where('phone', $phone)
            ->where('purpose', 'verify_phone')
            ->where('created_at', '>=', now()->subSeconds(60))
            ->latest()
            ->first();

        if ($recentOtp) {
            return response()->json([
                'message' => 'Tunggu 60 detik sebelum meminta kode OTP baru.',
            ], 429);
        }

        // Hapus / nonaktifkan OTP lama yang belum terpakai
        OtpCode::where('phone', $phone)
            ->where('purpose', 'verify_phone')
            ->whereNull('used_at')
            ->update(['used_at' => now()]);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = OtpCode::create([
            'phone' => $phone,
            'purpose' => 'verify_phone',
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(5),
        ]);

        $message = "Kode OTP Linds Kit'chen Anda adalah *{$code}*.\n\nBerlaku selama 5 menit. Jangan berikan kode ini kepada siapa pun.";

        $result = FonnteService::sendMessage($phone, $message);

        if (!$result['ok']) {
            $otp->delete();

            return response()->json([
                'message' => $result['message'],
            ], 500);
        }

        return response()->json([
            'message' => 'Kode OTP berhasil dikirim ke WhatsApp Anda.',
        ]);
    }

    public function verify(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|digits:6',
        ], [
            'code.required' => 'Kode OTP wajib diisi.',
            'code.digits' => 'Kode OTP harus 6 digit angka.',
        ]);

        $user = $request->user();
        $phone = FonnteService::normalizePhone((string) $user->phone);

        $otp = OtpCode::where('phone', $phone)
            ->where('purpose', 'verify_phone')
            ->whereNull('used_at')
            ->latest()
            ->first();

        if (!$otp) {
            return response()->json([
                'message' => 'Kode OTP tidak ditemukan. Silakan minta kode baru.',
            ], 422);
        }

        if ($otp->expires_at->isPast()) {
            $otp->update(['used_at' => now()]);

            return response()->json([
                'message' => 'Kode OTP sudah kedaluwarsa. Silakan minta kode baru.',
            ], 422);
        }

        if ($otp->attempts >= 5) {
            $otp->update(['used_at' => now()]);

            return response()->json([
                'message' => 'Terlalu banyak percobaan salah. Silakan minta kode baru.',
            ], 429);
        }

        if (!Hash::check($validated['code'], $otp->code_hash)) {
            $otp->increment('attempts');

            return response()->json([
                'message' => 'Kode OTP salah.',
            ], 422);
        }

        $otp->update(['used_at' => now()]);
        $user->forceFill(['phone_verified_at' => now()])->save();

        return response()->json([
            'message' => 'Nomor WhatsApp berhasil diverifikasi.',
            'user' => $user->fresh(),
        ]);
    }
}