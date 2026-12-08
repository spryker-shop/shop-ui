<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\GlobalState;

interface GlobalStateMergerInterface
{
    /**
     * @param array<string, mixed> $target
     * @param array<string, mixed> $source
     *
     * @return array<string, mixed>
     */
    public function merge(array $target, array $source): array;
}
