<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Symfony\Component\HttpFoundation\Request;

class DeferredIncludeResolver implements DeferredIncludeResolverInterface
{
    public const string HEADER_WANTED_HASHES = 'X-Memo-Wanted';

    public const string HEADER_VIEWPORT_HEIGHT = 'X-Viewport-Height';

    public const string DEFER_OPTION_EAGER = 'eager';

    public const string DEFER_OPTION_BATCH = 'batch';

    /**
     * @var array<string>
     */
    public const array SUPPORTED_DEFER_OPTIONS = [self::DEFER_OPTION_EAGER, self::DEFER_OPTION_BATCH];

    public const string REASON_NESTED = 'nested';

    public const string REASON_REQUEST = 'request';

    public const string REASON_BAD_SOURCE = 'bad-source';

    protected const string REASON_NO_FRAGMENT = 'no-fragment';

    protected const string REASON_NO_WIDGET = 'no-widget';

    protected const string FRAGMENT_HASH = 'hash';

    protected const string FRAGMENT_NEXT_ORDINAL = 'nextOrdinal';

    protected const string INCLUDE_KEY_FORMAT = '%s.%d';

    protected const int DEFAULT_EAGER_LIMIT = 10;

    public function __construct(
        protected DeferredIncludeRequestContextInterface $deferredIncludeRequestContext,
        protected MemoizedIncludeRequestReaderInterface $memoizedIncludeRequestReader
    ) {
    }

    public function findKeepDecision(string $hash): ?bool
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        if ($request === null) {
            return null;
        }

        $record = $this->deferredIncludeRequestContext->getRecord($request);

