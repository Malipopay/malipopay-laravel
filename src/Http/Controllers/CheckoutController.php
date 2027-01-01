<?php

namespace Malipopay\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Malipopay\Exceptions\MalipopayException;
use Malipopay\Laravel\Checkout\Order;
use Malipopay\Laravel\MalipopayManager;

/**
 * Receives the click on @malipopayCheckout. What to pay comes from the order
 * that the server itself encrypted into the page, never from the browser.
 */
class CheckoutController extends Controller
{
    public function __invoke(Request $request, MalipopayManager $malipopay): JsonResponse
    {
        $order = $request->has('amount') ? null : Order::open($request->input('order'));
        if (! $order) {
            return response()->json(['message' => 'This payment is no longer valid. Reload the page and try again.'], 422);
        }

        // Each payment puts a prompt on the customer's phone, so one button makes one.
        $key = 'malipopay:checkout:'.$order['id'];
        if (! Cache::add($key, [], Order::LIFETIME)) {
            return $this->answer(Cache::get($key) ?: []);
        }

        try {
            $payment = $malipopay->createPaymentLink($order['payment']);
        } catch (\Throwable $e) {
            Log::error('Malipopay checkout failed', ['error' => $e->getMessage(), 'reference' => $order['payment']['reference']]);

            if ($e instanceof MalipopayException && $this->wasRefused($e)) {
                Cache::forget($key);

                return response()->json(['message' => 'The payment could not be started. Please try again.'], 502);
            }

            return $this->answer([]);
        }

        $made = ['reference' => $payment->reference, 'link' => $payment->link];
        Cache::put($key, $made, Order::LIFETIME);

        return $this->answer($made);
    }

    /**
     * Only these say that nothing was made. After every other answer, or none,
     * the payment may exist: a 409 can mean just that.
     */
    private function wasRefused(MalipopayException $e): bool
    {
        return in_array($e->getStatusCode(), [400, 401, 403, 404, 422, 429], true);
    }

    private function answer(array $made): JsonResponse
    {
        return $made
            ? response()->json($made)
            : response()->json(['message' => 'Check your phone for the payment prompt.'], 202);
    }
}
