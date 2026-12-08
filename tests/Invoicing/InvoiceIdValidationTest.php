<?php

class InvoiceIdValidationTest extends ConfirmoTestCase
{
    /**
     * @dataProvider malformedIds
     * @param mixed $invoiceId
     */
    public function testAMalformedInvoiceIdIsRejectedWithoutCallingTheApi($invoiceId): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('25.00'));
        $before = wc_get_order($order->get_id())->get_status();

        $status = $this->postCallback(wp_json_encode([
            'id' => $invoiceId,
            'reference' => (string) $order->get_id(),
            'status' => 'PAID',
        ]));

        self::assertSame(409, $status);
        self::assertSame([], $this->httpCalls);
        self::assertSame($before, wc_get_order($order->get_id())->get_status());
    }

    public static function malformedIds(): array
    {
        return [
            'dots' => ['../x'],
            'query string' => ['inv-1?x=y'],
            'fragment' => ['inv-1#x'],
            'slash' => ['inv-1/x'],
            'empty' => [''],
            'too long' => [str_repeat('a', 65)],
            'an object' => [['nested' => 'x']],
        ];
    }

    public function testACallbackWithoutAnInvoiceIdIsRejected(): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('25.00'));

        $status = $this->postCallback(wp_json_encode([
            'reference' => (string) $order->get_id(),
            'status' => 'PAID',
        ]));

        self::assertSame(409, $status);
        self::assertSame([], $this->httpCalls);
    }

    public function testTheInvoiceLookupDoesNotFollowRedirects(): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('25.00'));
        $this->stubApi('/api/v3/invoices/inv-1', ['id' => 'inv-1', 'reference' => (string) $order->get_id(), 'status' => 'PAID']);

        $this->postCallback(wp_json_encode([
            'id' => 'inv-1',
            'reference' => (string) $order->get_id(),
            'status' => 'PAID',
        ]));

        self::assertCount(1, $this->httpCalls);
        self::assertSame(0, $this->httpCalls[0]['args']['redirection']);
    }

    /** A real invoice of another order must not move this one. */
    public function testAnInvoiceOfAnotherOrderIsRejected(): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('25.00'));
        $this->stubApi('/api/v3/invoices/inv-1', ['id' => 'inv-1', 'reference' => '99999999', 'status' => 'PAID']);

        $status = $this->postCallback(wp_json_encode([
            'id' => 'inv-1',
            'reference' => (string) $order->get_id(),
            'status' => 'PAID',
        ]));

        self::assertSame(409, $status);
        self::assertFalse(wc_get_order($order->get_id())->is_paid());
    }

    public function testCreatingAnInvoiceDoesNotFollowRedirects(): void
    {
        $order = $this->makeOrder($this->makeSimpleProduct('25.00'));
        $this->stubApi('/api/v3/invoices', ['id' => 'inv-1', 'url' => 'https://confirmo.test/invoice/inv-1']);

        (new WC_Confirmo_Gateway())->process_payment($order->get_id());

        self::assertCount(1, $this->httpCalls);
        self::assertSame(0, $this->httpCalls[0]['args']['redirection']);
    }
}
