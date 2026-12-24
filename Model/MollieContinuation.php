<?php
declare(strict_types=1);

namespace KramKit\CheckoutMollie\Model;

use Exception;
use KramKit\Checkout\Api\PaymentContinuationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Mollie\Payment\Api\Webapi\PaymentTokenRequestInterface;
use Mollie\Payment\Config;

class MollieContinuation implements PaymentContinuationInterface
{
    private const CREDIT_CARD = 'mollie_methods_creditcard';
    private const KBC = 'mollie_methods_kbc';

    private ?array $labels = null;

    public function __construct(
        private readonly Manager $modules,
        private readonly Config $config,
        private readonly PaymentTokenRequestInterface $tokens,
        private readonly QuoteIdToMaskedQuoteIdInterface $quoteMasks
    ) {
    }

    public function labels(): array
    {
        return $this->labels ??= [
            'mollie_methods_bancomatpay' => (string)__('Mollie BANCOMAT Pay'),
            'mollie_methods_bancontact' => (string)__('Mollie Bancontact'),
            'mollie_methods_banktransfer' => (string)__('Mollie Bank Transfer'),
            'mollie_methods_belfius' => (string)__('Mollie Belfius'),
            'mollie_methods_blik' => (string)__('Mollie BLIK'),
            self::CREDIT_CARD => (string)__('Mollie Credit Cards'),
            'mollie_methods_eps' => (string)__('Mollie EPS'),
            'mollie_methods_ideal' => (string)__('Mollie iDEAL | Wero'),
            self::KBC => (string)__('Mollie KBC/CBC'),
            'mollie_methods_mbway' => (string)__('Mollie MB Way'),
            'mollie_methods_multibanco' => (string)__('Mollie Multibanco'),
            'mollie_methods_mybank' => (string)__('Mollie MyBank'),
            'mollie_methods_paybybank' => (string)__('Mollie Pay by Bank'),
            'mollie_methods_paypal' => (string)__('Mollie PayPal'),
            'mollie_methods_paysafecard' => (string)__('Mollie paysafecard'),
            'mollie_methods_przelewy24' => (string)__('Mollie Przelewy24'),
            'mollie_methods_satispay' => (string)__('Mollie Satispay'),
            'mollie_methods_swish' => (string)__('Mollie Swish'),
            'mollie_methods_twint' => (string)__('Mollie TWINT'),
            'mollie_methods_wero' => (string)__('Mollie Wero'),
        ];
    }

    public function available(string $code, int $storeId): bool
    {
        return isset($this->labels()[$code])
            && $this->modules->isEnabled(Config::EXTENSION_CODE)
            && $this->config->isModuleEnabled($storeId)
            && $this->config->isMethodActive($code, $storeId)
            && ($code !== self::CREDIT_CARD || !$this->config->creditcardUseComponents($storeId))
            && ($code !== self::KBC || $this->config->getIssuerListType($code, $storeId) === 'none')
            && trim($this->config->getApiKey($storeId)) !== '';
    }

    public function prepare(Quote $quote, string $code): array
    {
        $quoteId = (int)$quote->getId();
        if ($quoteId <= 0 || !$quote->getIsActive() || !$this->available($code, (int)$quote->getStoreId())) {
            throw new LocalizedException(__('This payment method is no longer available.'));
        }

        try {
            if ($quote->getCustomerIsGuest() || !(int)$quote->getCustomerId()) {
                $maskedId = $this->quoteMasks->execute($quoteId);
                $token = $maskedId === '' ? '' : $this->tokens->generateForGuest($maskedId);
            } else {
                $token = $this->tokens->generateForCustomer((string)$quoteId);
            }
        } catch (Exception) {
            throw new LocalizedException(__('We could not start your Mollie payment. Please try again.'));
        }

        if (trim($token) === '') {
            throw new LocalizedException(__('We could not start your Mollie payment. Please try again.'));
        }

        return [
            'route' => 'mollie/checkout/redirect',
            'params' => ['paymentToken' => $token],
        ];
    }
}
