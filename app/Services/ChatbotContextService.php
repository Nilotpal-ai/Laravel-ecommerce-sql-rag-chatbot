<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Str;

class ChatbotContextService
{
    /**
     * Build the full system instruction grounded in live MySQL data.
     */
    public function buildSystemInstruction(string $userMessage, ?User $user = null): string
    {
        $productsContext = $this->getRelevantProductsContext($userMessage);
        $ordersContext   = $this->getUserOrdersContext($user);
        $storeName       = config('app.name', 'Our Store');

        return <<<PROMPT
You are the helpful shopping and order-support assistant for {$storeName}.

STRICT RULES:
1. Answer ONLY questions related to {$storeName}, its products, pricing, stock availability, shipping, or the customer's own orders.
2. If the user asks anything unrelated (general knowledge, coding, poems, weather, news, etc.), politely decline and steer them back to shopping or order tracking.
3. Use ONLY the LIVE STORE DATA provided below. Never invent products, prices, discounts, stock counts, or order statuses.
4. When mentioning an order, include its order number, payment status, total amount, and a direct markdown link to track it using the exact URL provided.
5. Keep replies concise, friendly, and easy to scan.

---
### LIVE PRODUCT DATA (Matching / Featured)
{$productsContext}

---
### CUSTOMER ORDER DATA
{$ordersContext}
PROMPT;
    }

    /**
     * Retrieve matching products via SQL keyword filtering (with a featured/in-stock fallback).
     */
    protected function getRelevantProductsContext(string $userMessage): string
    {
        $keywords = $this->extractKeywords($userMessage);

        $query = Product::query()->with('category');

        if (!empty($keywords)) {
            $query->where(function ($q) use ($keywords) {
                foreach ($keywords as $word) {
                    $q->orWhere('name', 'like', "%{$word}%")
                      ->orWhere('description', 'like', "%{$word}%")
                      ->orWhereHas('category', function ($cat) use ($word) {
                          $cat->where('name', 'like', "%{$word}%");
                      });
                }
            });
        }

        // Pull up to 8 matching products
        $products = $query->take(8)->get();

        // Fallback: if no keyword matched, show up to 6 recent/available products
        if ($products->isEmpty()) {
            $products = Product::query()
                ->with('category')
                ->latest()
                ->take(6)
                ->get();
        }

        if ($products->isEmpty()) {
            return 'No products are currently available in the database.';
        }

        return $products->map(function (Product $product) {
            $category  = $product->category?->name ?? 'General';
            $price     = number_format((float) $product->price, 2);
            $salePrice = $product->sale_price ? number_format((float) $product->sale_price, 2) : null;
            $priceText = $salePrice ? "₹{$salePrice} (Sale, regular ₹{$price})" : "₹{$price}";
            $stock     = isset($product->stock) ? $product->stock : ($product->quantity ?? 'Check product page');
            $desc      = Str::limit(strip_tags((string) $product->description), 120);

            return "- **{$product->name}** | Category: {$category} | Price: {$priceText} | Stock: {$stock} | Summary: {$desc}";
        })->implode("\n");
    }

    /**
     * Retrieve the authenticated customer's recent orders using confirmed schema columns.
     */
    protected function getUserOrdersContext(?User $user): string
    {
        if (!$user) {
            return 'Guest user (not logged in). If they ask about a personal order, ask them to log in at ' . route('login') . ' to view their order history.';
        }

        $orders = Order::query()
            ->with('items')
            ->where('user_id', $user->id)
            ->latest()
            ->take(5)
            ->get();

        if ($orders->isEmpty()) {
            return 'This logged-in customer has not placed any orders yet.';
        }

        return $orders->map(function (Order $order) {
            $trackUrl = route('customer.orders.show', $order->id);
            $total    = number_format((float) $order->total_amount, 2);
            $status   = $order->status ?? 'N/A';

            $itemsSummary = $order->items->map(function ($item) {
                $unitPrice = number_format((float) $item->unit_price, 2);
                $subtotal  = number_format((float) $item->subtotal, 2);
                return "  * {$item->product_name} (Qty: {$item->quantity} × ₹{$unitPrice} = ₹{$subtotal})";
            })->implode("\n");

            $shipping = collect([
                $order->shipping_address_line1,
                $order->shipping_address_line2,
                $order->shipping_city,
                $order->shipping_state,
                $order->shipping_postal_code,
            ])->filter()->implode(', ');

            return <<<ORDER
- Order **{$order->order_number}** (ID: {$order->id})
  Total: ₹{$total} | Payment: {$order->payment_method} ({$order->payment_status}) | Order Status: {$status}
  Shipping: {$shipping}
  Track URL: {$trackUrl}
  Items:
{$itemsSummary}
ORDER;
        })->implode("\n\n");
    }

    /**
     * Strip common stop words so SQL LIKE matches meaningful product keywords.
     *
     * @return array<int, string>
     */
    protected function extractKeywords(string $text): array
    {
        $stopWords = [
            'a', 'an', 'the', 'is', 'are', 'was', 'do', 'you', 'have', 'any',
            'in', 'on', 'at', 'to', 'for', 'of', 'with', 'about', 'me', 'my',
            'i', 'we', 'can', 'show', 'find', 'want', 'need', 'price', 'cost',
            'how', 'much', 'what', 'where', 'when', 'order', 'status', 'track',
            'stock', 'available', 'buy', 'under', 'over', 'please', 'hi', 'hello',
        ];

        $words = preg_split('/[^a-z0-9]+/i', strtolower($text)) ?: [];

        $filtered = array_filter($words, function (string $word) use ($stopWords) {
            return strlen($word) >= 3 && !in_array($word, $stopWords, true);
        });

        return array_slice(array_values(array_unique($filtered)), 0, 5);
    }
}
