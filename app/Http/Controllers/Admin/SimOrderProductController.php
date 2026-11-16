<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SimOrderProduct;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SimOrderProductController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'sim_products' => SimOrderProduct::orderBy('id')->get(['id', 'provider_name', 'category', 'limit']),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'provider_name' => ['required', 'string', 'max:80'],
            'category' => [
                'required',
                'string',
                'max:20',
                Rule::unique('sim_order_products')->where('provider_name', $request->provider_name),
            ],
            'limit' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $product = SimOrderProduct::create([
            'provider_name' => trim($data['provider_name']),
            'category' => trim($data['category']),
            'limit' => $data['limit'],
        ]);

        if ($request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'New SIM product added successfully.',
                'data' => ['sim_product' => $product],
            ], 201);
        }

        return back()->with('success', 'New SIM product added successfully.');
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'products' => ['required', 'array', 'min:1'],
            'products.*.id' => ['required', 'integer', 'distinct', 'exists:sim_order_products,id'],
            'products.*.limit' => ['required', 'integer', 'min:1', 'max:100000'],
        ]);

        $products = SimOrderProduct::whereKey(collect($data['products'])->pluck('id'))->get()->keyBy('id');

        DB::transaction(function () use ($data, $products): void {
            foreach ($data['products'] as $productData) {
                $products->get($productData['id'])->update([
                    'limit' => $productData['limit'],
                ]);
            }
        });

        if ($request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'SIM product limits updated successfully.',
                'data' => [
                    'sim_products' => SimOrderProduct::whereKey(collect($data['products'])->pluck('id'))
                        ->orderBy('id')
                        ->get(['id', 'provider_name', 'category', 'limit']),
                    'updated_count' => count($data['products']),
                ],
            ]);
        }

        return back()->with('success', 'SIM product limits updated successfully.');
    }

    public function destroy(Request $request, SimOrderProduct $simOrderProduct): JsonResponse|RedirectResponse
    {
        $productId = $simOrderProduct->id;
        $simOrderProduct->delete();

        if ($request->is('api/*')) {
            return response()->json([
                'success' => true,
                'message' => 'SIM product deleted successfully.',
                'data' => ['sim_product_id' => $productId],
            ]);
        }

        return back()->with('success', 'SIM product deleted successfully.');
    }
}
