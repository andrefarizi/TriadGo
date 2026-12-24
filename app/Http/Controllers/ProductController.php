<?php


namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Models\Product;
use App\Models\ProductRequest;

class ProductController extends Controller
{
    /**
     * Store product dengan auto-generated SKU
     */
    public function myProducts()
    {
        // Get products for current logged in user
        $products = Product::where('user_id', Auth::id())
            ->orderBy('created_at', 'desc')
            ->get();

        return view('myproduct', compact('products'));
    }

    public function show($id)
    {
        $product = Product::with('user')
            ->where('product_id', $id)
            ->where('user_id', Auth::id()) // Only show own products
            ->first();

        if (!$product) {
            return redirect()->route('myproduct')->with('error', 'Product not found or unauthorized access');
        }

        return view('detailproductekspor', compact('product'));
    }


    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_name' => 'required|string|max:255',
            'product_description' => 'required|string|max:5000',
            'category' => 'required|string|max:255',
            'price' => 'required|numeric|min:0.01|max:99999999',
            'stock_quantity' => 'required|integer|min:1|max:1000000000',
            'weight' => 'required|numeric|min:0.1',
            'country_of_origin' => ['required', 'string', \Illuminate\Validation\Rule::in(\App\Services\SeaRoute::countries())],
            'product_image' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
            'request_id' => 'nullable|integer',
        ]);

        try {
            // Only validated fields: SKU is generated and every new product waits for admin review
            $productData = Arr::except($validated, ['request_id']);
            $productData['user_id'] = Auth::id();
            $productData['status'] = 'pending';

            // Handle image upload
            if ($request->hasFile('product_image')) {
                $productData['product_image'] = Product::storeImage($request->file('product_image'), Auth::id());
            }

            // SKU akan auto-generate di Model boot method
            $product = Product::create($productData);

            // Link it to the accepted request it was made for; the importer is notified once it is approved
            if (!empty($validated['request_id'])) {
                ProductRequest::where('eksportir_user_id', Auth::id())
                    ->where('status', ProductRequest::STATUS_APPROVED)
                    ->whereNull('product_id')
                    ->whereKey($validated['request_id'])
                    ->update(['product_id' => $product->product_id]);
            }

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully!',
                'product_sku' => $product->product_sku, // Return generated SKU
                'status' => $product->status
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create product: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to create product. Please try again.'
            ], 500);
        }
    }

    public function destroy($id)
    {
        $product = $this->findOwnProduct($id);
        $product->removeFromSale();

        return response()->json([
            'success' => true,
            'message' => $product->exists
                ? 'Product archived: it is part of an order, so its record is kept.'
                : 'Product deleted successfully!'
        ]);
    }

    public function updateField(Request $request, $id)
    {
        $product = $this->findOwnProduct($id);

        // field name used by the page => [database column, rules, label]
        $fields = [
            'productName' => ['product_name', 'required|string|min:3|max:255', 'Product name'],
            'price' => ['price', 'required|numeric|min:0.01|max:99999999', 'Price'],
            'stock' => ['stock_quantity', 'required|integer|min:0|max:1000000000', 'Stock'],
            'weight' => ['weight', 'required|numeric|min:0.1|max:999999', 'Weight'],
        ];

        $request->validate(['field' => 'required|string|in:' . implode(',', array_keys($fields))]);
        [$column, $rules, $label] = $fields[$request->field];
        $data = $request->validate(['value' => $rules], [], ['value' => strtolower($label)]);

        $product->update([$column => $data['value']]);

        return response()->json([
            'success' => true,
            'message' => $label . ' updated successfully',
            'value' => $product->{$column}
        ]);
    }

    private function findOwnProduct($id): Product
    {
        $product = Product::where('user_id', Auth::id())->find($id);
        abort_if(!$product, 404, 'Product not found');

        return $product;
    }
}