        if ($record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES] === null) {
            return null;
        }

        return $record[DeferredIncludeRequestContext::RECORD_FRAGMENTS] === [] && !isset($record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES][$hash]);
    }

    public function enterFragment(string $hash): void
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        if ($request === null) {
            return;
        }

        $record = $this->deferredIncludeRequestContext->getRecord($request);
        $record[DeferredIncludeRequestContext::RECORD_FRAGMENTS][] = [static::FRAGMENT_HASH => $hash, static::FRAGMENT_NEXT_ORDINAL => 0];
        $this->deferredIncludeRequestContext->saveRecord($request, $record);
    }

    public function leaveFragment(): void
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        if ($request === null) {
            return;
        }

        $record = $this->deferredIncludeRequestContext->getRecord($request);
        array_pop($record[DeferredIncludeRequestContext::RECORD_FRAGMENTS]);
        $this->deferredIncludeRequestContext->saveRecord($request, $record);
    }

    /**
     * @param array<string, mixed> $deferOptions
     */
    public function findDeferredIncludeKey(string $deferredIncludeId, array $deferOptions = [], bool $isWidgetRegistered = true): ?string
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        if ($request === null || !$this->memoizedIncludeRequestReader->isEnabled()) {
            return null;
        }

        $record = $this->deferredIncludeRequestContext->getRecord($request);
        $fragmentCount = count($record[DeferredIncludeRequestContext::RECORD_FRAGMENTS]);

        if ($fragmentCount !== 1) {
            return $this->renderAtOnce($request, $record, $deferredIncludeId, $fragmentCount === 0 ? static::REASON_NO_FRAGMENT : static::REASON_NESTED);
        }

        if (!$isWidgetRegistered) {
            return $this->renderAtOnce($request, $record, $deferredIncludeId, static::REASON_NO_WIDGET);
        }

        $record[DeferredIncludeRequestContext::RECORD_IS_REQUEST_DECIDING] = true;

        if (!$this->deferredIncludeRequestContext->isDeferringRequest($request)) {
            return $this->renderAtOnce($request, $record, $deferredIncludeId, static::REASON_REQUEST);
        }

        if (!$this->deferredIncludeRequestContext->hasSafeSourceUrl($request)) {
            return $this->renderAtOnce($request, $record, $deferredIncludeId, static::REASON_BAD_SOURCE);
        }

        return $this->decideInFragment($request, $record, $deferredIncludeId, $deferOptions);
    }

    public function isDeferred(string $includeKey): bool
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        return $request !== null && isset($this->deferredIncludeRequestContext->getRecord($request)[DeferredIncludeRequestContext::RECORD_DEFERRED_KEYS][$includeKey]);
    }

    public function hasWantedList(): bool
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        return $request !== null && $this->deferredIncludeRequestContext->getRecord($request)[DeferredIncludeRequestContext::RECORD_WANTED_HASHES] !== null;
    }

    public function getSourceUrl(): string
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();

        return $request === null ? '' : $this->deferredIncludeRequestContext->getSourceUrl($request);
    }

    public function getBatchSize(string $includeKey): int
    {
        $request = $this->deferredIncludeRequestContext->findMainRequest();
        $defaultBatchSize = $this->deferredIncludeRequestContext->getDefaultBatchSize();

        if ($request === null) {
            return $defaultBatchSize;
        }

        return $this->deferredIncludeRequestContext->getRecord($request)[DeferredIncludeRequestContext::RECORD_DEFERRED_KEYS][$includeKey] ?? $defaultBatchSize;
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $deferOptions
     */
    protected function decideInFragment(Request $request, array $record, string $deferredIncludeId, array $deferOptions): ?string
    {
        $includeKey = $this->createIncludeKey($record);
        $record[DeferredIncludeRequestContext::RECORD_FRAGMENTS][0][static::FRAGMENT_NEXT_ORDINAL]++;
        $record = $this->deferredIncludeRequestContext->noteInvalidDeferOptions($record, $deferredIncludeId, $deferOptions);
        $wantedHashes = $record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES];

        if ($wantedHashes !== null && !$this->isWantedAsRow($record)) {
            $record[DeferredIncludeRequestContext::RECORD_RESOLVED_KEYS][$includeKey] = true;

            return $this->countDecision($request, $record, $deferredIncludeId, DeferredIncludeRequestContext::INCLUDE_RESOLVED_COUNT, $includeKey);
        }

        if ($wantedHashes === null && $request->headers->has(MemoizedIncludeResolver::HEADER_HELD_HASHES)) {
            return $this->countDecision($request, $record, $deferredIncludeId, DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT, $includeKey);
        }

        $eagerLimit = $this->deferredIncludeRequestContext->readDeferOption($deferOptions, static::DEFER_OPTION_EAGER, static::DEFAULT_EAGER_LIMIT, 0);

        if (($record[DeferredIncludeRequestContext::RECORD_INCLUDES][$deferredIncludeId][DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT] ?? 0) < $eagerLimit) {
            return $this->countDecision($request, $record, $deferredIncludeId, DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT, $includeKey);
        }

        $record[DeferredIncludeRequestContext::RECORD_DEFERRED_KEYS][$includeKey] = $this->deferredIncludeRequestContext->readDeferOption(
            $deferOptions,
            static::DEFER_OPTION_BATCH,
            $this->deferredIncludeRequestContext->getDefaultBatchSize(),
            1,
        );

        return $this->countDecision($request, $record, $deferredIncludeId, DeferredIncludeRequestContext::INCLUDE_DEFERRED_COUNT, $includeKey);
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function createIncludeKey(array $record): string
    {
        $fragment = $record[DeferredIncludeRequestContext::RECORD_FRAGMENTS][0];

        return sprintf(static::INCLUDE_KEY_FORMAT, $fragment[static::FRAGMENT_HASH], $fragment[static::FRAGMENT_NEXT_ORDINAL]);
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function isWantedAsRow(array $record): bool
    {
        $fragmentHash = $record[DeferredIncludeRequestContext::RECORD_FRAGMENTS][0][static::FRAGMENT_HASH];

        return ($record[DeferredIncludeRequestContext::RECORD_WANTED_HASHES][$fragmentHash] ?? null) === DeferredIncludeRequestContext::WANTED_MODE_ROW;
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function countDecision(Request $request, array $record, string $deferredIncludeId, string $countType, string $includeKey): string
    {
        $record[DeferredIncludeRequestContext::RECORD_INCLUDES][$deferredIncludeId] ??= [
            DeferredIncludeRequestContext::INCLUDE_EAGER_COUNT => 0,
            DeferredIncludeRequestContext::INCLUDE_DEFERRED_COUNT => 0,
            DeferredIncludeRequestContext::INCLUDE_RESOLVED_COUNT => 0,
        ];
        $record[DeferredIncludeRequestContext::RECORD_INCLUDES][$deferredIncludeId][$countType]++;
        $this->deferredIncludeRequestContext->saveRecord($request, $record);

        return $includeKey;
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function renderAtOnce(Request $request, array $record, string $deferredIncludeId, string $reason): ?string
    {
        $this->deferredIncludeRequestContext->noteUndeferred($request, $record, $deferredIncludeId, $reason);

        return null;
    }
}
