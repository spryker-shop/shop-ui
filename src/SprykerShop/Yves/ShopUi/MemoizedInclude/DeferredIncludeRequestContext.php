<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use SprykerShop\Yves\ShopUi\ShopUiConfig;
use Symfony\Component\HttpFoundation\Request;

class DeferredIncludeRequestContext implements DeferredIncludeRequestContextInterface
{
    public const string RECORD_WANTED_HASHES = 'wantedHashes';

    public const string RECORD_WANTED_DESCRIPTION = 'wantedDescription';

    public const string RECORD_FRAGMENTS = 'fragments';

    public const string RECORD_IS_REQUEST_DECIDING = 'isRequestDeciding';

    public const string RECORD_INCLUDES = 'includes';

    public const string RECORD_UNDEFERRED = 'undeferred';

    public const string RECORD_DEFERRED_KEYS = 'deferredKeys';

    public const string RECORD_RESOLVED_KEYS = 'resolvedKeys';

    public const string RECORD_INVALID_DEFER_OPTIONS = 'invalidDeferOptions';

    public const string RECORD_LAZY_INCLUDES = 'lazyIncludes';

    public const string RECORD_VIEWPORT_DESCRIPTION = 'viewportDescription';

    public const string INCLUDE_EAGER_COUNT = 'eager';

    public const string INCLUDE_DEFERRED_COUNT = 'deferred';

    public const string INCLUDE_RESOLVED_COUNT = 'resolved';

    public const string INCLUDE_LAZY_COUNT = 'lazy';

    public const string INCLUDE_EAGER_LIMIT = 'eagerLimit';

    public const string WANTED_MODE_ROW = 'row';

    public const string WANTED_MODE_BLOCKS = 'blocks';

    protected const string REQUEST_ATTRIBUTE_RECORD = '_shop_ui_deferred_include_record';

    protected const string WANTED_ROW_SUFFIX = ':row';

    protected const string WANTED_DESCRIPTION_NONE = 'none';

    protected const string WANTED_LIST_OVER_LIMIT_CONSEQUENCE = 'no deferred include is resolved. Lower ShopUiConfig::getDeferredIncludeBatchSize().';

    protected const string VIEWPORT_HEIGHT_PATTERN = '/^[1-9]\d{0,4}\z/';

    protected const string VIEWPORT_DESCRIPTION_NONE = 'none';

    protected const string VIEWPORT_DESCRIPTION_INVALID = 'invalid';

    protected const string SOURCE_URL_PATTERN = '#^/(?![/\\\\])(?!.*--)[^>\s]*\z#';

    protected const string UNDEFERRED_NOTE_FORMAT = '%s (%s)';

    protected const string INVALID_DEFER_OPTION_NOTE_FORMAT = '%s (%s: %s)';

    public function __construct(
        protected MemoizedIncludeRequestReaderInterface $memoizedIncludeRequestReader,
        protected ShopUiConfig $shopUiConfig
    ) {
    }

