<?php

namespace App\Http\Controllers\API;

use App\Http\Requests\API\ProductRequest;
use App\Http\Resources\API\ProductResource;
use App\Models\Product;
use App\Support\PerPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends BaseController
{
    /**
     * Display a listing of the resource.
     *
     * The listing is the catalogue history: it includes soft-deleted products
     * (withTrashed), so a deleted product stays visible in the list. A single
     * product (show/update) is only found while it is not trashed, so a trashed
     * product answers 404 there. This asymmetry is the intended contract.
     */
    public function index(Request $request): JsonResponse
    {
        $products = Product::withTrashed()
            ->with('categories')
            ->orderByDesc('id')
            ->paginate(PerPage::from($request))
            ->through(fn (Product $product) => new ProductResource($product));

        return $this->sendPaginatedResponse($products, 'Product retrieved successfully.');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ProductRequest $request): JsonResponse
    {
        $data = $request->validated();
        $categoryIds = $data['categories'];
        unset($data['categories']);

        // The product row and its category links are written together: a
        // failure of the sync must not leave a product without its categories.
        $product = DB::transaction(function () use ($data, $categoryIds) {
            $product = Product::create($data);
            $product->categories()->sync($categoryIds);

            return $product;
        });

        $product->load('categories');

        return $this->sendResponse(new ProductResource($product), 'Product created successfully.', 201);
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        $product = Product::with('categories')->find($id);

        if (is_null($product)) {
            return $this->sendError('Product not found.');
        }

        return $this->sendResponse(new ProductResource($product), 'Product retrieved successfully.');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(ProductRequest $request, $id): JsonResponse
    {
        $product = Product::find($id);

        if (is_null($product)) {
            return $this->sendError('Product not found.');
        }

        $data = $request->validated();
        $categoryIds = $data['categories'];
        unset($data['categories']);

        // The product update and its category sync are written together: a
        // failure of the sync must not leave the product half updated.
        DB::transaction(function () use ($product, $data, $categoryIds) {
            $product->update($data);

            // The categories were not touched by the update before, so a product
            // kept the categories it was created with.
            $product->categories()->sync($categoryIds);
        });

        $product->load('categories');

        return $this->sendResponse(new ProductResource($product), 'Product updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return $this->sendResponse([], 'Product deleted successfully.');
    }
}
