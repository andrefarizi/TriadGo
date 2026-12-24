<?php


namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\CheckoutOrder;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

class ImportirController extends Controller
{
    public function homeimportir()
    {
        // Get top 6 approved products for carousel
        $topProducts = Product::with('user')
                             ->where('status', 'approved')
                             ->orderBy('created_at', 'desc')
                             ->limit(6)
                             ->get();

        return view('importir', compact('topProducts'));
    }

    public function catalog(Request $request)
    {
        // Start query for approved products with user info
        $query = Product::with('user')->where('status', 'approved');

        // Apply search filter if provided
        if ($request->filled('search')) {
            $searchTerm = $request->search;
            $query->where(function($q) use ($searchTerm) {
                $q->where('product_name', 'LIKE', '%' . $searchTerm . '%')
                  ->orWhere('product_description', 'LIKE', '%' . $searchTerm . '%')
                  ->orWhere('category', 'LIKE', '%' . $searchTerm . '%')
                  ->orWhere('country_of_origin', 'LIKE', '%' . $searchTerm . '%');
            });
        }

        // Apply country filter if provided
        if ($request->filled('country')) {
            $query->whereHas('user', function($q) use ($request) {
                $q->where('country', $request->country);
            });
        }

        $products = $query->orderByDesc('created_at')->orderByDesc('product_id')->paginate(12)->withQueryString();

        // Only countries that really have products, so no choice leads to an empty page
        $countries = User::whereHas('products', fn ($q) => $q->where('status', 'approved'))
            ->distinct()->orderBy('country')->pluck('country');

        return view('catalog', compact('products', 'countries'));
    }

    public function formimportir()
    {
        return view('formImportir');
    }

    public function detail($id)
    {
        $product = Product::with('user', 'comments.user')
            ->where('status', 'approved')
            ->findOrFail($id);

        $hasReviewed = $product->comments->contains('user_id', Auth::id());
        $canReview = !$hasReviewed && CheckoutOrder::hasPurchased(Auth::id(), $product->product_id);

        return view('detailproductimportir', compact('product', 'canReview', 'hasReviewed'));
    }
}
