<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\Card\PaymentHandler;

use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\CardPaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Core\Payone\Dto\PaymentMethod\PaymentMethodDto;
use PayoneCommercePlatform\Shopware6\Integration\Payment\AbstractPcpPaymentHandler;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentHandlerServices;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputException;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentInputValidator;
use PayoneCommercePlatform\Shopware6\Integration\Payment\PaymentMethodContext;
use PayoneCommercePlatform\Shopware6\Integration\Serialization\JsonSerializer;
use PayoneCommercePlatform\Shopware6\Provider\Card\Struct\CardExtraConfig;
use PayoneCommercePlatform\Shopware6\Struct\PaymentProfileConfigStruct;
use Symfony\Component\Routing\RouterInterface;

final class CardPaymentHandler extends AbstractPcpPaymentHandler
{
    /** PAYONE payment product ids of the supported card schemes. */
    public const PRODUCTS = [
        'visa'       => 1,
        'amex'       => 2,
        'mastercard' => 3,
        'maestro'    => 117,
        'jcb'        => 125,
        'diners'     => 132,
    ];

    /** Style fields of the hosted card form that are passed on as they are. */
    private const UI_FIELDS = [
        'formBgColor',
        'formMarginLeft',
        'formMarginRight',
        'fieldBgColor',
        'fieldBorder',
        'fieldOutline',
        'fieldLabelColor',
        'fieldPlaceholderColor',
        'fieldTextColor',
        'fieldErrorCodeColor',
        'fontFamily',
        'fontUrl',
        'btnBgColor',
        'btnTextColor',
        'btnBorderColor',
        'separatorColor',
        'separatorTextColor',
        'inputBorderRadius',
        'inputBorderColorDefault',
        'inputBorderColorSuccess',
        'inputBorderColorError',
        'inputFocusOutline',
        'inputPadding',
        'iconWidth',
        'iconPaddingRight',
        'fieldSpacingVertical',
        'labelMarginBottom',
        'inputMarginBottom',
        'errorMarginBottom',
        'buttonMarginBottom',
    ];

    /** Text style groups of the hosted card form, each with fontSize, fontWeight and fontSizeMobile. */
    private const STYLE_GROUPS = [
        'labelStyle',
        'inputStyle',
        'errorValidationStyle',
        'manualEntryFormLabelStyle',
        'checkboxLabelStyle',
        'termsTextStyle',
    ];

    public function __construct(
        PaymentHandlerServices $services,
        private readonly PaymentInputValidator $inputValidator,
        private readonly RouterInterface $router,
        private readonly JsonSerializer $json,
    ) {
        parent::__construct($services);
    }

    #[\Override]
    public function validateInput(array $input, PaymentProfileConfigStruct $profile): void
    {
        $this->inputValidator->required($input, 'paymentProcessingToken', 8192);
        $scheme = strtolower($input['cardScheme'] ?? '');

        if (!in_array($scheme, $this->allowedSchemes($profile->requireExtraConfig(CardExtraConfig::class)), true)) {
            throw new PaymentInputException('Unsupported card scheme.');
        }
    }

    #[\Override]
    public function buildPaymentMethod(PaymentMethodContext $context): PaymentMethodDto
    {
        $this->validateInput($context->input, $context->profile);
        $scheme = strtolower($context->input['cardScheme']);

        return new CardPaymentMethodDto(
            self::PRODUCTS[$scheme],
            $context->authorizationMode(),
            paymentProcessingToken: $context->input['paymentProcessingToken'],
            returnUrl: $context->returnUrl,
            customerDevice: $context->customerDevice(),
        );
    }

    #[\Override]
    public function storefrontOptions(PaymentProfileConfigStruct $profile): array
    {
        $config  = $profile->requireExtraConfig(CardExtraConfig::class);
        $schemes = $this->allowedSchemes($config);

        if ([] === $schemes) {
            throw new \InvalidArgumentException('No supported card scheme configured.');
        }
        $extra = [
            'allowedCardSchemes' => $schemes,
            'showCardholderName' => $config->showCardholderName,
        ];
        $options = [
            'tokenUrl'  => $this->router->generate('frontend.pcp.token'),
            'extra'     => $extra,
            'cardUi'    => $this->ui($config),
            'cardIcons' => $this->icons($config),
        ];

        if ('' !== $config->customTextConfig) {
            if (strlen($config->customTextConfig) > 32768) {
                throw new \InvalidArgumentException('Invalid card text configuration.');
            }
            $options['cardText'] = $this->json->decodeArray($config->customTextConfig, 16);
        }

        return $options;
    }

    #[\Override]
    public function storefrontFormTemplates(): array
    {
        return [
            '@PayoneCommercePlatform/storefront/component/payment/provider/card/form.html.twig',
        ];
    }

    #[\Override]
    protected function inputFields(): array
    {
        return [ 'paymentProcessingToken', 'cardScheme' ];
    }

    /** @return list<string> the configured schemes PAYONE supports */
    private function allowedSchemes(CardExtraConfig $config): array
    {
        return array_values(array_intersect($config->allowedCardSchemes, array_keys(self::PRODUCTS)));
    }

    /** @return array<string, mixed> */
    private function ui(CardExtraConfig $config): array
    {
        /** @var array<string, mixed> $values */
        $values = get_object_vars($config);
        $ui     = array_filter(
            array_intersect_key($values, array_flip(self::UI_FIELDS)),
            static fn (mixed $value): bool => is_string($value) && '' !== $value && strlen($value) <= 256,
        );

        foreach (self::STYLE_GROUPS as $group) {
            $groupStyle = [];

            foreach ([ 'fontSize', 'fontWeight', 'fontSizeMobile' ] as $field) {
                /** @var mixed $value */
                $value = $values[$group . ucfirst($field)] ?? '';

                if (is_string($value) && '' !== $value && strlen($value) <= 256) {
                    $groupStyle[$field] = $value;
                }
            }

            if ([] !== $groupStyle) {
                $ui[$group] = $groupStyle;
            }
        }

        return $ui;
    }

    /** @return array<string, bool|string> */
    private function icons(CardExtraConfig $config): array
    {
        $icons = [
            'useCustomValidationIcons' => $config->useCustomValidationIcons,
            'showCardBrandIcons'       => $config->showCardBrandIcons,
        ];

        foreach ([ 'successIcon' => $config->successIcon, 'errorIcon' => $config->errorIcon ] as $field => $value) {
            if (strlen($value) <= 2048
                && (str_starts_with($value, 'https://') || str_starts_with($value, '/') && !str_starts_with($value, '//'))) {
                $icons[$field] = $value;
            }
        }

        return $icons;
    }
}
