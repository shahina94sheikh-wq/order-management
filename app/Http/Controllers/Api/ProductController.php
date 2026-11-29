<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductIndexRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    public function index(ProductIndexRequest $request, ProductService $service): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Product::class);

        return ProductResource::collection($service->list(
            $request->user()->isAdmin(),
            $request->validated('search'),
            (int) $request->validated('per_page', 15),
        ));
    }

    public function store(StoreProductRequest $request, ProductService $service): JsonResponse
    {
        $this->authorize('create', Product::class);

        return (new ProductResource($service->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateProductRequest $request, Product $product, ProductService $service): ProductResource
    {
        $this->authorize('update', $product);

        return new ProductResource($service->update($product, $request->validated()));
    }

    public function destroy(Product $product, ProductService $service): Response
    {
        $this->authorize('delete', $product);
        $service->delete($product);

        return response()->noContent();
    }
}
