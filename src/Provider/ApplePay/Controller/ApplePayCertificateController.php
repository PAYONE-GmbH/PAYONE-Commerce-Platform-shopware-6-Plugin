<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Provider\ApplePay\Controller;

use PayoneCommercePlatform\Shopware6\Core\Content\PaymentProfile\PaymentProfileCollection;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateException;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\ApplePayCertificateStore;
use PayoneCommercePlatform\Shopware6\Provider\ApplePay\PaymentMethod\ApplePayPaymentMethod;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Upload and status of the Apple Pay merchant identity certificate. No route returns certificate or key.
 */
#[Route(
    path: '/api/_action/payone-commerce-platform/apple-pay-certificate/{profileId}',
    requirements: [ 'profileId' => '[0-9a-f]{32}' ],
    defaults: [ '_routeScope' => [ 'api' ] ],
)]
final readonly class ApplePayCertificateController
{
    /** @param EntityRepository<PaymentProfileCollection> $paymentProfileRepository */
    public function __construct(
        private EntityRepository $paymentProfileRepository,
        private ApplePayCertificateStore $certificates,
        private Filesystem $filesystem,
    ) {
    }

    #[Route(
        path: '',
        name: 'api.action.payone_commerce_platform.apple_pay_certificate.status',
        methods: [ 'GET' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:read' ] ],
    )]
    public function status(string $profileId, Context $context): JsonResponse
    {
        return $this->forApplePayProfile($profileId, $context, fn (): JsonResponse => $this->statusResponse($profileId));
    }

    #[Route(
        path: '/certificate',
        name: 'api.action.payone_commerce_platform.apple_pay_certificate.upload_certificate',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:update' ] ],
    )]
    public function uploadCertificate(string $profileId, Request $request, Context $context): JsonResponse
    {
        return $this->forApplePayProfile($profileId, $context, function () use ($profileId, $request): JsonResponse {
            $this->certificates->saveCertificate($profileId, $this->uploadedContent($request, 'pem', 'certificateNotPem'));

            return $this->statusResponse($profileId);
        });
    }

    #[Route(
        path: '/private-key',
        name: 'api.action.payone_commerce_platform.apple_pay_certificate.upload_private_key',
        methods: [ 'POST' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:update' ] ],
    )]
    public function uploadPrivateKey(string $profileId, Request $request, Context $context): JsonResponse
    {
        return $this->forApplePayProfile($profileId, $context, function () use ($profileId, $request): JsonResponse {
            $this->certificates->savePrivateKey(
                $profileId,
                $this->uploadedContent($request, 'key', 'privateKeyNotKey'),
                $request->request->getString('passphrase'),
            );

            return $this->statusResponse($profileId);
        });
    }

    #[Route(
        path: '/{type}',
        name: 'api.action.payone_commerce_platform.apple_pay_certificate.delete',
        requirements: [ 'type' => 'certificate|private-key' ],
        methods: [ 'DELETE' ],
        defaults: [ '_acl' => [ 'payone_commerce_platform_payment_profile:update' ] ],
    )]
    public function delete(string $profileId, string $type, Context $context): JsonResponse
    {
        return $this->forApplePayProfile($profileId, $context, function () use ($profileId, $type): JsonResponse {
            $this->certificates->delete($profileId, 'certificate' === $type ? 'certificate' : 'privateKey');

            return $this->statusResponse($profileId);
        });
    }

    /** @param callable(): JsonResponse $action */
    private function forApplePayProfile(string $profileId, Context $context, callable $action): JsonResponse
    {
        $profile = $this->paymentProfileRepository->search(new Criteria([ $profileId ]), $context)->getEntities()->first();

        if (null === $profile || ApplePayPaymentMethod::UUID !== $profile->getPaymentMethodId()) {
            return new JsonResponse([ 'error' => 'notFound' ], 404);
        }

        try {
            return $action();
        } catch (ApplePayCertificateException $error) {
            return new JsonResponse([ 'error' => $error->getMessage() ], 400);
        }
    }

    /**
     * The profile accepts the certificate only as .pem and the private key only as .key file.
     */
    private function uploadedContent(Request $request, string $extension, string $wrongTypeError): string
    {
        $file = $request->files->get('file');

        if (!$file instanceof UploadedFile || !$file->isValid()) {
            throw new ApplePayCertificateException('invalidFile');
        }

        if (strtolower(pathinfo($file->getClientOriginalName(), \PATHINFO_EXTENSION)) !== $extension) {
            $this->filesystem->remove($file->getPathname());

            throw new ApplePayCertificateException($wrongTypeError);
        }
        try {
            return $this->filesystem->readFile($file->getPathname());
        } catch (IOException) {
            throw new ApplePayCertificateException('invalidFile');
        } finally {
            $this->filesystem->remove($file->getPathname());
        }
    }

    private function statusResponse(string $profileId): JsonResponse
    {
        return new JsonResponse($this->certificates->status($profileId));
    }
}
