<?php

class SettingsSecretsTest extends ConfirmoTestCase
{
    private const API_KEY = 'stored-api-key-9xyz';
    private const PASSWORD = 'Abcd1234Efgh5678';

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('add_settings_error')) {
            require_once ABSPATH . 'wp-admin/includes/template.php';
        }

        $GLOBALS['wp_settings_errors'] = [];

        $options = get_option('confirmo_gate_config_options');
        $options['api_key'] = self::API_KEY;
        $options['callback_password'] = self::PASSWORD;
        update_option('confirmo_gate_config_options', $options);
    }

    public function testApiKeyFieldDoesNotContainTheSavedKey(): void
    {
        $html = $this->render([WC_Confirmo_Settings::class, 'configApiKeyCallback']);

        self::assertStringNotContainsString(self::API_KEY, $html);
        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('placeholder="••••••••••••9xyz"', $html);
    }

    public function testCallbackPasswordFieldDoesNotContainTheSavedPassword(): void
    {
        $html = $this->render([WC_Confirmo_Settings::class, 'configCallbackPasswordCallback']);

        self::assertStringNotContainsString(self::PASSWORD, $html);
        self::assertStringContainsString('type="password"', $html);
        self::assertStringContainsString('placeholder="••••••••••••5678"', $html);
    }

    public function testNoHintWithoutSavedValue(): void
    {
        update_option('confirmo_gate_config_options', ['api_key' => '', 'callback_password' => '']);

        $html = $this->render([WC_Confirmo_Settings::class, 'configApiKeyCallback']);

        self::assertStringNotContainsString('placeholder=', $html);
    }

    public function testEmptySubmitKeepsBothSecretsWithoutCallingConfirmo(): void
    {
        $saved = WC_Confirmo_Settings::validateConfigOptions(['api_key' => '', 'callback_password' => '']);

        self::assertSame(self::API_KEY, $saved['api_key']);
        self::assertSame(self::PASSWORD, $saved['callback_password']);
        self::assertSame([], $this->httpCalls);
        self::assertSame([], get_settings_errors('confirmo_gate_config_config'));
    }

    public function testSubmitWithoutTheFieldsKeepsBothSecrets(): void
    {
        $saved = WC_Confirmo_Settings::validateConfigOptions([]);

        self::assertSame(self::API_KEY, $saved['api_key']);
        self::assertSame(self::PASSWORD, $saved['callback_password']);
    }

    public function testNewValidApiKeyIsSaved(): void
    {
        $this->stubApi('/api/v3/currencies', []);

        $saved = WC_Confirmo_Settings::validateConfigOptions(['api_key' => 'new-api-key']);

        self::assertSame('new-api-key', $saved['api_key']);
        self::assertSame('Bearer new-api-key', $this->httpCalls[0]['args']['headers']['Authorization']);
    }

    public function testNewApiKeyConfirmoRejectsIsNotSaved(): void
    {
        $this->stubApi('/api/v3/currencies', ['errors' => [['message' => 'Unauthorized']]], 401);

        $saved = WC_Confirmo_Settings::validateConfigOptions(['api_key' => 'wrong-api-key']);

        self::assertSame(self::API_KEY, $saved['api_key']);
        self::assertSame('api_key_error', get_settings_errors('confirmo_gate_config_config')[0]['code']);
    }

    public function testNewApiKeyIsSavedWhenConfirmoIsUnavailable(): void
    {
        $this->stubApi('/api/v3/currencies', 'Service Unavailable', 503);

        $saved = WC_Confirmo_Settings::validateConfigOptions(['api_key' => 'new-api-key']);

        self::assertSame('new-api-key', $saved['api_key']);
    }

    public function testNewCallbackPasswordIsSaved(): void
    {
        $saved = WC_Confirmo_Settings::validateConfigOptions(['callback_password' => 'Zyxw9876Vuts5432']);

        self::assertSame('Zyxw9876Vuts5432', $saved['callback_password']);
    }

    public function testEmptySubmitWithoutSavedPasswordIsReported(): void
    {
        update_option('confirmo_gate_config_options', ['api_key' => self::API_KEY, 'callback_password' => '']);

        WC_Confirmo_Settings::validateConfigOptions(['callback_password' => '']);

        self::assertSame('callback_password_error', get_settings_errors('confirmo_gate_config_config')[0]['code']);
    }

    /**
     * @dataProvider malformedPasswords
     */
    public function testMalformedCallbackPasswordIsNotSaved(string $password): void
    {
        $saved = WC_Confirmo_Settings::validateConfigOptions(['callback_password' => $password]);

        self::assertSame(self::PASSWORD, $saved['callback_password']);
        self::assertSame('callback_password_shape', get_settings_errors('confirmo_gate_config_config')[0]['code']);
    }

    public function malformedPasswords(): array
    {
        return [
            'too short' => ['Abcd1234Efgh567'],
            'too long' => ['Abcd1234Efgh56789'],
            'symbol' => ['Abcd1234Efgh567!'],
            'inner space' => ['Abcd1234 Efgh567'],
        ];
    }

    public function testMalformedCallbackPasswordIsNotSavedWithoutStoredOne(): void
    {
        update_option('confirmo_gate_config_options', ['api_key' => self::API_KEY, 'callback_password' => '']);

        $saved = WC_Confirmo_Settings::validateConfigOptions(['callback_password' => 'short']);

        self::assertSame('', $saved['callback_password']);
    }

    public function testCallbackPasswordFieldIsMarkedAfterRejection(): void
    {
        WC_Confirmo_Settings::validateConfigOptions(['callback_password' => 'short']);

        $html = $this->render([WC_Confirmo_Settings::class, 'configCallbackPasswordCallback']);

        self::assertStringContainsString('class="confirmo-invalid"', $html);
        self::assertStringContainsString('aria-invalid="true"', $html);
    }

    public function testEmptySubmitWithoutSavedApiKeyIsReported(): void
    {
        update_option('confirmo_gate_config_options', ['api_key' => '', 'callback_password' => self::PASSWORD]);

        $saved = WC_Confirmo_Settings::validateConfigOptions(['api_key' => '']);

        self::assertSame('', $saved['api_key']);
        self::assertSame('api_key_required', get_settings_errors('confirmo_gate_config_config')[0]['code']);
        self::assertSame([], $this->httpCalls);

        $html = $this->render([WC_Confirmo_Settings::class, 'configApiKeyCallback']);
        self::assertStringContainsString('class="confirmo-invalid"', $html);
    }

    public function testApiKeyFieldIsMarkedAfterRejection(): void
    {
        $this->stubApi('/api/v3/currencies', ['errors' => [['message' => 'Unauthorized']]], 401);

        WC_Confirmo_Settings::validateConfigOptions(['api_key' => 'wrong-api-key']);

        $html = $this->render([WC_Confirmo_Settings::class, 'configApiKeyCallback']);
        self::assertStringContainsString('class="confirmo-invalid"', $html);
    }

    public function testApiKeyFieldIsNotMarkedWithoutError(): void
    {
        $html = $this->render([WC_Confirmo_Settings::class, 'configApiKeyCallback']);

        self::assertStringNotContainsString('class="confirmo-invalid"', $html);
    }

    public function testCallbackPasswordFieldIsNotMarkedWithoutError(): void
    {
        $html = $this->render([WC_Confirmo_Settings::class, 'configCallbackPasswordCallback']);

        self::assertStringNotContainsString('class="confirmo-invalid"', $html);
        self::assertStringContainsString('pattern="[A-Za-z0-9]{16}"', $html);
    }

    private function render(callable $callback): string
    {
        ob_start();
        $callback();

        return (string) ob_get_clean();
    }
}
