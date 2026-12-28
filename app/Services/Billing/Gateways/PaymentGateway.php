<?php

declare(strict_types=1);

namespace App\Services\Billing\Gateways;

use App\Models\SubscriptionInvoice;
use Illuminate\Http\Request;

interface PaymentGateway
{
    public function code(): string;

    public function isConfigured(): bool;

    /**
     * Starts a payment and returns the hosted page URL.
     *
     * @param  array<string, string>  $customer
     */
    public function checkout(SubscriptionInvoice $invoice, string $reference, array $customer): string;

    /** Confirms a notification with the gateway itself; the request body alone is never proof. */
    public function verify(Request $request): VerifiedPayment;
}
