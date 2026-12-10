<?php
/**
 * OxPay Offsite Redirect Payment Gateway Plugin for Drupal Commerce.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace Drupal\commerce_oxpay\Plugin\Commerce\PaymentGateway;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_oxpay\OxPayClient;
use Drupal\commerce_payment\Entity\PaymentInterface;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_payment\Plugin\Commerce\PaymentGateway\OffsitePaymentGatewayBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Provides the OxPay Off-site Crypto Redirect payment gateway.
 *
 * @CommercePaymentGateway(
 *   id = "oxpay_offsite_redirect",
 *   label = @Translation("OxPay Crypto Payment Gateway (OxWallet)"),
 *   display_label = @Translation("Pay with Crypto (USDT, TON, USDC, SOL, BTC)"),
 *   forms = {
 *     "offsite-payment" = "Drupal\commerce_oxpay\PluginForm\OxPayRedirectForm",
 *   },
 *   payment_method_types = {"credit_card"},
 *   requires_billing_information = FALSE,
 * )
 */
class OxPayOffsiteRedirect extends OffsitePaymentGatewayBase
{
    public function defaultConfiguration(): array
    {
        return [
            'api_url' => OxPayClient::DEFAULT_API_URL,
            'api_key' => '',
            'webhook_secret' => '',
            'custody_mode' => '',
        ] + parent::defaultConfiguration();
    }

    public function buildConfigurationForm(array $form, FormStateInterface $form_state): array
    {
        $form = parent::buildConfigurationForm($form, $form_state);

        $form['api_url'] = [
            '#type' => 'textfield',
            '#title' => $this->t('OxPay API Base URL'),
            '#default_value' => $this->configuration['api_url'] ?: OxPayClient::DEFAULT_API_URL,
            '#description' => $this->t('Default: https://oxwallet.app'),
            '#required' => true,
        ];

        $form['api_key'] = [
            '#type' => 'textfield',
            '#title' => $this->t('OxPay API Key (X-OxPay-Key)'),
            '#default_value' => $this->configuration['api_key'],
            '#description' => $this->t('Paste your Live (oxp_live_...) or Sandbox (oxp_test_...) API key from https://oxwallet.app/#oxpay'),
            '#required' => true,
        ];

        $form['webhook_secret'] = [
            '#type' => 'textfield',
            '#title' => $this->t('Webhook Secret (HMAC-SHA256)'),
            '#default_value' => $this->configuration['webhook_secret'],
            '#description' => $this->t('Set your OxPay Webhook URL to the Drupal Commerce notify endpoint: /payment/notify/{payment_gateway_id}'),
            '#required' => false,
        ];

        $form['custody_mode'] = [
            '#type' => 'select',
            '#title' => $this->t('Custody Mode'),
            '#default_value' => $this->configuration['custody_mode'],
            '#options' => [
                '' => $this->t('Use Store Default'),
                'non_custodial' => $this->t('Non-Custodial (Direct to Merchant Wallet)'),
                'custodial' => $this->t('Custodial (OxPay Merchant Vault)'),
            ],
        ];

        return $form;
    }

    public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void
    {
        parent::submitConfigurationForm($form, $form_state);
        if (!$form_state->getErrors()) {
            $values = $form_state->getValue($form['#parents']);
            $this->configuration['api_url'] = trim((string) ($values['api_url'] ?? OxPayClient::DEFAULT_API_URL));
            $this->configuration['api_key'] = trim((string) ($values['api_key'] ?? ''));
            $this->configuration['webhook_secret'] = trim((string) ($values['webhook_secret'] ?? ''));
            $mode = trim((string) ($values['custody_mode'] ?? ''));
            $this->configuration['custody_mode'] = in_array($mode, ['', 'non_custodial', 'custodial'], true) ? $mode : '';
        }
    }

    public function getClient(): OxPayClient
    {
        return new OxPayClient(
            (string) ($this->configuration['api_url'] ?? OxPayClient::DEFAULT_API_URL),
            (string) ($this->configuration['api_key'] ?? ''),
            (string) ($this->configuration['webhook_secret'] ?? '')
        );
    }

    public function getCustodyMode(): string
    {
        $mode = trim((string) ($this->configuration['custody_mode'] ?? ''));
        return in_array($mode, ['', 'non_custodial', 'custodial'], true) ? $mode : '';
    }

    public function onReturn(OrderInterface $order, Request $request): void
    {
        $invoiceCode = (string) $order->getData('oxpay_invoice_code', '');
        if ($invoiceCode === '') {
            return;
        }

        try {
            $invoice = $this->getClient()->getInvoice($invoiceCode);
        } catch (\Throwable $e) {
            throw new PaymentGatewayException('Unable to verify OxPay invoice status: ' . $e->getMessage(), 0, $e);
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));
        $txHash = (string) ($invoice['txHash'] ?? '');

