<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\CommentController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\EksportirController;
use App\Http\Controllers\EksportirTransactionController;
use App\Http\Controllers\ImportirController;
use App\Http\Controllers\OtherProfileController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\TransactionController;
use App\Models\CheckoutOrder;
use App\Models\Comment;
use App\Models\Product;
use App\Services\CheckoutService;
use App\Services\SeaRoute;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Screens of the mobile app that are Blade pages on the website. Each action runs the website's own
 * controller and returns the data of that page as JSON, so both always follow the same rules.
 */
class MobileController extends Controller
{
    // ---- Everyone ----

    public function welcome(PageController $web)
    {
        return response()->json([
            'testimonials' => $this->data($web->home())['testimonials']
                ->map(fn ($t) => ['name' => $t->name, 'message' => $t->message])->values(),
            'countries' => SeaRoute::dialCodes(),
        ]);
    }

    public function profile(OtherProfileController $web, $userId)
    {
        abort_if((int) $userId === Auth::id(), 404);
        $data = $this->data($web->show($userId));

        return response()->json([
            'user' => Present::me($data['user']), // the website shows the contact details here too
            'products' => $data['products']->map(Present::product(...))->values(),
        ]);
    }

    // ---- Importer ----

    public function importerHome(ImportirController $web)
    {
        $data = $this->data($web->homeimportir());

        return response()->json([
            'products' => $data['topProducts']->map(Present::product(...))->values(),
        ]);
    }

    public function catalog(Request $request, ImportirController $web)
    {
        $data = $this->data($web->catalog($request));

        return response()->json(Present::page($data['products'], Present::product(...))
            + ['countries' => $data['countries']->values()]);
    }

    public function product(ImportirController $web, $id)
    {
        $data = $this->data($web->detail($id));

        return response()->json([
            'product' => Present::product($data['product']),
            'comments' => $data['product']->comments->map(Present::comment(...))->values(),
            'can_review' => $data['canReview'],
            'has_reviewed' => $data['hasReviewed'],
            'shipping_cost' => CheckoutService::SHIPPING_COST,
        ]);
    }

    public function orders(Request $request, TransactionController $web)
    {
        $data = $this->data($web->index($request));

        return response()->json(Present::page($data['orders'], fn ($order) => Present::order($order))
            + ['counts' => $data['statusCounts']]);
    }

    public function order(TransactionController $web, $orderId)
    {
        $order = $this->data(app()->call([$web, 'show'], ['orderId' => $orderId]))['order'];

        return response()->json([
            'order' => Present::order($order, detail: true),
            'pay_url' => $order->paymentUrl(),
        ]);
    }

    public function importerRequests(RequestController $web)
    {
        return response()->json($this->requests($this->data($web->importirRequestForm()), [
            'pending' => 'pendingRequests', 'approved' => 'approvedRequests', 'rejected' => 'rejectedRequests',
        ]));
    }

    // ---- Exporter ----

    public function exporterHome(EksportirController $web)
    {
        $data = $this->data($web->homeeksportir());

        return response()->json([
            'total_products' => $data['totalProducts'],
            'total_reviews' => $data['totalComments'],
            'average_rating' => round((float) $data['averageRating'], 1),
            'reviews' => $this->comments($data['recentComments']),
        ]);
    }

    public function exporterProducts(ProductController $web)
    {
        return response()->json([
            'products' => $this->data($web->myProducts())['products']->map(Present::product(...))->values(),
        ]);
    }

    public function exporterProduct($id)
    {
        $product = Product::where('user_id', Auth::id())->findOrFail($id);

        return response()->json([
            'product' => Present::product($product),
            'comments' => $product->comments()->with('user')->get()->map(Present::comment(...)),
        ]);
    }

    public function exporterReviews(CommentController $web)
    {
        return response()->json(['reviews' => $this->comments($this->data($web->response())['comments'])]);
    }

    public function exporterOrders(Request $request, EksportirTransactionController $web)
    {
        $data = $this->data($web->index($request));

        return response()->json(Present::page(
            $data['orders'],
            fn ($order) => Present::order($order, $order->itemsSoldBy(Auth::user()))
        ) + ['payment_counts' => $data['paymentStatusCounts'], 'shipping_counts' => $data['shippingStatusCounts']]);
    }

    public function exporterOrder(EksportirTransactionController $web, $orderId)
    {
        $data = $this->data($web->show($orderId));

        return response()->json(['order' => Present::order($data['order'], $data['eksportirItems'], true)]);
    }

    public function exporterRequests(RequestController $web)
    {
        $data = $this->data($web->eksportirRequestList());

        return response()->json([
            'open' => $data['pendingRequests']->map(Present::request(...))->values(),
            'mine' => $data['myRequests']->map(Present::acceptedRequest(...))->values(),
        ]);
    }

    // ---- Helpers ----

    private function data($response): array
    {
        abort_unless($response instanceof View, 404);

        return $response->getData();
    }

    private function requests(array $data, array $keys): array
    {
        return array_map(fn ($key) => $data[$key]->map(Present::request(...))->values(), $keys);
    }

    /** The website joins these by hand, so load the models again with their relations */
    private function comments($rows)
    {
        return Comment::with(['user', 'product'])->whereIn('comment_id', $rows->pluck('comment_id'))
            ->latest()->get()->map(Present::comment(...));
    }
}
