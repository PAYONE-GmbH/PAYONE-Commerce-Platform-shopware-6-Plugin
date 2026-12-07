<?php

declare(strict_types=1);

namespace PayoneCommercePlatform\Shopware6\Integration\Serialization;

use Symfony\Component\Serializer\Encoder\DecoderInterface;
use Symfony\Component\Serializer\Encoder\JsonDecode;
use Symfony\Component\Serializer\Encoder\JsonEncode;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\SerializerInterface;

final readonly class JsonSerializer
{
    public function __construct(
        private SerializerInterface $serializer,
        private DecoderInterface $decoder,
    ) {
    }

    public function encode(mixed $data): string
    {
        // Preserve the representation used by existing operation hashes, including whole floats.
        return $this->serializer->serialize(
            $data,
            JsonEncoder::FORMAT,
            [ JsonEncode::OPTIONS => JSON_THROW_ON_ERROR ],
        );
    }

    /** @return array<array-key, mixed> */
    public function decodeArray(string $json, int $depth = 32): array
    {
        /** @var mixed $data */
        $data = $this->decoder->decode(
            $json,
            JsonEncoder::FORMAT,
            [
                JsonDecode::ASSOCIATIVE     => true,
                JsonDecode::RECURSION_DEPTH => $depth,
                JsonDecode::OPTIONS         => JSON_THROW_ON_ERROR,
            ],
        );

        if (!is_array($data)) {
            throw new NotNormalizableValueException('Expected a JSON object or array.');
        }

        return $data;
    }

    /**
     * @template TObject of object
     * @param class-string<TObject> $type
     * @return TObject
     */
    public function deserialize(
        string $json,
        string $type,
        int $depth = 32,
    ): object {
        /** @var mixed $result */
        $result = $this->serializer->deserialize(
            $json,
            $type,
            JsonEncoder::FORMAT,
            [
                JsonDecode::ASSOCIATIVE     => true,
                JsonDecode::RECURSION_DEPTH => $depth,
                JsonDecode::OPTIONS         => JSON_THROW_ON_ERROR,
            ],
        );

        if (!$result instanceof $type) {
            throw new NotNormalizableValueException('Unexpected JSON document type.');
        }

        return $result;
    }
}