        if ($status === 'EXPIRED' || $status === 'FAILED') {
            throw new PaymentGatewayException('OxPay crypto invoice ' . $status . '. Please try again.');
        }

        if ($status === 'PAID' || $status === 'OVERPAID') {
            $this->upsertPayment($order, 'completed', $invoiceCode, $txHash, $status);
        } elseif ($status === 'PARTIALLY_PAID') {
            $this->upsertPayment($order, 'authorization', $invoiceCode, $txHash, $status);
        }
    }

    public function onNotify(Request $request): ?Response
    {
        $rawBody = (string) $request->getContent();
        $headerEvent = trim((string) $request->headers->get('X-OxPay-Event', ''));
        $timestamp = trim((string) $request->headers->get('X-OxPay-Timestamp', ''));
        $signature = trim((string) $request->headers->get('X-OxPay-Signature', ''));

        $client = $this->getClient();
        if (!$client->verifyWebhookSignature($rawBody, $timestamp, $signature)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid HMAC signature'], 401);
        }

        $data = json_decode($rawBody, true);
        if (!is_array($data)) {
            return new JsonResponse(['ok' => false, 'error' => 'Invalid JSON payload'], 400);
        }

        $event = (string) ($data['event'] ?? $headerEvent);
        if ($event === 'webhook.test') {
            return new JsonResponse([
                'ok' => true,
                'message' => 'OxPay Drupal Commerce webhook verified',
            ], 200);
        }

        $invoice = isset($data['invoice']) && is_array($data['invoice']) ? $data['invoice'] : [];
        $orderId = (string) ($invoice['externalOrderId'] ?? $invoice['orderId'] ?? '');
        if ($orderId === '') {
            return new JsonResponse(['ok' => false, 'error' => 'Missing orderId in webhook payload'], 400);
        }

        $orderStorage = $this->entityTypeManager->getStorage('commerce_order');
        /** @var OrderInterface|null $order */
        $order = $orderStorage->load($orderId);
        if ($order === null) {
            return new JsonResponse(['ok' => false, 'error' => 'Order not found'], 404);
        }

        $status = strtoupper((string) ($invoice['status'] ?? ''));
        $invoiceCode = (string) ($invoice['invoiceCode'] ?? '');
        $txHash = (string) ($invoice['txHash'] ?? '');

        $order->setData('oxpay_invoice_code', $invoiceCode);
        $order->setData('oxpay_status', $status);
        if ($txHash !== '') {
            $order->setData('oxpay_tx_hash', $txHash);
        }

        if ($status === 'PAID' || $status === 'OVERPAID') {
            $this->upsertPayment($order, 'completed', $invoiceCode, $txHash, $status);
            $order->save();
        } elseif ($status === 'PARTIALLY_PAID') {
            $this->upsertPayment($order, 'authorization', $invoiceCode, $txHash, $status);
            $order->setData('oxpay_partial_note', sprintf(
                'OxPay partial payment received (%s %s). TxHash: %s',
                (string) ($invoice['receivedCrypto'] ?? ''),
                (string) ($invoice['symbol'] ?? ''),
                $txHash !== '' ? $txHash : 'N/A'
            ));
            $order->save();
        } elseif ($status === 'EXPIRED' || $status === 'FAILED') {
            $stateId = $order->getState()->getId();
            if (in_array($stateId, ['draft', 'pending'], true)) {
                $transitions = $order->getState()->getTransitions();
                if (isset($transitions['cancel'])) {
                    $order->getState()->applyTransition($transitions['cancel']);
                }
            }
            $order->save();
        }

        return new JsonResponse([
            'ok' => true,
            'orderId' => $orderId,
            'status' => $status,
        ], 200);
    }

    private function upsertPayment(
        OrderInterface $order,
        string $state,
        string $invoiceCode,
        string $txHash,
        string $remoteState
    ): void {
        $paymentStorage = $this->entityTypeManager->getStorage('commerce_payment');
        $remoteId = $txHash !== '' ? $txHash : $invoiceCode;

        $existing = $paymentStorage->loadByProperties([
            'order_id' => $order->id(),
            'payment_gateway' => $this->parentEntity->id(),
        ]);

        /** @var PaymentInterface|null $payment */
        $payment = !empty($existing) ? reset($existing) : null;
        if ($payment !== null) {
            if ($payment->getState()->getId() === 'completed') {
                return;
            }
            $payment->setState($state);
            if ($remoteId !== '') {
                $payment->setRemoteId($remoteId);
            }
            $payment->setRemoteState($remoteState);
            $payment->save();
            return;
        }

        /** @var PaymentInterface $payment */
        $payment = $paymentStorage->create([
            'state' => $state,
            'amount' => $order->getTotalPrice(),
            'payment_gateway' => $this->parentEntity->id(),
            'order_id' => $order->id(),
            'remote_id' => $remoteId,
            'remote_state' => $remoteState,
        ]);
        $payment->save();
    }
}
