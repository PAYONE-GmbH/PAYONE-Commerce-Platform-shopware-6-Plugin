<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use Doctrine\DBAL\Exception as DBALException;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileEntity;
use PayoneCommercePlatform\Shopware6\PaymentMethod\PcpPaymentMethodRegistry;
use PayoneCommercePlatform\Shopware6\Service\PaymentProfileResolver;
use PayoneCommercePlatform\Shopware6\Service\PluginConfigFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\Test\Stub\DataAbstractionLayer\StaticEntityRepository;
use Symfony\Component\HttpFoundation\RequestStack;

class PaymentProfileResolverTest extends TestCase
{
    private MockObject|SystemConfigService $systemConfigMock;

    private MockObject|RequestStack $requestStackMock;

    private Context $context;

    protected function setUp(): void
    {
        parent::setUp();

        if (false === \class_exists(PaymentProfileResolver::class)) {
            $this->markTestSkipped(\sprintf('%s class does not exist.', PaymentProfileResolver::class));

            return;
        }
        $this->systemConfigMock = $this->createMock(SystemConfigService::class);
        $this->requestStackMock = $this->createMock(RequestStack::class);
        $this->context          = Context::createDefaultContext();
        // Forces PluginConfigFactory into its "without database" fallback, so create() always
        // returns a fresh PluginConfigStruct with its plain default values (see PluginConfigFactoryTest).
        $this->systemConfigMock->method('get')->willThrowException($this->createMock(DBALException::class));
    }

    public function testResolveProfilePrefersChannelSpecificProfile(): void
    {
        $specificProfile = $this->createProfile('specific-profile-id');
        $repository      = new StaticEntityRepository([ [ $specificProfile ] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $resolvedProfile = $resolver->resolveProfile(
            'payment-method-id',
            'sales-channel-id',
            $this->context,
        );
        $this->assertSame($specificProfile, $resolvedProfile);
    }

    public function testResolveProfileFallsBackToGlobalProfile(): void
    {
        $globalProfile   = $this->createProfile('global-profile-id');
        $repository      = new StaticEntityRepository([ [], [ $globalProfile ] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $resolvedProfile = $resolver->resolveProfile(
            'payment-method-id',
            'sales-channel-id',
            $this->context,
        );
        $this->assertSame($globalProfile, $resolvedProfile);
    }

    public function testResolveProfileReturnsNullWhenNeitherProfileExists(): void
    {
        $repository      = new StaticEntityRepository([ [], [] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $resolvedProfile = $resolver->resolveProfile(
            'payment-method-id',
            'sales-channel-id',
            $this->context,
        );
        $this->assertNull($resolvedProfile);
    }

    public function testResolveProfileWithoutSalesChannelOnlyLooksUpTheGlobalProfile(): void
    {
        $globalProfile   = $this->createProfile('global-profile-id');
        $repository      = new StaticEntityRepository([ [ $globalProfile ] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $resolvedProfile = $resolver->resolveProfile(
            'payment-method-id',
            null,
            $this->context,
        );
        $this->assertSame($globalProfile, $resolvedProfile);
    }

    public function testResolveEffectiveConfigReturnsNullWhenNoProfileExists(): void
    {
        $repository      = new StaticEntityRepository([ [], [] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $effectiveConfig = $resolver->resolveEffectiveConfig(
            'payment-method-id',
            'sales-channel-id',
            $this->context,
        );
        $this->assertNull($effectiveConfig);
    }

    public function testResolveEffectiveConfigMergesInheritFieldsWithThePluginConfiguration(): void
    {
        $profile = $this->createProfile('specific-profile-id');
        $profile->setMerchantId('inherit');
        $profile->setApiKey('overridden-api-key');
        $profile->setStatusCapture('inherit');
        $profile->setStatusRefund('overridden-refund-transition');
        $repository      = new StaticEntityRepository([ [ $profile ] ], new PaymentProfileDefinition());
        $resolver        = $this->createResolver($repository);
        $effectiveConfig = $resolver->resolveEffectiveConfig(
            'payment-method-id',
            'sales-channel-id',
            $this->context,
        );
        $this->assertNotNull($effectiveConfig);
        // PluginConfigStruct's default authorizationMethod is 'preauthorization'.
        $this->assertSame('preauthorization', $effectiveConfig->getAuthorizationMethod());
        // PluginConfigStruct's default merchantId is '' (see PluginConfigStruct's constructor defaults).
        $this->assertSame('', $effectiveConfig->getMerchantId());
        $this->assertSame('overridden-api-key', $effectiveConfig->getApiKey());
        // PluginConfigStruct's default statusCapture is 'paid'.
        $this->assertSame('paid', $effectiveConfig->getStatusCapture());
        $this->assertSame('overridden-refund-transition', $effectiveConfig->getStatusRefund());
    }

    private function createResolver(StaticEntityRepository $repository): PaymentProfileResolver
    {
        $pluginConfigFactory = new PluginConfigFactory($this->systemConfigMock, $this->requestStackMock);

        return new PaymentProfileResolver(
            $repository,
            $pluginConfigFactory,
            new PcpPaymentMethodRegistry(),
            PaymentHandlerFactory::denormalizers(),
        );
    }

    private function createProfile(string $id): PaymentProfileEntity
    {
        $profile = new PaymentProfileEntity();
        $profile->setId($id);
        $profile->setPaymentMethodId('payment-method-id');
        $profile->setTechnicalName('payone_creditcard');
        $profile->setActive(true);
        $profile->setAuthorizationMethod('inherit');
        $profile->setProvideNarrativeText(true);
        $profile->setMerchantId('inherit');
        $profile->setApiKey('inherit');
        $profile->setApiSecret('inherit');
        $profile->setStatusAppointed('inherit');
        $profile->setStatusCapture('inherit');
        $profile->setStatusPartialCapture('inherit');
        $profile->setStatusPaid('inherit');
        $profile->setStatusUnderpaid('inherit');
        $profile->setStatusCancelation('inherit');
        $profile->setStatusRefund('inherit');
        $profile->setStatusPartialRefund('inherit');
        $profile->setStatusDebit('inherit');
        $profile->setStatusReminder('inherit');
        $profile->setStatusVauthorization('inherit');
        $profile->setStatusVsettlement('inherit');
        $profile->setStatusTransfer('inherit');
        $profile->setStatusInvoice('inherit');
        $profile->setStatusFailed('inherit');

        return $profile;
    }
}