    public function findMainRequest(): ?Request
    {
        return $this->memoizedIncludeRequestReader->findMainRequest();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findRecord(Request $request): ?array
    {
        return $request->attributes->get(static::REQUEST_ATTRIBUTE_RECORD);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRecord(Request $request): array
    {
        $record = $this->findRecord($request);

        if ($record !== null) {
            return $record;
        }

        $record = $this->createRecord($request);
        $this->saveRecord($request, $record);

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     */
    public function saveRecord(Request $request, array $record): void
    {
        $request->attributes->set(static::REQUEST_ATTRIBUTE_RECORD, $record);
    }

    public function isDeferringRequest(Request $request): bool
    {
        return $request->isMethod(Request::METHOD_GET)
            && ($request->isXmlHttpRequest()
                || $request->headers->has(MemoizedIncludeResolver::HEADER_HELD_HASHES)
                || $request->headers->has(DeferredIncludeResolver::HEADER_WANTED_HASHES));
    }

    public function getSourceUrl(Request $request): string
    {
        $queryString = $request->getQueryString();

        return $request->getBaseUrl() . $request->getPathInfo() . ($queryString === null ? '' : '?' . $queryString);
    }

    public function hasSafeSourceUrl(Request $request): bool
    {
        return (bool)preg_match(static::SOURCE_URL_PATTERN, $this->getSourceUrl($request));
    }

    public function findViewportHeight(Request $request): ?int
    {
        $header = (string)$request->headers->get(DeferredIncludeResolver::HEADER_VIEWPORT_HEIGHT, '');

        return preg_match(static::VIEWPORT_HEIGHT_PATTERN, $header) ? (int)$header : null;
    }

    /**
     * @param array<string, mixed> $deferOptions
     */
    public function readDeferOption(array $deferOptions, string $optionName, int $defaultValue, int $minimumValue): int
    {
        $value = $deferOptions[$optionName] ?? null;

        if (!is_numeric($value)) {
            return $defaultValue;
        }

        return max($minimumValue, (int)$value);
    }

    public function getDefaultBatchSize(): int
    {
        return max(1, $this->shopUiConfig->getDeferredIncludeBatchSize());
    }

    /**
     * @param array<string, mixed> $record
     * @param array<string, mixed> $deferOptions
     *
     * @return array<string, mixed>
     */
    public function noteInvalidDeferOptions(array $record, string $deferredIncludeId, array $deferOptions): array
    {
        foreach ($deferOptions as $optionName => $value) {
            if ($value === null || is_numeric($value)) {
                continue;
            }

            $record[static::RECORD_INVALID_DEFER_OPTIONS][sprintf(static::INVALID_DEFER_OPTION_NOTE_FORMAT, $deferredIncludeId, $optionName, get_debug_type($value))] = true;
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     */
    public function noteUndeferred(Request $request, array $record, string $deferredIncludeId, string $reason): void
    {
        $record[static::RECORD_UNDEFERRED][sprintf(static::UNDEFERRED_NOTE_FORMAT, $deferredIncludeId, $reason)] = true;
        $this->saveRecord($request, $record);
    }

    /**
     * @return array<string, mixed>
     */
    protected function createRecord(Request $request): array
    {
        $record = [
            static::RECORD_WANTED_HASHES => null,
            static::RECORD_WANTED_DESCRIPTION => static::WANTED_DESCRIPTION_NONE,
            static::RECORD_FRAGMENTS => [],
            static::RECORD_IS_REQUEST_DECIDING => false,
            static::RECORD_INCLUDES => [],
            static::RECORD_UNDEFERRED => [],
            static::RECORD_DEFERRED_KEYS => [],
            static::RECORD_RESOLVED_KEYS => [],
            static::RECORD_INVALID_DEFER_OPTIONS => [],
            static::RECORD_LAZY_INCLUDES => [],
            static::RECORD_VIEWPORT_DESCRIPTION => $this->describeViewportHeight($request),
        ];

        if ((string)$request->headers->get(DeferredIncludeResolver::HEADER_WANTED_HASHES, '') === '') {
            return $record;
        }

        $wantedHashListTransfer = $this->memoizedIncludeRequestReader->readHashList(
            $request,
            DeferredIncludeResolver::HEADER_WANTED_HASHES,
            static::WANTED_LIST_OVER_LIMIT_CONSEQUENCE,
        );
        $record[static::RECORD_WANTED_HASHES] = $this->mapWantedModes($wantedHashListTransfer->getHashes());
        $record[static::RECORD_WANTED_DESCRIPTION] = $wantedHashListTransfer->getDescriptionOrFail();

        return $record;
    }

    /**
     * @param array<string> $wantedHashes
     *
     * @return array<string, string>
     */
    protected function mapWantedModes(array $wantedHashes): array
    {
        $wantedModes = [];

        foreach ($wantedHashes as $wantedHash) {
            if (!str_ends_with($wantedHash, static::WANTED_ROW_SUFFIX)) {
                $wantedModes[$wantedHash] = static::WANTED_MODE_BLOCKS;

                continue;
            }

            $wantedModes[substr($wantedHash, 0, -strlen(static::WANTED_ROW_SUFFIX))] ??= static::WANTED_MODE_ROW;
        }

        return $wantedModes;
    }

    protected function describeViewportHeight(Request $request): string
    {
        if (!$request->headers->has(DeferredIncludeResolver::HEADER_VIEWPORT_HEIGHT)) {
            return static::VIEWPORT_DESCRIPTION_NONE;
        }

        return (string)($this->findViewportHeight($request) ?? static::VIEWPORT_DESCRIPTION_INVALID);
    }
}
