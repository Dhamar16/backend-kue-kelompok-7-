<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    // Publik: Ambil daftar ulasan beserta produk yang dipesan & rata-rata rating
    public function index()
    {
        $reviews = Review::with(['user', 'order.items.product'])
            ->latest()
            ->take(9)
            ->get();

        $totalReviews = Review::count();
        $averageRating = $totalReviews > 0
            ? round(Review::avg('rating'), 1)
            : 5.0;

        return response()->json([
            'average_rating' => $averageRating,
            'total_reviews'  => $totalReviews,
            'data'           => $reviews,
        ]);
    }

    // Pelanggan: Kirim ulasan untuk pesanan yang sudah selesai
    public function store(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            abort(403, 'Anda tidak berhak mengulas pesanan ini.');
        }

        if ($order->status !== 'selesai') {
            abort(422, 'Ulasan hanya dapat diberikan untuk pesanan yang sudah selesai.');
        }

        if ($order->review()->exists()) {
            abort(422, 'Pesanan ini sudah pernah Anda ulas.');
        }

        $validated = $request->validate([
            'rating'  => 'required|integer|min:1|max:5',
            'comment' => 'required|string|min:5|max:500',
        ]);

        $review = Review::create([
            'user_id'  => $request->user()->id,
            'order_id' => $order->id,
            'rating'   => $validated['rating'],
            'comment'  => $validated['comment'],
        ]);

        return response()->json([
            'message' => 'Terima kasih atas ulasan Anda!',
            'data'    => $review,
        ], 201);
    }
}