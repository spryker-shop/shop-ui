<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use ArrayObject;
use Generator;
use Iterator;
use JsonSerializable;
use Spryker\Shared\Kernel\Transfer\AbstractTransfer;
use Stringable;

class MemoizedIncludeHasher implements MemoizedIncludeHasherInterface
{
    protected const string HASH_ALGORITHM = 'xxh3';

    protected const int HASH_LENGTH = 12;

    public function hash(string $memoizedIncludeId, mixed $subject, ?string &$unhashableValueType = null): ?string
    {
        $unhashableValueType = null;
        $normalizedSubject = $this->normalize($subject, $unhashableValueType);

        if ($unhashableValueType !== null) {
            return null;
        }

        return substr(hash(static::HASH_ALGORITHM, serialize([$memoizedIncludeId, $normalizedSubject])), 0, static::HASH_LENGTH);
    }

    protected function normalize(mixed $value, ?string &$unhashableValueType): mixed
    {
        if ($value === null || is_scalar($value)) {
            return $value;
        }

        if (is_array($value)) {
            return $this->normalizeList($value, $unhashableValueType);
        }

        return $this->normalizeObject($value, $unhashableValueType);
    }

    protected function normalizeObject(mixed $value, ?string &$unhashableValueType): mixed
    {
        if ($value instanceof AbstractTransfer) {
            return [$value::class, $this->normalize($value->toArray(true, true), $unhashableValueType)];
        }

        if ($value instanceof ArrayObject || ($value instanceof Iterator && !$value instanceof Generator)) {
            return [$value::class, $this->normalizeList(iterator_to_array($value), $unhashableValueType)];
        }

        if ($value instanceof JsonSerializable) {
            return [$value::class, $this->normalize($value->jsonSerialize(), $unhashableValueType)];
        }

        if ($value instanceof Stringable) {
            return [$value::class, (string)$value];
        }

        $unhashableValueType ??= get_debug_type($value);

        return null;
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<mixed>
     */
    protected function normalizeList(array $values, ?string &$unhashableValueType): array
    {
        foreach ($values as $key => $value) {
            $values[$key] = $this->normalize($value, $unhashableValueType);
        }

        return $values;
    }
}
