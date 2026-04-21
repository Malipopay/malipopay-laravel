<?php

namespace Malipopay\Laravel\Blade;

class Directives
{
    /**
     * Render a checkout button. Usage:
     *
     *   @malipopayCheckout(['amount' => 10000, 'phone' => '255712345678', 'description' => 'Order'])
     */
    public static function checkoutButton(array $params = []): string
    {
        $amount = (int) ($params['amount'] ?? 0);
        $currency = $params['currency'] ?? 'TZS';
        $phone = htmlspecialchars($params['phone'] ?? '', ENT_QUOTES, 'UTF-8');
        $description = htmlspecialchars($params['description'] ?? 'Payment', ENT_QUOTES, 'UTF-8');
        $label = htmlspecialchars($params['label'] ?? "Pay {$amount} {$currency}", ENT_QUOTES, 'UTF-8');
        $endpoint = htmlspecialchars($params['endpoint'] ?? route('malipopay.webhook', [], false) !== null ? '/api/payments' : '/api/payments', ENT_QUOTES, 'UTF-8');

        return <<<HTML
<button type="button" class="malipopay-checkout-btn" data-amount="{$amount}" data-phone="{$phone}" data-description="{$description}" data-endpoint="/api/payments" style="background:#A80754;color:white;border:none;border-radius:8px;padding:12px 24px;font-size:16px;font-weight:600;cursor:pointer;">
  {$label}
</button>
<script>
(function() {
  document.querySelectorAll('.malipopay-checkout-btn').forEach(function(btn) {
    btn.addEventListener('click', async function() {
      const amount = parseInt(btn.dataset.amount, 10);
      const phoneNumber = btn.dataset.phone;
      const description = btn.dataset.description;
      const endpoint = btn.dataset.endpoint;
      btn.disabled = true;
      btn.textContent = 'Processing...';
      try {
        const res = await fetch(endpoint, {
          method: 'POST',
          headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || ''},
          body: JSON.stringify({amount, phoneNumber, description}),
        });
        const data = await res.json();
        if (data.link) window.open(data.link, '_blank', 'width=480,height=720');
      } finally {
        btn.disabled = false;
      }
    });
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
