<?php
declare(strict_types=1);

namespace KramKit\CheckoutMollie\Test\Unit;

use KramKit\CheckoutMollie\Model\MollieContinuation;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Mollie\Payment\Api\Webapi\PaymentTokenRequestInterface;
use Mollie\Payment\Config;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class MollieContinuationTest extends TestCase
{
    private const CARD = 'mollie_methods_creditcard';
    private const KBC = 'mollie_methods_kbc';
    private const PAYPAL = 'mollie_methods_paypal';

    public function testListsOnlySupportedHostedMethods(): void
    {
        $bridge = $this->bridge();
        $codes = array_keys($bridge->labels());
        self::assertSame([
            'mollie_methods_bancomatpay',
            'mollie_methods_bancontact',
            'mollie_methods_banktransfer',
            'mollie_methods_belfius',
            'mollie_methods_blik',
            self::CARD,
            'mollie_methods_eps',
            'mollie_methods_ideal',
            self::KBC,
            'mollie_methods_mbway',
            'mollie_methods_multibanco',
            'mollie_methods_mybank',
            'mollie_methods_paybybank',
            self::PAYPAL,
            'mollie_methods_paysafecard',
            'mollie_methods_przelewy24',
            'mollie_methods_satispay',
            'mollie_methods_swish',
            'mollie_methods_twint',
            'mollie_methods_wero',
        ], $codes);

        foreach ($codes as $code) {
            self::assertTrue($bridge->available($code, 3), $code);
        }
    }

    public function testAvailabilityUsesStoreConfigurationAndExcludesComponents(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isModuleEnabled')->willReturnCallback(static fn (int $store): bool => $store !== 5);
        $config->method('isMethodActive')->willReturnCallback(
            static fn (string $code, int $store): bool => $code === self::CARD || $store !== 6
        );
        $config->method('creditcardUseComponents')->willReturnCallback(static fn (int $store): bool => $store === 4);
        $config->method('getApiKey')->willReturnCallback(static fn (int $store): string => $store === 7 ? '' : 'set');
        $bridge = $this->bridge($config);

        self::assertTrue($bridge->available(self::CARD, 3));
        self::assertFalse($bridge->available(self::CARD, 4));
        self::assertTrue($bridge->available(self::PAYPAL, 4));
        self::assertFalse($bridge->available(self::PAYPAL, 5));
        self::assertFalse($bridge->available(self::PAYPAL, 6));
        self::assertFalse($bridge->available(self::PAYPAL, 7));
        self::assertFalse($bridge->available('mollie_methods_giftcard', 3));
        self::assertFalse($this->bridge($config, moduleEnabled: false)->available(self::CARD, 3));
    }

    public function testKbcRequiresHostedIssuerSelectionInTheQuoteStore(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isModuleEnabled')->willReturn(true);
        $config->method('isMethodActive')->willReturn(true);
        $config->method('getApiKey')->willReturn('set');
        $config->method('getIssuerListType')->willReturnMap([
            [self::KBC, 3, 'radio'],
            [self::KBC, 4, 'none'],
            [self::KBC, 5, 'dropdown'],
        ]);
        $tokens = $this->createMock(PaymentTokenRequestInterface::class);
        $tokens->expects($this->never())->method('generateForGuest');
        $tokens->expects($this->never())->method('generateForCustomer');
        $bridge = $this->bridge($config, $tokens);

        self::assertFalse($bridge->available(self::KBC, 3));
        self::assertTrue($bridge->available(self::KBC, 4));
        self::assertFalse($bridge->available(self::KBC, 5));
        $this->expectException(LocalizedException::class);
        $bridge->prepare($this->quote(), self::KBC);
    }

    public function testMethodsWithSeparateCheckoutRequirementsRemainUnavailable(): void
    {
        $bridge = $this->bridge();
        foreach (['applepay', 'billie', 'bizum', 'directdebit', 'expresscomponents', 'giftcard', 'googlepay',
            'klarna', 'mobilepay', 'pointofsale', 'vipps', 'voucher'] as $method) {
            self::assertFalse($bridge->available('mollie_methods_' . $method, 3), $method);
        }
    }

    public function testGuestTokenIsRequestedUsingTheMaskedQuoteId(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects($this->once())->method('execute')->with(42)->willReturn('masked-quote-id');
        $tokens = $this->createMock(PaymentTokenRequestInterface::class);
        $tokens->expects($this->once())->method('generateForGuest')->with('masked-quote-id')->willReturn('guest-token');
        $tokens->expects($this->never())->method('generateForCustomer');

        self::assertSame([
            'route' => 'mollie/checkout/redirect',
            'params' => ['paymentToken' => 'guest-token'],
        ], $this->bridge(tokens: $tokens, masks: $masks)->prepare($this->quote(), 'mollie_methods_blik'));
    }

    public function testCustomerTokenUsesTheQuoteId(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects($this->never())->method('execute');
        $tokens = $this->createMock(PaymentTokenRequestInterface::class);
        $tokens->expects($this->once())->method('generateForCustomer')->with('42')->willReturn('customer-token');
        $tokens->expects($this->never())->method('generateForGuest');

        self::assertSame([
            'route' => 'mollie/checkout/redirect',
            'params' => ['paymentToken' => 'customer-token'],
        ], $this->bridge(tokens: $tokens, masks: $masks)->prepare($this->quote(customerId: 25), 'mollie_methods_twint'));
    }

    public function testInactiveQuoteCannotCreateAToken(): void
    {
        $tokens = $this->createMock(PaymentTokenRequestInterface::class);
        $tokens->expects($this->never())->method('generateForGuest');
        $tokens->expects($this->never())->method('generateForCustomer');

        $this->expectException(LocalizedException::class);
        $this->bridge(tokens: $tokens)->prepare($this->quote(active: false), self::CARD);
    }

    public function testMissingGuestMaskPreventsTokenCreation(): void
    {
        $masks = $this->createStub(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->method('execute')->willReturn('');
        $tokens = $this->createMock(PaymentTokenRequestInterface::class);
        $tokens->expects($this->never())->method('generateForGuest');
        $tokens->expects($this->never())->method('generateForCustomer');

        $this->expectException(LocalizedException::class);
        $this->bridge(tokens: $tokens, masks: $masks)->prepare($this->quote(), self::CARD);
    }

    public function testEmptyTokenPreventsContinuation(): void
    {
        $tokens = $this->createStub(PaymentTokenRequestInterface::class);
        $tokens->method('generateForCustomer')->willReturn('');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('We could not start your Mollie payment. Please try again.');
        $this->bridge(tokens: $tokens)->prepare($this->quote(customerId: 25), self::PAYPAL);
    }

    public function testTokenServiceFailureUsesAShopperFacingError(): void
    {
        $tokens = $this->createStub(PaymentTokenRequestInterface::class);
        $tokens->method('generateForCustomer')->willThrowException(new RuntimeException('Internal storage error'));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('We could not start your Mollie payment. Please try again.');
        $this->bridge(tokens: $tokens)->prepare($this->quote(customerId: 25), self::PAYPAL);
    }

    private function bridge(
        ?Config $config = null,
        ?PaymentTokenRequestInterface $tokens = null,
        ?QuoteIdToMaskedQuoteIdInterface $masks = null,
        bool $moduleEnabled = true
    ): MollieContinuation {
        if ($config === null) {
            $config = $this->createStub(Config::class);
            $config->method('isModuleEnabled')->willReturn(true);
            $config->method('isMethodActive')->willReturn(true);
            $config->method('creditcardUseComponents')->willReturn(false);
            $config->method('getIssuerListType')->willReturn('none');
            $config->method('getApiKey')->willReturn('set');
        }

        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn($moduleEnabled);

        return new MollieContinuation(
            $modules,
            $config,
            $tokens ?? $this->createStub(PaymentTokenRequestInterface::class),
            $masks ?? $this->createStub(QuoteIdToMaskedQuoteIdInterface::class)
        );
    }

    private function quote(?int $customerId = null, bool $active = true): Quote
    {
        $quote = $this->getMockBuilder(Quote::class)->disableOriginalConstructor()->onlyMethods(['getId'])->getMock();
        $quote->expects($this->once())->method('getId')->willReturn(42);
        $quote->setStoreId(3);
        $quote->setIsActive($active);
        $quote->setCustomerIsGuest($customerId === null);
        $quote->setCustomerId($customerId);

        return $quote;
    }
}
