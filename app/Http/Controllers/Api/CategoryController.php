<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function index()
    {
        return response()->json(Category::latest()->get());
    }

    public function store(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255|unique:categories,name']);

        $category = Category::create([
            'name' => $request->name,
            'slug' =>Str::slug($request->name),
        ]);

        return response()->json([
            'message' => 'Kategori berhasil ditambahkan',
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, Category $category)
    {
        $request->validate(['name' => 'required|string|max:225|unique:categories, name.' . $category->$id]);

        $category->update([
            'name' => $request->name,
            'slug' => Str::slug($request->name),
        ]);
        return response()->json(['message' => 'Kategori diperbarui', 'data' => $category]);
    }

    public function destroy(Category $category) {
        $category->delete();
        return response()->json(['message' => 'kategori dihapus']);
    }
}
