<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'user')
            ->select('id', 'name', 'email', 'phone', 'role', 'is_blocked', 'phone_verified_at', 'created_at')
            ->latest()
            ->get();

        return response()->json($users);
    }

    public function toggleBlock(Request $request, User $user)
    {
        if ($user->role === 'admin' || $user->id === $request->user()->id) {
            return response()->json([
                'message' => 'Akun admin tidak dapat diblokir.',
            ], 422);
        }

        $newStatus = !$user->is_blocked;

        $user->forceFill(['is_blocked' => $newStatus])->save();

        if ($newStatus) {
            $user->tokens()->delete();
        }

        return response()->json([
            'message' => $newStatus ? 'Akun pelanggan berhasil diblokir.' : 'Blokir akun pelanggan berhasil dibuka.',
            'user' => $user->only(['id', 'name', 'email', 'phone', 'role', 'is_blocked', 'phone_verified_at']),
        ]);
    }
}