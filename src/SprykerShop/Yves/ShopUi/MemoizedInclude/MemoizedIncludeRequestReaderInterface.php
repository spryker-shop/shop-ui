<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Generated\Shared\Transfer\MemoizedIncludeHashListTransfer;
use Symfony\Component\HttpFoundation\Request;

interface MemoizedIncludeRequestReaderInterface
{
    public function findMainRequest(): ?Request;

    public function markResponseExpanded(Request $request): void;

    public function isEnabled(): bool;

    public function readHashList(Request $request, string $headerName, string $overLimitConsequence): MemoizedIncludeHashListTransfer;

    /**
     * @param array<int|string> $items
     */
    public function describeList(array $items): string;
}
