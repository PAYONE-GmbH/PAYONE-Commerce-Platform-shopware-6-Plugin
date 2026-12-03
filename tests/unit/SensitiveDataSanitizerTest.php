<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Tests\Unit;

use PayoneCommercePlatform\Sdk\Models\BankAccountInformation;
use PayoneCommercePlatform\Shopware6\Integration\Security\SensitiveDataSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SensitiveDataSanitizerTest extends TestCase
{
    /**
     * Every SDK field that is logged in plain text, reviewed for SDK 1.14.0. A field is either masked by the
     * sanitizer or listed here.
     */
    private const REVIEWED_PLAIN_FIELDS =
        ''
        . ' acceptHeader account accountId action actionType address addressSelectionAtPayPal allowedPaymentActions'
        . ' amount amountOfMoney applicationData appliedExemption authorisationCode authorizationMode autoExecuteOrder'
        . ' autoRedirection avsResult bankPayoutMethodSpecificInput bnplId businessRelation cancelItems'
        . ' cancelPaymentResponse cancelType cancellationReason cancelledAmount captureOutput capturePaymentResponse'
        . ' captureReference captureTrigger card cardAcceptorId cardOnFileRecurringExpiration'
        . ' cardOnFileRecurringFrequency cardPaymentDetails cardPaymentMethodSpecificInput'
        . ' cardPaymentMethodSpecificOutput cartItemStatus category chargebackAmount checkout checkoutId checkoutStatus'
        . ' checkouts collectedAmount commerceCaseId companyInformation completePaymentMethodSpecificInput countryCode'
        . ' createDate createPaymentResponse creationDate creationDateTime creationOutput creditInformation creditorId'
        . ' currencyCode customer customerAccount customerDevice dateOfSignature deliverItems deliverType delivery'
        . ' description descriptor device displayName domainName dueDate effectiveInterestRate errorCode errorId'
        . ' errorResponse errors eventId events existingUniqueMandateReference expirationDate externalReference'
        . ' financingPaymentMethodSpecificInput financingPaymentMethodSpecificOutput firstRateDate fraudNetId'
        . ' fraudResults fundDistributions fundSplit fundSplitId fundSplits gender header href httpStatusCode id'
        . ' installmentOptionId installmentOptions integrationType invoiceData isAuthorized isCancellable isFinal'
        . ' isModifiable isRefundable items javaScriptSdkFlow lastRateAmount lastUpdated locale logoUrl mandate'
        . ' mandateReference merchantAction merchantCustomerId merchantName merchantOrigin merchantParameters'
        . ' merchantReference merchantShopDeliveryReference merchantShopReference message'
        . ' mobilePaymentMethodSpecificInput mobilePaymentMethodSpecificOutput monthlyAmount network nominalInterestRate'
        . ' numberOfCheckouts numberOfPayments openAmount order orderLineDetails orderReference orderReferences'
        . ' orderRequest orderType payPalTransactionId payment paymentChannel paymentCheckoutData paymentEventId'
        . ' paymentExecution paymentExecutionId paymentExecutionSpecificInput paymentExecutions paymentId'
        . ' paymentInformation paymentInformationId paymentIntentId paymentIntentOutput paymentLinkId paymentLinkOrder'
        . ' paymentLinkSpecificInput paymentMethod paymentMethodSpecificInput paymentMethods paymentOutput'
        . ' paymentProduct302SpecificInput paymentProduct3391SpecificInput paymentProduct3391SpecificOutput'
        . ' paymentProduct3392SpecificInput paymentProduct5002SpecificInput paymentProduct771SpecificInput'
        . ' paymentProduct771SpecificOutput paymentProduct772SpecificInput paymentProduct840SpecificInput'
        . ' paymentProduct840SpecificOutput paymentProduct900SpecificInput paymentProductId paymentReferences'
        . ' paymentResponse paymentStatus payoutOutput previousPayment productCategoryPath productCode productImageUrl'
        . ' productName productPrice productType productUrl propertyName quantity receiptNumber recurrenceType recurring'
        . ' recurringPaymentSequenceIndicator redirectData redirectPaymentMethodSpecificInput'
        . ' redirectPaymentMethodSpecificOutput redirectURL redirectionData redirectionUrl referenceNumber references'
        . ' refreshType refundOutput refundedAmount requiresApproval retryNumber return returnItems'
        . ' returnPaymentResponse returnReason returnType returnUrl schemeEci sepaDirectDebitPaymentMethodSpecificInput'
        . ' sepaDirectDebitPaymentMethodSpecificOutput shipping shoppingCart srcDpaId state status statusCategory'
        . ' statusOutput supplierId supplierReferences taxAmount taxAmountPerUnit terminalId termsUrl threeDSecure'
        . ' threeDSecureResults title totalAmount traceNumber transactionChannel transactionId type'
        . ' uniqueMandateReference unscheduledCardOnFileRequestor unscheduledCardOnFileSequenceIndicator version';

    /**
     * The sanitizer masks by field name, so a field PAYONE adds or renames would be logged in plain text
     * unnoticed. This fails for every unknown field: add it to the sanitizer if it holds personal or payment
     * data, otherwise to the list above.
     */
    public function testEverySdkFieldIsEitherMaskedOrReviewed(): void
    {
        $sanitizer = new SensitiveDataSanitizer();
        $reviewed  = array_flip(explode(' ', trim(self::REVIEWED_PLAIN_FIELDS)));
        $directory = \dirname((string) (new \ReflectionClass(BankAccountInformation::class))->getFileName());
        $unknown   = [];
        $found     = 0;

        foreach (glob($directory . '/*.php') ?: [] as $file) {
            preg_match_all("/SerializedName\\('([^']+)'\\)/", (string) file_get_contents($file), $matches);

            foreach ($matches[1] as $field) {
                ++$found;

                if ('[redacted]' !== $sanitizer->sanitize([ $field => 'x' ])[$field] && !isset($reviewed[$field])) {
                    $unknown[$field] = true;
                }
            }
        }

        self::assertGreaterThan(500, $found, 'The SDK models were not found.');
        self::assertSame([], array_keys($unknown), 'Unreviewed SDK fields would be logged in plain text.');
    }

    #[DataProvider('freeTexts')]
    public function testFreeTextIsMasked(string $text, string $expected): void
    {
        self::assertSame($expected, (new SensitiveDataSanitizer())->sanitizeString($text));
    }

    public static function freeTexts(): iterable
    {
        yield 'printed IBAN' => [ 'IBAN NL91 ABNA 0417 1640 00 is invalid', 'IBAN [redacted-iban] is invalid' ];
        yield 'printed German IBAN' => [ 'DE89 3704 0044 0532 0130 00', '[redacted-iban]' ];
        yield 'card number with dots' => [ 'card 4111.1111.1111.1111 declined', 'card [redacted-number] declined' ];
        yield 'card number glued to letters' => [ 'pan4111111111111111x', 'pan[redacted-number]x' ];
        yield 'glued card number with spaces' => [ 'pan4111 1111 1111 1111', 'pan[redacted-number]' ];
        yield 'glued card number with dashes' => [ '4111-1111-1111-1111x', '[redacted-number]x' ];
        yield 'glued card number followed by its expiry date' => [ 'card4111111111111111 12/25', 'card[redacted-number]/25' ];
        yield 'glued card number followed by its CVC' => [ 'pan4111 1111 1111 1111 123', 'pan[redacted-number]' ];
        yield 'glued card number inside a longer digit run' => [ 'ref411111111111111112345678 failed', 'ref[redacted-number] failed' ];
        yield 'long digit run ending at letters' => [ 'no 12 3456 4111111111111111x', 'no [redacted-number]x' ];
        yield 'card number followed by expiry and CVC without a gap' => [ 'card 41111111111111111229123 declined', 'card [redacted-number] declined' ];
        yield 'lower case IBAN' => [ 'iban nl91 abna 0417 1640 00 rejected', 'iban [redacted-iban] rejected' ];
        yield 'IBAN with dashes' => [ 'NL91-ABNA-0417-1640-00', '[redacted-iban]' ];
        yield 'IBAN with non-breaking spaces' => [ "DE89\u{A0}3704\u{A0}0044\u{A0}0532\u{A0}0130\u{A0}00", '[redacted-iban]' ];
        yield 'words shaped like an IBAN' => [ 'id42 from shop today', 'id42 from shop today' ];
        yield 'digit run of an identifier' => [ 'checkout a1234567890123f', 'checkout a1234567890123f' ];
        yield 'ordinary upper case words' => [ 'PAYMENT WAS REJECTED BY BANK', 'PAYMENT WAS REJECTED BY BANK' ];
    }
}
