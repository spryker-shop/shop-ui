<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpFoundation\Request;

interface DeferredIncludeRequestContextInterface
{
    public function findMainRequest(): ?Request;

    /**
     * @return array<string, mixed>|null
     */
    public function findRecord(Request $request): ?array;

    /**
     * @return array<string, mixed>
     */
    public function getRecord(Request $request): array;

    /**
     * @param array<string, mixed> $record
     */
    public function saveRecord(Request $request, array $record): void;

    public function isDeferringRequest(Request $request): bool;

    public function getSourceUrl(Request $request): string;

    public function hasSafeSourceUrl(Request $request): bool;

    public function findViewportHeight(Request $request): ?int;

    /**
     * @param array<string, mixed> $deferOptions
     */
    public function readDeferOption(array $deferOptions, string $optionName, int $defaultValue, int $minimumValue): int;

    public function getDefaultBatchSize(): int;

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $deferOptions
     *
     * @return array<string, mixed>
     */
    public function noteInvalidDeferOptions(array $record, string $deferredIncludeId, array $deferOptions): array;

    /**
     * @param array<string, mixed> $record
     */
    public function noteUndeferred(Request $request, array $record, string $deferredIncludeId, string $reason): void;
}
