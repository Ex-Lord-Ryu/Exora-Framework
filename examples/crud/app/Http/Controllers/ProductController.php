<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use Exora\Http\Exception\NotFoundHttpException;
use Exora\Http\Request;
use Exora\Http\Response;

class ProductController
{
    /**
     * @return array<string, mixed>
     */
    public function index(Request $request): array
    {
        $query = Product::query()->orderBy('id');

        $search = $request->query('search');
        if (is_string($search) && $search !== '') {
            $query->where('name', 'like', '%' . $search . '%');
        }

        $perPage = (int) $request->query('per_page', 10);
        $page = max(1, (int) $request->query('page', 1));

        return $query->paginate($perPage, $page)->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function show(Request $request, int $id): array
    {
        return $this->findOrFail($id)->toArray();
    }

    public function store(Request $request): Response
    {
        $product = Product::create($this->payload($request));

        return Response::json($product->toArray(), 201);
    }

    /**
     * @return array<string, mixed>
     */
    public function update(Request $request, int $id): array
    {
        $product = $this->findOrFail($id);
        $product->update($this->payload($request, partial: true));

        return $product->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function destroy(Request $request, int $id): array
    {
        $this->findOrFail($id)->delete();

        return ['deleted' => true];
    }

    protected function findOrFail(int $id): Product
    {
        $product = Product::find($id);

        if ($product === null) {
            throw new NotFoundHttpException("Product [{$id}] not found.");
        }

        return $product;
    }

    /**
     * @return array<string, mixed>
     */
    protected function payload(Request $request, bool $partial = false): array
    {
        $data = [];

        if (!$partial || $request->has('name')) {
            $data['name'] = (string) $request->input('name', '');
        }

        if (!$partial || $request->has('description')) {
            $data['description'] = $request->input('description');
        }

        if (!$partial || $request->has('price')) {
            $data['price'] = (float) $request->input('price', 0);
        }

        if (!$partial || $request->has('stock')) {
            $data['stock'] = (int) $request->input('stock', 0);
        }

        if (!$partial || $request->has('active')) {
            $data['active'] = (bool) $request->input('active', true);
        }

        return $data;
    }
}
