<?php
/**
 * OxPay Offsite Payment Redirect Form for Drupal Commerce.
 *
 * @copyright Copyright (c) 2026 OxWallet / OxLabs (https://oxwallet.app/oxpay)
 * @license   MIT
 */

declare(strict_types=1);

namespace Drupal\commerce_oxpay\PluginForm;

use Drupal\commerce_oxpay\OxPayClient;
use Drupal\commerce_oxpay\Plugin\Commerce\PaymentGateway\OxPayOffsiteRedirect;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_payment\PluginForm\PaymentOffsiteForm;
use Drupal\Core\Form\FormStateInterface;

class OxPayRedirectForm extends PaymentOffsiteForm
{
    public function buildConfigurationForm(array $form, FormStateInterface $form_state): array
    {
        $form = parent::buildConfigurationForm($form, $form_state);

        /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
        $payment = $this->entity;
        $order = $payment->getOrder();
        if ($order === null) {
            throw new PaymentGatewayException('Unable to load Commerce order for OxPay checkout.');
        }

        /** @var OxPayOffsiteRedirect $gatewayPlugin */
        $gatewayPlugin = $payment->getPaymentGateway()->getPlugin();
        $amount = $payment->getAmount();

        $customerName = '';
        $billingProfile = $order->getBillingProfile();
        if ($billingProfile !== null && $billingProfile->hasField('address') && !$billingProfile->get('address')->isEmpty()) {
            $address = $billingProfile->get('address')->first();
            $customerName = trim(
                (string) ($address->getGivenName() ?? '') . ' ' . (string) ($address->getFamilyName() ?? '')
            );
        }

        $storeName = $order->getStore() ? (string) $order->getStore()->getName() : 'Drupal Commerce Store';
        $orderNumber = (string) ($order->getOrderNumber() ?: $order->id());

        $payload = [
            'amount' => number_format((float) $amount->getNumber(), 2, '.', ''),
            'currency' => strtoupper((string) $amount->getCurrencyCode()),
            'orderId' => (string) $order->id(),
            'title' => sprintf('%s Order #%s', $storeName, $orderNumber),
            'custodyMode' => $gatewayPlugin->getCustodyMode(),
            'returnUrl' => (string) ($form['#return_url'] ?? ''),
            'cancelUrl' => (string) ($form['#cancel_url'] ?? ''),
            'webhookUrl' => $gatewayPlugin->getNotifyUrl()->toString(),
            'customer' => [
                'email' => (string) ($order->getEmail() ?? ''),
                'name' => $customerName,
            ],
            'metadata' => [
                'platform' => 'drupal-commerce',
                'pluginVersion' => OxPayClient::PLUGIN_VERSION,
                'orderNumber' => $orderNumber,
            ],
        ];

        try {
            $invoice = $gatewayPlugin->getClient()->createInvoice($payload);
        } catch (\Throwable $e) {
            throw new PaymentGatewayException('OxPay invoice creation failed: ' . $e->getMessage(), 0, $e);
        }

        $invoiceCode = (string) ($invoice['invoiceCode'] ?? '');
        $checkoutUrl = (string) ($invoice['checkoutUrl'] ?? '');

        $order->setData('oxpay_invoice_code', $invoiceCode);
        $order->setData('oxpay_checkout_url', $checkoutUrl);
        $order->save();

        return $this->buildRedirectForm(
            $form,
            $form_state,
            $checkoutUrl,
            [],
            self::REDIRECT_GET
        );
    }
}
