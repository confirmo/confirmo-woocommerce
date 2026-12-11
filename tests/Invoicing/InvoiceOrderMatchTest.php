<?php

class InvoiceOrderMatchTest extends ConfirmoTestCase
{
    public function testPaidCallbackWithMatchingAmountAndCurrencyCompletesTheOrder(): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $this->stubApi('/api/v3/invoices/inv-1', $this->invoiceFor($order, 'PAID'));

        self::assertSame(200, $this->callbackFor($order));
        self::assertSame('completed', wc_get_order($order->get_id())->get_status());
    }

    /** @dataProvider statuses */
    public function testCallbackInAnyStatusForTheOrdersOwnInvoiceIsAccepted(string $status): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $this->stubApi('/api/v3/invoices/inv-1', $this->invoiceFor($order, $status));

        self::assertSame(200, $this->callbackFor($order));
    }

    public static function statuses(): array
    {
        return [
            'prepared' => ['PREPARED'],
            'active' => ['ACTIVE'],
            'confirming' => ['CONFIRMING'],
            'pending verification' => ['PENDING_VERIFICATION'],
            'paid' => ['PAID'],
            'expired' => ['EXPIRED'],
            'error' => ['ERROR'],
            'blocked' => ['BLOCKED'],
        ];
    }

    /** @dataProvider equivalentAmounts */
    public function testPaidCallbackWithDifferentlyFormattedAmountIsAccepted(string $price, string $invoiceAmount): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct($price));
        $invoice = $this->invoiceFor($order, 'PAID');
        $invoice['merchantAmount']['amount'] = $invoiceAmount;
        $this->stubApi('/api/v3/invoices/inv-1', $invoice);

        self::assertSame(200, $this->callbackFor($order));
        self::assertTrue(wc_get_order($order->get_id())->is_paid());
    }

    public static function equivalentAmounts(): array
    {
        return [
            'no decimals' => ['20.00', '20'],
            'one decimal' => ['20.00', '20.0'],
            'two decimals' => ['20.00', '20.00'],
            'more decimals' => ['20.00', '20.00000000'],
            'trailing zero dropped' => ['20.50', '20.5'],
        ];
    }

    /** @dataProvider differentAmounts */
    public function testPaidCallbackWithMismatchedAmountIsRefused(string $invoiceAmount): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $before = wc_get_order($order->get_id())->get_status();
        $invoice = $this->invoiceFor($order, 'PAID');
        $invoice['merchantAmount']['amount'] = $invoiceAmount;
        $this->stubApi('/api/v3/invoices/inv-1', $invoice);

        self::assertSame(409, $this->callbackFor($order));
        self::assertSame($before, wc_get_order($order->get_id())->get_status());
        self::assertFalse(wc_get_order($order->get_id())->is_paid());
    }

    public static function differentAmounts(): array
    {
        return [
            'larger' => ['500'],
            'smaller' => ['2'],
            'off by a cent' => ['20.01'],
            'more precise' => ['20.001'],
            'empty' => [''],
            'not a number' => ['twenty'],
        ];
    }

    public function testPaidCallbackWithMismatchedCurrencyIsRefused(): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $before = wc_get_order($order->get_id())->get_status();
        $invoice = $this->invoiceFor($order, 'PAID');
        $invoice['merchantAmount']['currency'] = $order->get_currency() === 'BTC' ? 'EUR' : 'BTC';
        $this->stubApi('/api/v3/invoices/inv-1', $invoice);

        self::assertSame(409, $this->callbackFor($order));
        self::assertSame($before, wc_get_order($order->get_id())->get_status());
    }

    public function testCurrencyIsComparedCaseInsensitively(): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $invoice = $this->invoiceFor($order, 'PAID');
        $invoice['merchantAmount']['currency'] = strtolower($order->get_currency());
        $this->stubApi('/api/v3/invoices/inv-1', $invoice);

        self::assertSame(200, $this->callbackFor($order));
        self::assertTrue(wc_get_order($order->get_id())->is_paid());
    }

    public function testPaidCallbackWithoutAnInvoiceAmountIsRefused(): void
    {
        $order = $this->makeCheckoutOrder($this->makeSimpleProduct('20.00'));
        $invoice = $this->invoiceFor($order, 'PAID');
        unset($invoice['merchantAmount']);
        $this->stubApi('/api/v3/invoices/inv-1', $invoice);

        self::assertSame(409, $this->callbackFor($order));
        self::assertFalse(wc_get_order($order->get_id())->is_paid());
    }

    /** @dataProvider otherPaymentMethods */
    public function testPaidCallbackForAnOrderWithAnotherPaymentMethodIsRefused(string $paymentMethod): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('20.00'));
        $order->set_payment_method($paymentMethod);
        $order->save();
        $before = wc_get_order($order->get_id())->get_status();
        $this->stubApi('/api/v3/invoices/inv-1', $this->invoiceFor($order, 'PAID'));

        self::assertSame(409, $this->callbackFor($order));
        self::assertSame($before, wc_get_order($order->get_id())->get_status());
        self::assertFalse(wc_get_order($order->get_id())->is_paid());
    }

    public static function otherPaymentMethods(): array
    {
        return [
            'none' => [''],
            'bank transfer' => ['bacs'],
            'cash on delivery' => ['cod'],
            'subscribe' => ['confirmo_subscribe'],
        ];
    }

    private function callbackFor(WC_Order $order): int
    {
        return $this->postCallback(wp_json_encode([
            'id' => 'inv-1',
            'reference' => (string) $order->get_id(),
            'status' => 'PAID',
        ]));
    }
}
