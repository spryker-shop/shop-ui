<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

interface MemoizedIncludeHasherInterface
{
    public function hash(string $memoizedIncludeId, mixed $subject, ?string &$unhashableValueType = null): ?string;
}
