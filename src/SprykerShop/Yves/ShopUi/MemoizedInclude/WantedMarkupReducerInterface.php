<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

interface WantedMarkupReducerInterface
{
    /**
     * @param array<string> $rowHashes
     * @param array<string> $resolvedIncludeKeys
     */
    public function reduce(string $content, array $rowHashes, array $resolvedIncludeKeys): ?string;
}
