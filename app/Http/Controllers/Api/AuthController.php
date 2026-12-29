<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function register(Request $request) 
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'message' => 'register berhasil, silahkan login',
            'user' => $user,
        ], 201);
    }


    public function login(Request $request) {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'message' => 'email atau password salah'
            ], 401);
        }

        if ($user->is_blocked) {
            return response()->json([
                'message' => 'Akun anda sedang diblokir silahkan hubungi admin.',
            ], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'login berhasil',
            'token' => $token,
            'user' => $user,
        ]);
    }

    public function logout(Request $request) {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'logout berhasil'
        ]); 
    }

    public function updateProfile(Request $request) {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email|unique:users,email,' . $user->id,
        ]);

        $phoneChanged = preg_replace('/\D/', '', (string) $user->phone)
            !== preg_replace('/\D/', '', $validated['phone']); 


        $user->update($validated);

        if($phoneChanged) {
            $user->forceFill(['phone_verified_at' => null])->save();
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui',
            'user' => $user,
        ]);
    }

    public function forgotPassword(Request $request) 
    {
        $validated = $request->validate([
            'email' => 'required|email|exists:users,email',
            'phone' => 'required|string|max:20',
            'password' => 'required|string|min:6|confirmed',
        ], [
            'email.exists' => 'Email tidak ditemukan di sistem.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok',
            'password.min' => 'Password baru minimal 6 karakter',
        ]);

        $cleanInputPhone = preg_replace('/\D/', '', $validated['phone']);

        $user = User::where('email', $validated['email'])->first();
        $cleanUserPhone = preg_replace('/\D/', '', (string) $user->phone);

        if (empty($cleanUserPhone) || $cleanInputPhone !== $cleanUserPhone) {
            return response()->json([
                'message' => 'Nomor WhatsApp tidak sesuai dengan email tersebut.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        return response()->json([
            'message' => 'Password berhasil diubah. Silakan login dengan password baru Anda.',
        ]);
    }

    public function googleLogin(Request $request)
    {
        $request->validate([
            'credential' => 'required|string',
        ]);

        // Verifikasi ID token ke server Google
        $response = Http::get('https://oauth2.googleapis.com/tokeninfo', [
            'id_token' => $request->credential,
        ]);

        if (!$response->ok()) {
            return response()->json([
                'message' => 'Token google tidak valid',
            ], 401);
        }

        $googleUser = $response->json();

        // Memastikan token benar-benar untuk aplikasi ini
        $expectedClientId = config('services.google.client_id');
        if (($googleUser['aud'] ?? null) !== $expectedClientId) {
            return response()->json([
                'message' => 'Client ID Google tidak sesuai',
            ], 401);
        }

        if (($googleUser['email_verified'] ?? false) !== 'true' && ($googleUser['email_verified'] ?? false) !== true) {
            return response()->json([
                'message' => 'Email Google belum terverifikasi',
            ], 401);
        }

        $email = $googleUser['email'];
        $name = $googleUser['name'] ?? explode('@', $email)[0];

        $user = User::where('email', $email)->first();

        // Kalau belum terdaftar, otomatis buat akun baru sebagai 'user'
        if (!$user) {
            $user = new User([
                'name' => $name,
                'email' => $email,
                'password' => Hash::make(Str::random(24)),
                'phone' => null,
            ]);
            $user->forceFill(['role' => 'user'])->save();
        }

        if ($user->is_blocked) {
            return response()->json([
                'message' => 'Akun anda sedang diblokir silahkan hubungi admin.',
            ], 403);
        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'message' => 'berhasil login',
            'token' => $token,
            'user' => $user,
        ]);

        $user->forceFi;;(['last_seen_at' => now()])->saveQueitly();
    }
}
