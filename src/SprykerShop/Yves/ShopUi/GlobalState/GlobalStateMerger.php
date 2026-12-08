<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\GlobalState;

class GlobalStateMerger implements GlobalStateMergerInterface
{
    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    public function merge(array $target, array $source): array
    {
        foreach ($source as $key => $value) {
            $current = $target[$key] ?? null;

            if ($this->isAssociativeArray($value) && $this->isAssociativeArray($current)) {
                $target[$key] = $this->merge($current, $value);

                continue;
            }

            $target[$key] = $value;
        }

        return $target;
    }

    protected function isAssociativeArray(mixed $value): bool
    {
        return is_array($value) && !array_is_list($value);
    }
}
