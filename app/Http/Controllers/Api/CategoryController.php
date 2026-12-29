<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

class CategoryController extends Controller
{
    // Menampilkan seluruh kategori
    public function index()
    {
        return response()->json(
            Category::withCount('products')->latest()->get()
        );
    }

    // Menambahkan kategori baru
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:categories,name',
        ]);

        $category = Category::create([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
        ]);

        return response()->json([
            'message' => 'Kategori berhasil ditambahkan',
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, Category $category)
    {
        $request->validate([
            'name' => 'required|string|max:255|unique:categories,name,' . $category->id,
        ]);

        $category->update([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
        ]);

        return response()->json([
            'message' => 'Kategori diperbarui',
            'data' => $category,
        ]);
    }

    // Menghapus kategori
    public function destroy(Category $category)
    {
        if ($category->products()->exists()) {
            return response()->json([
                'message' => 'Kategori tidak bisa dihapus karena masih pesanan yang harus diselesaikan',
            ], 422);
        }

        try {
            $category->delete();
        } catch (QueryException $e) {
            return response()->json([
                'message' => 'Kategori tidak bisa dihapus kaeran masih terhubung dengan data lain',
            ], 422);
        }

        return response()->json([
            'message' => 'kategori berhasil dihapus',
        ]);
    }
}
