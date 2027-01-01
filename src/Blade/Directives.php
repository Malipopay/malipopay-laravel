<?php

namespace Malipopay\Laravel\Blade;

use Malipopay\Laravel\Checkout\Order;

class Directives
{
    /**
     * Render a checkout button. Usage:
     *
     *   @malipopayCheckout(['amount' => 10000, 'phone' => '255712345678', 'description' => 'Order', 'reference' => 'ORDER-1'])
     *
     * The amount is fixed here, on the server. The page only carries it encrypted.
     */
    public static function checkoutButton(array $params = []): string
    {
        $order = htmlspecialchars(Order::seal($params), ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($params['label'] ?? 'Pay '.(int) $params['amount'].' '.($params['currency'] ?? 'TZS'), ENT_QUOTES, 'UTF-8');
        $endpoint = htmlspecialchars(route('malipopay.checkout'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<button type="button" class="malipopay-checkout-btn" data-order="{$order}" data-endpoint="{$endpoint}" style="background:#A80754;color:white;border:none;border-radius:8px;padding:12px 24px;font-size:16px;font-weight:600;cursor:pointer;">
  {$label}
</button>
<script>
(function() {
  // This script is printed with every button, and must listen only once.
  if (window.malipopayCheckout) return;
  window.malipopayCheckout = true;
  document.addEventListener('click', async function(event) {
    const btn = event.target.closest('.malipopay-checkout-btn');
    if (!btn || btn.disabled) return;
    btn.disabled = true;
    btn.textContent = 'Processing...';
    try {
      const res = await fetch(btn.dataset.endpoint, {
        method: 'POST',
        headers: {'Content-Type': 'application/json', 'Accept': 'application/json'},
        body: JSON.stringify({order: btn.dataset.order}),
      });
      const data = await res.json();
      btn.textContent = data.link ? 'Continue to payment' : data.message || 'Check your phone for the payment prompt.';
      if (data.link && !window.open(data.link, '_blank', 'width=480,height=720')) window.location.href = data.link;
      // Clicking again opens the same payment, or tries again when none was made.
      btn.disabled = !data.link && res.status !== 502;
    } catch (error) {
      btn.textContent = 'Check your phone for the payment prompt.';
    }
  });
})();
</script>
HTML;
    }

    /**
     * Format an amount for display. Usage:
     *
     *   @malipopayAmount(10000)           => TZS 10,000
     *   @malipopayAmount(10000, 'USD')    => USD 10,000
     */
    public static function formatAmount(int $amount, string $currency = 'TZS'): string
    {
        return sprintf('%s %s', $currency, number_format($amount));
    }
}
