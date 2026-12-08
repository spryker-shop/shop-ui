<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

interface LazyFragmentResolverInterface
{
    /**
     * @param array<string, mixed> $lazyOptions
     */
    public function isLazyFragment(string $includeId, string $hash, array $lazyOptions = []): bool;
}
