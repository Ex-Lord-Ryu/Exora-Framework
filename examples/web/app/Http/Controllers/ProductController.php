<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use Exora\Auth\AccessDeniedHttpException;
use Exora\Auth\AuthManager;
use Exora\Auth\Gate;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class ProductController
{
    public function index(AuthManager $auth): View
    {
        $user = $auth->guard('session')->user();
        $products = Product::query()->where('user_id', '=', $user?->getAuthIdentifier())->orderBy('id', 'desc')->get();

        return view('products.index', ['products' => $products]);
    }

    public function create(): View
    {
        return view('products.create');
    }

    public function store(Request $request, AuthManager $auth): Response
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'price' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:1000',
        ]);

        $user = $auth->guard('session')->user();

        Product::create([
            'user_id' => $user?->getAuthIdentifier(),
            'name' => $data['name'],
            'price' => (float) $data['price'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect('/products');
    }

    public function edit(Request $request, int $id, Gate $gate): View
    {
        $product = $this->findOrFail($id);

        if ($gate->denies('update', $product)) {
            throw new AccessDeniedHttpException();
        }

        return view('products.edit', ['product' => $product]);
    }

    public function update(Request $request, int $id, Gate $gate): Response
    {
        $product = $this->findOrFail($id);

        if ($gate->denies('update', $product)) {
            throw new AccessDeniedHttpException();
        }

        $data = $request->validate([
            'name' => 'required|string|min:2|max:120',
            'price' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:1000',
        ]);

        $product->update([
            'name' => $data['name'],
            'price' => (float) $data['price'],
            'description' => $data['description'] ?? null,
        ]);

        return redirect('/products');
    }

    public function destroy(Request $request, int $id, Gate $gate): Response
    {
        $product = $this->findOrFail($id);

        if ($gate->denies('delete', $product)) {
            throw new AccessDeniedHttpException();
        }

        $product->delete();

        return redirect('/products');
    }

    protected function findOrFail(int $id): Product
    {
        $product = Product::find($id);

        if ($product === null) {
            throw new NotFoundHttpException("Produk [{$id}] tidak ditemukan.");
        }

        return $product;
    }
}
