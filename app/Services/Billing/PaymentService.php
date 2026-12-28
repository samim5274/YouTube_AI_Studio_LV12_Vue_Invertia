<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Exceptions\DomainException;
use App\Models\PaymentRefund;
use App\Models\PaymentTransaction;
use App\Models\SubscriptionInvoice;
use App\Models\SubscriptionPayment;
use App\Models\TenantSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Billing\Gateways\PaymentGateway;
use App\Services\Billing\Gateways\SslCommerzGateway;
use App\Services\Billing\Gateways\VerifiedPayment;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PaymentService
{
    /** @var array<string, class-string<PaymentGateway>> */
    private const GATEWAYS = ['sslcommerz' => SslCommerzGateway::class];

    public const PROFILE_FIELDS = ['name', 'phone', 'address', 'city', 'postcode', 'country'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
    ) {}

    public function gateway(string $code): PaymentGateway
    {
        return app(self::GATEWAYS[$code] ?? abort(404));
    }

    /** @return list<string> */
    public function available(): array
    {
        return array_values(array_filter(array_keys(self::GATEWAYS), fn (string $code): bool => $this->gateway($code)->isConfigured()));
    }

    public function checkout(SubscriptionInvoice $invoice, string $gatewayCode, User $payer): string
    {
        $this->assertOpen($invoice);
        $gateway = $this->gateway($gatewayCode);
        if (! $gateway->isConfigured()) {
            throw new DomainException('This payment method is not available.', 'gateway_not_configured');
        }
        $profile = TenantSetting::query()->where('key', 'billing_profile')->first()?->value;
        if (! is_array($profile) || array_filter(self::PROFILE_FIELDS, fn (string $f): bool => blank($profile[$f] ?? null)) !== []) {
            throw new DomainException('Complete your billing details before paying.', 'billing_profile_required');
        }

        // Our own record maps the reference back to the invoice; the callback cannot choose one.
        $reference = $invoice->number.'-'.Str::upper(Str::random(6));
        PaymentTransaction::query()->create([
            'invoice_id' => $invoice->id, 'gateway' => $gatewayCode, 'event_id' => 'checkout:'.$reference, 'status' => 'initiated',
        ]);

        return $gateway->checkout($invoice, $reference, [...$profile, 'email' => $payer->email]);
    }

    /** Handles a gateway notification. Replays are recorded once and never pay twice. */
    public function handleWebhook(string $gatewayCode, Request $request): string
    {
        $payment = $this->gateway($gatewayCode)->verify($request);
        $checkout = $this->context->runAsPlatform(fn () => PaymentTransaction::query()->with('tenant')
            ->where('gateway', $gatewayCode)->where('event_id', 'checkout:'.$payment->reference)->first());
        if ($checkout?->tenant === null) {
            throw new DomainException('Unknown payment reference.', 'unknown_reference');
        }

        return $this->context->run($checkout->tenant, fn (): string => $this->settle($gatewayCode, $payment, $checkout->invoice_id));
    }

    /** Customer reports a bank or mobile transfer; nothing activates until an admin confirms it. */
    public function submitManual(SubscriptionInvoice $invoice, string $transferReference): PaymentTransaction
    {
        $this->assertOpen($invoice);

        return PaymentTransaction::query()->firstOrCreate(
            ['gateway' => 'manual', 'event_id' => 'manual:'.$invoice->id.':'.Str::upper(trim($transferReference))],
            ['invoice_id' => $invoice->id, 'status' => 'pending_review', 'payload' => ['reference' => trim($transferReference)]],
        );
    }

    /** Admin decision on a manual transfer or a payment held for review. */
    public function review(PaymentTransaction $transaction, bool $approve): void
    {
        if ($transaction->status !== 'pending_review') {
            throw new DomainException('This payment has already been reviewed.', 'already_reviewed');
        }
        DB::transaction(function () use ($transaction, $approve): void {
            $invoice = SubscriptionInvoice::query()->whereKey($transaction->invoice_id)->lockForUpdate()->firstOrFail();
            $locked = PaymentTransaction::query()->whereKey($transaction->id)->where('status', 'pending_review')->lockForUpdate()->firstOrFail();
            if ($approve) {
                $this->assertOpen($invoice);
                $reference = $locked->payload['bank_tran_id'] ?? $locked->payload['reference'] ?? $locked->event_id;
                $this->pay($invoice, $locked->gateway, (string) $reference);
            }
            $locked->update(['status' => $approve ? 'processed' : 'rejected', 'processed_at' => now()]);
            $this->audit->record($approve ? 'payment.approved' : 'payment.rejected', 'payment_transaction', $locked->id, ['invoice' => $invoice->number], 'admin');
        });
    }

    /** Records money already returned through the gateway panel or bank. It does not move money itself. */
    public function recordRefund(SubscriptionPayment $payment, int $amountMinor, string $reason, ?string $reference, User $admin): PaymentRefund
    {
        return DB::transaction(function () use ($payment, $amountMinor, $reason, $reference, $admin): PaymentRefund {
            $locked = SubscriptionPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($amountMinor < 1 || $locked->refunded_minor + $amountMinor > $locked->amount_minor) {
                throw new DomainException('The refund is larger than what is left of this payment.', 'refund_too_large');
            }
            $locked->update(['refunded_minor' => $locked->refunded_minor + $amountMinor]);
            $refund = $locked->refunds()->create(['amount_minor' => $amountMinor, 'reason' => $reason, 'gateway_reference' => $reference, 'recorded_by' => $admin->id]);
            if ($locked->refunded_minor === $locked->amount_minor) {
                $locked->update(['status' => 'refunded']);
                SubscriptionInvoice::query()->whereKey($locked->invoice_id)->update(['status' => 'refunded']);
            }
            $this->audit->record('payment.refund_recorded', 'payment', $locked->id, ['amount_minor' => $amountMinor, 'reason' => $reason], 'admin');

            return $refund;
        });
    }

    private function settle(string $gateway, VerifiedPayment $payment, string $invoiceId): string
    {
        return DB::transaction(function () use ($gateway, $payment, $invoiceId): string {
            // The invoice lock serialises concurrent deliveries for the same payment.
            $invoice = SubscriptionInvoice::query()->whereKey($invoiceId)->lockForUpdate()->firstOrFail();
            $seen = PaymentTransaction::query()->where('gateway', $gateway)->where('event_id', $payment->eventId)->first();
            if ($seen !== null) {
                return 'duplicate';
            }

            [$status, $reason] = match (true) {
                ! $payment->paid => ['failed', $payment->failureReason],
                $payment->currency !== $invoice->currency || $payment->amountMinor !== $invoice->amount_minor => ['mismatch', 'Amount or currency does not match the invoice.'],
                $invoice->status !== 'open' => ['needs_refund', 'The invoice was already '.$invoice->status.'.'],
                $payment->needsReview => ['pending_review', 'Flagged by the gateway.'],
                default => ['processed', null],
            };
            PaymentTransaction::query()->create([
                'invoice_id' => $invoice->id, 'gateway' => $gateway, 'event_id' => $payment->eventId, 'status' => $status,
                'failure_reason' => $reason, 'payload' => $payment->payload, 'processed_at' => now(),
            ]);
            if ($status === 'processed') {
                $this->pay($invoice, $gateway, $payment->gatewayReference);
            }
            $this->audit->record('payment.'.$status, 'invoice', $invoice->id, ['number' => $invoice->number, 'gateway' => $gateway], 'webhook');

            return $status;
        });
    }

    private function pay(SubscriptionInvoice $invoice, string $gateway, string $reference): void
    {
        SubscriptionPayment::query()->create([
            'invoice_id' => $invoice->id, 'gateway' => $gateway, 'gateway_reference' => $reference, 'currency' => $invoice->currency,
            'amount_minor' => $invoice->amount_minor, 'status' => 'paid', 'paid_at' => now(),
        ]);
        $invoice->update(['status' => 'paid', 'paid_at' => now()]);
        $this->subscriptions->applyPaidInvoice($invoice);
    }

    private function assertOpen(SubscriptionInvoice $invoice): void
    {
        if ($invoice->status !== 'open') {
            throw new DomainException('This invoice is not open for payment.', 'invoice_closed');
        }
    }
}
