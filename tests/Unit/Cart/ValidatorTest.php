<?php

declare(strict_types=1);

namespace Netzkollektiv\EasyCredit\Test\Unit\Cart;

use Netzkollektiv\EasyCredit\Api\IntegrationFactory;
use Netzkollektiv\EasyCredit\Api\Storage;
use Netzkollektiv\EasyCredit\Cart\InterestError;
use Netzkollektiv\EasyCredit\Cart\Validator;
use Netzkollektiv\EasyCredit\Helper\Payment as PaymentHelper;
use Netzkollektiv\EasyCredit\Helper\Quote as QuoteHelper;
use Netzkollektiv\EasyCredit\Logger\DebugLogger;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Checkout\Cart\Cart;
use Shopware\Core\Checkout\Cart\Error\ErrorCollection;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Core\System\SalesChannel\SalesChannelEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Teambank\EasyCreditApiV3\Integration\Checkout;
use Teambank\EasyCreditApiV3\Model\Transaction;

class ValidatorTest extends TestCase
{
    private const CART_TOKEN = 'cart-token';

    public function testAmountMismatchBeforeDecisionDoesNotUpdateTransaction(): void
    {
        $checkout = $this->createMock(Checkout::class);
        $checkout->method('isAmountValid')->willReturn(false);
        $checkout->expects($this->never())->method('update');

        $storage = $this->storage(['summary' => null]);
        $storage->expects($this->never())->method('clear');

        $errors = new ErrorCollection();
        $this->validator($checkout, $storage)->validate(new Cart(self::CART_TOKEN), $errors, $this->context());

        static::assertCount(0, $errors);
    }

    public function testAmountMismatchAfterDecisionUpdatesTransaction(): void
    {
        $checkout = $this->createMock(Checkout::class);
        $checkout->method('isAmountValid')->willReturn(false);
        $checkout->expects($this->once())->method('update');

        $storage = $this->storage(['summary' => '{"decisionOutcome":"POSITIVE"}']);
        $storage->expects($this->never())->method('clear');

        $errors = new ErrorCollection();
        $this->validator($checkout, $storage)->validate(new Cart(self::CART_TOKEN), $errors, $this->context());

        static::assertCount(0, $errors);
    }

    public function testFailedUpdateAfterDecisionResetsPaymentState(): void
    {
        $checkout = $this->createMock(Checkout::class);
        $checkout->method('isAmountValid')->willReturn(false);
        $checkout->method('update')->willThrowException(new \RuntimeException('patch rejected'));

        $storage = $this->storage(['summary' => '{"decisionOutcome":"POSITIVE"}']);
        $storage->expects($this->once())->method('clear');

        $errors = new ErrorCollection();
        $this->validator($checkout, $storage)->validate(new Cart(self::CART_TOKEN), $errors, $this->context());

        static::assertCount(1, $errors);
        static::assertInstanceOf(InterestError::class, $errors->first());
    }

    /**
     * @param array<string, mixed> $data
     */
    private function storage(array $data): Storage&MockObject
    {
        $data += [
            'cartToken' => self::CART_TOKEN,
            'express' => false,
            'payment_type' => 'INSTALLMENT',
        ];

        $storage = $this->createMock(Storage::class);
        $storage->method('get')->willReturnCallback(fn (string $key) => $data[$key] ?? null);

        return $storage;
    }

    private function validator(Checkout $checkout, Storage $storage): Validator
    {
        $factory = $this->createMock(IntegrationFactory::class);
        $factory->method('tryCreateCheckout')->willReturn($checkout);

        $quote = $this->createMock(Transaction::class);
        $quote->method('getPaymentType')->willReturn('INSTALLMENT');

        $quoteHelper = $this->createMock(QuoteHelper::class);
        $quoteHelper->method('supportsCart')->willReturn(true);
        $quoteHelper->method('getQuote')->willReturn($quote);

        $paymentHelper = $this->createMock(PaymentHelper::class);
        $paymentHelper->method('isSelected')->willReturn(true);

        $request = new Request();
        $request->attributes->set('_route', 'frontend.checkout.confirm.page');
        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new Validator(
            $factory,
            $quoteHelper,
            $paymentHelper,
            $storage,
            $this->createMock(DebugLogger::class),
            $requestStack
        );
    }

    private function context(): SalesChannelContext
    {
        $salesChannel = new SalesChannelEntity();
        $salesChannel->setId('sales-channel-1');

        $context = $this->createMock(SalesChannelContext::class);
        $context->method('getSalesChannel')->willReturn($salesChannel);
        $context->method('getSalesChannelId')->willReturn('sales-channel-1');

        return $context;
    }
}
