<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileDefinition;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileEntity;
use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileSecretCriteriaSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Field;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\ApiAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\Event\EntitySearchedEvent;
use Shopware\Core\Framework\DataAbstractionLayer\Exception\ApiProtectionException;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Query\ScoreQuery;

class PaymentProfileSecretsTest extends TestCase
{
    public function testSecretsAreWriteOnlyForTheAdminApi(): void
    {
        $fields = [];

        /** @var FieldCollection $collection */
        $collection = (new \ReflectionMethod(PaymentProfileDefinition::class, 'defineFields'))
            ->invoke(new PaymentProfileDefinition());

        foreach ($collection as $field) {
            \assert($field instanceof Field);
            $fields[$field->getPropertyName()] = $field->is(ApiAware::class);
        }

        // Shopware's API encoders drop fields without ApiAware from every response; writes still work.
        self::assertFalse($fields['apiSecret']);
        self::assertFalse($fields['testApiSecret']);
        self::assertTrue($fields['apiKey']);
        self::assertTrue($fields['apiSecretStored']);
        self::assertTrue($fields['testApiSecretStored']);
    }

    public function testTheAdminOnlyLearnsWhetherAProfileHasItsOwnSecret(): void
    {
        $profile = new PaymentProfileEntity();
        $profile->setApiSecret('own-secret');

        $json = $profile->jsonSerialize();

        self::assertTrue($json['apiSecretStored']);
        self::assertFalse($json['testApiSecretStored']);
        self::assertArrayNotHasKey('apiSecret', $json);
        self::assertArrayNotHasKey('testApiSecret', $json);
    }

    public function testASecretCannotBeReadThroughTheScoreOfAQuery(): void
    {
        $subscriber = new PaymentProfileSecretCriteriaSubscriber();
        $search     = static fn (string|null $scoreField): EntitySearchedEvent => new EntitySearchedEvent(
            (new Criteria())->addQuery(new ScoreQuery(new EqualsFilter('active', true), 1, $scoreField)),
            new PaymentProfileDefinition(),
            Context::createDefaultContext(),
        );

        // Allowed: no score field, or one the API may read anyway.
        $subscriber->rejectSecretScoreFields($search(null));
        $subscriber->rejectSecretScoreFields($search('technicalName'));

        foreach ([ 'apiSecret', 'testApiSecret', 'payone_commerce_platform_payment_profile.apiSecret' ] as $accessor) {
            try {
                $subscriber->rejectSecretScoreFields($search($accessor));
                self::fail('The core multiplies the score with this field and returns it.');
            } catch (ApiProtectionException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
