<?php

declare(strict_types=1);

namespace App\Services\Billing\Gateways;

use App\Exceptions\DomainException;
use App\Models\SubscriptionInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * SSLCommerz hosted checkout. Endpoints, fields and success states follow the
 * official sslcommerz/SSLCommerz-Laravel source. That source documents no refund
 * call, so refunds are made in the merchant panel and recorded by an admin.
 */
final class SslCommerzGateway implements PaymentGateway
{
    public function code(): string
    {
        return 'sslcommerz';
    }

    public function isConfigured(): bool
    {
        return filled(config('services.sslcommerz.store_id')) && filled(config('services.sslcommerz.store_password'));
    }

    public function checkout(SubscriptionInvoice $invoice, string $reference, array $customer): string
    {
        $response = Http::asForm()->timeout(30)->post($this->url('/gwprocess/v4/api.php'), [
            ...$this->credentials(),
            'total_amount' => number_format($invoice->amount_minor / 100, 2, '.', ''),
            'currency' => $invoice->currency,
            'tran_id' => $reference,
            'success_url' => route('billing.return', ['gateway' => $this->code(), 'result' => 'success']),
            'fail_url' => route('billing.return', ['gateway' => $this->code(), 'result' => 'failed']),
            'cancel_url' => route('billing.return', ['gateway' => $this->code(), 'result' => 'cancelled']),
            'ipn_url' => route('billing.webhook', ['gateway' => $this->code()]),
            'cus_name' => $customer['name'], 'cus_email' => $customer['email'], 'cus_phone' => $customer['phone'],
            'cus_add1' => $customer['address'], 'cus_city' => $customer['city'], 'cus_postcode' => $customer['postcode'], 'cus_country' => $customer['country'],
            'shipping_method' => 'NO', 'num_of_item' => 1,
            'product_name' => 'Subscription '.$invoice->number, 'product_category' => 'software', 'product_profile' => 'non-physical-goods',
        ]);

        $url = $response->successful() ? $response->json('GatewayPageURL') : null;
        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            report(new RuntimeException('SSLCommerz session failed: '.($response->json('failedreason') ?? 'HTTP '.$response->status())));
            throw new DomainException('The payment page could not be opened. Please try again shortly.', 'gateway_unavailable');
        }

        return $url;
    }

    public function verify(Request $request): VerifiedPayment
    {
        $reference = (string) $request->input('tran_id');
        $valId = (string) $request->input('val_id');
        if (! $this->signatureMatches($request)) {
            throw new DomainException('The payment signature is invalid.', 'invalid_signature');
        }

        $status = (string) $request->input('status');
        if ($valId === '' || ! in_array($status, ['VALID', 'VALIDATED'], true)) {
            return new VerifiedPayment($reference.':'.($status ?: 'UNKNOWN'), $reference, false, '', 0, '', failureReason: $status ?: 'UNKNOWN');
        }

        $response = Http::timeout(30)->get($this->url('/validator/api/validationserverAPI.php'), [
            'val_id' => $valId, ...$this->credentials(), 'v' => 1, 'format' => 'json',
        ])->throw();
        $data = (array) $response->json();
        $bdt = ($data['currency_type'] ?? 'BDT') === 'BDT';

        return new VerifiedPayment(
            eventId: $valId,
            reference: (string) ($data['tran_id'] ?? ''),
            paid: in_array($data['status'] ?? '', ['VALID', 'VALIDATED'], true),
            gatewayReference: (string) ($data['bank_tran_id'] ?? $valId),
            amountMinor: $this->minor((string) ($bdt ? ($data['amount'] ?? '') : ($data['currency_amount'] ?? ''))),
            currency: (string) ($data['currency_type'] ?? 'BDT'),
            // Not described in the SDK; when the gateway flags a risk, a person decides.
            needsReview: (string) ($data['risk_level'] ?? '0') === '1',
            failureReason: isset($data['status']) ? (string) $data['status'] : null,
            payload: array_intersect_key($data, array_flip(['status', 'tran_date', 'tran_id', 'val_id', 'amount', 'store_amount', 'currency_type', 'currency_amount', 'bank_tran_id', 'card_type', 'card_brand', 'risk_level'])),
        );
    }

    private function signatureMatches(Request $request): bool
    {
        $signature = $request->input('verify_sign');
        $keys = $request->input('verify_key');
        if (! is_string($signature) || ! is_string($keys)) {
            return false;
        }

        $fields = ['store_passwd' => md5((string) config('services.sslcommerz.store_password'))];
        foreach (explode(',', $keys) as $key) {
            $value = $request->request->get($key);
            $fields[$key] = is_scalar($value) ? (string) $value : '';
        }
        ksort($fields);
        $plain = implode('&', array_map(fn (string $k, string $v): string => $k.'='.$v, array_keys($fields), $fields));

        return hash_equals(md5($plain), $signature);
    }

    private function minor(string $amount): int
    {
        return preg_match('/^\d+(\.\d+)?$/', $amount) === 1 ? (int) bcmul($amount, '100', 0) : 0;
    }

    /** @return array{store_id: string, store_passwd: string} */
    private function credentials(): array
    {
        return ['store_id' => (string) config('services.sslcommerz.store_id'), 'store_passwd' => (string) config('services.sslcommerz.store_password')];
    }

    private function url(string $path): string
    {
        return (config('services.sslcommerz.sandbox') ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com').$path;
    }
}
