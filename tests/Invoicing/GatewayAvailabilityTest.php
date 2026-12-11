<?php

class GatewayAvailabilityTest extends ConfirmoTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        update_option('woocommerce_confirmo_settings', ['enabled' => 'yes']);
    }

    public function testAvailableWhenApiKeyAndCallbackPasswordAreSaved(): void
    {
        self::assertTrue((new WC_Confirmo_Gateway())->is_available());
    }

    public function testHiddenWithoutCallbackPassword(): void
    {
        $this->setGateOption('callback_password', '');

        self::assertFalse((new WC_Confirmo_Gateway())->is_available());
    }

    public function testHiddenWithoutApiKey(): void
    {
        $this->setGateOption('api_key', '');

        self::assertFalse((new WC_Confirmo_Gateway())->is_available());
    }

    public function testHiddenWhenCallbackPasswordWasNeverStored(): void
    {
        $options = get_option('confirmo_gate_config_options');
        unset($options['callback_password']);
        update_option('confirmo_gate_config_options', $options);

        self::assertFalse((new WC_Confirmo_Gateway())->is_available());
    }

    public function testHiddenWhenTurnedOffInWooCommerce(): void
    {
        update_option('woocommerce_confirmo_settings', ['enabled' => 'no']);

        self::assertFalse((new WC_Confirmo_Gateway())->is_available());
    }

    public function testMissingFromAvailableGatewaysWithoutCallbackPassword(): void
    {
        self::assertArrayHasKey('confirmo', $this->availableGateways());

        $this->setGateOption('callback_password', '');

        self::assertArrayNotHasKey('confirmo', $this->availableGateways());
    }

    private function setGateOption(string $key, string $value): void
    {
        $options = get_option('confirmo_gate_config_options');
        $options[$key] = $value;
        update_option('confirmo_gate_config_options', $options);
    }

    private function availableGateways(): array
    {
        $gateways = WC()->payment_gateways();
        $gateways->init();

        return $gateways->get_available_payment_gateways();
    }
}
