<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\MemoizedInclude;

use Spryker\Client\Store\StoreClientInterface;
use Spryker\Shared\Log\LoggerTrait;
use SprykerShop\Yves\ShopUi\Dependency\Client\ShopUiToLocaleClientInterface;
use SprykerShop\Yves\ShopUi\ShopUiConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Twig\Node\Nodes;

class MemoizedIncludeResolver implements MemoizedIncludeResolverInterface
{
    use LoggerTrait;

    public const string HEADER_HELD_HASHES = 'X-Memo-Held';

    protected const string CACHE_CONTROL_DIRECTIVE_NO_STORE = 'no-store';

    public const string HEADER_DEBUG = 'X-Memo-Debug';

    protected const string REQUEST_ATTRIBUTE_RECORD = '_shop_ui_memoized_include_record';

    protected const string RECORD_HELD_HASHES = 'heldHashes';

    protected const string RECORD_HELD_DESCRIPTION = 'heldDescription';

    protected const string RECORD_PAGE_CONTEXT = 'pageContext';

    protected const string RECORD_INCLUDES = 'includes';

    protected const string RECORD_NOTES = 'notes';

    protected const string INCLUDE_KEPT_COUNT = 'keptCount';

    protected const string INCLUDE_RENDERED_COUNT = 'renderedCount';

    protected const string INCLUDE_RENDERED_HASHES = 'renderedHashes';

    protected const string INCLUDE_LAZY_COUNT = 'lazyCount';

    protected const string NOTE_UNHASHABLE = 'unhashable';

    protected const string NOTE_INELIGIBLE = 'ineligible';

    protected const string NOTE_FORMAT = '%s:%d (%s)';

    protected const string HELD_LIST_OVER_LIMIT_CONSEQUENCE = 'every memoized include is rendered in full. The page holds more fragments than one request header can list.';

    public function __construct(
        protected MemoizedIncludeHasherInterface $memoizedIncludeHasher,
        protected MemoizedIncludeRequestReaderInterface $memoizedIncludeRequestReader,
        protected ShopUiConfig $shopUiConfig,
        protected DeferredIncludeResolverInterface $deferredIncludeResolver,
        protected LazyFragmentResolverInterface $lazyFragmentResolver,
        protected DeferredIncludeResponseExpanderInterface $deferredIncludeResponseExpander,
        protected StoreClientInterface $storeClient,
        protected ShopUiToLocaleClientInterface $localeClient
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->memoizedIncludeRequestReader->isEnabled();
    }

    public function hash(string $includeId, mixed $subject, string $templateName, int $line): ?string
    {
        if (!$this->isEnabled()) {
            return null;
        }

        $unhashableValueType = null;
        $hash = $this->memoizedIncludeHasher->hash($includeId, [$subject, $this->getPageContext()], $unhashableValueType);

        if ($hash !== null) {
            return $hash;
        }

        $this->recordUnhashableInclude($includeId, $templateName, $line, (string)$unhashableValueType);

        return null;
    }

    public function isKept(string $includeId, string $hash): bool
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return false;
        }

        $record = $this->getRecord($request);
        $isKept = $this->deferredIncludeResolver->findKeepDecision($hash) ?? isset($record[static::RECORD_HELD_HASHES][$hash]);
        $request->attributes->set(static::REQUEST_ATTRIBUTE_RECORD, $this->addDecision($record, $includeId, $hash, $isKept));

        return $isKept;
    }

    /**
     * @param array<string, mixed> $lazyOptions
     */
    public function isLazy(string $includeId, string $hash, array $lazyOptions): bool
    {
        $request = $this->findMainRequest();

        if ($request === null || !$this->lazyFragmentResolver->isLazyFragment($includeId, $hash, $lazyOptions)) {
            return false;
        }

        $record = $this->addIncludeRecord($this->getRecord($request), $includeId);
        $record[static::RECORD_INCLUDES][$includeId][static::INCLUDE_LAZY_COUNT]++;
        $request->attributes->set(static::REQUEST_ATTRIBUTE_RECORD, $record);

        return true;
    }

    public function noteIneligibleInclude(string $reason, string $templateName, int $line): void
    {
        if (!$this->isEnabled() || !$this->shopUiConfig->isMemoizedIncludeDebugHeaderEnabled()) {
            return;
        }

        $this->addNote(static::NOTE_INELIGIBLE, sprintf(static::NOTE_FORMAT, $templateName, $line, $reason));
    }

    public function enableForRequest(RequestEvent $requestEvent): void
    {
        if (!$requestEvent->isMainRequest()) {
            return;
        }

        $this->memoizedIncludeRequestReader->markResponseExpanded($requestEvent->getRequest());
    }

    public function expandResponse(ResponseEvent $responseEvent): void
    {
        if (!$responseEvent->isMainRequest()) {
            return;
        }

        $request = $responseEvent->getRequest();
        $response = $responseEvent->getResponse();
        $record = $request->attributes->get(static::REQUEST_ATTRIBUTE_RECORD);

        if ($record === null) {
            $this->warnAboutUnsupportedTwig($request);

            return;
        }

        if ($record[static::RECORD_INCLUDES] !== []) {
            $response->setVary([static::HEADER_HELD_HASHES, DeferredIncludeResolver::HEADER_WANTED_HASHES], false);
            $this->deferredIncludeResponseExpander->expandResponse($request, $response);
            $this->preventSharedCaching($request, $response);
        }

        if (!$this->shopUiConfig->isMemoizedIncludeDebugHeaderEnabled()) {
            return;
        }

        $response->headers->set(static::HEADER_DEBUG, $this->describeRecord($record, $request));
    }

    protected function preventSharedCaching(Request $request, Response $response): void
    {
        if (!$request->headers->has(static::HEADER_HELD_HASHES) && !$request->headers->has(DeferredIncludeResolver::HEADER_WANTED_HASHES)) {
            return;
        }

        $response->setPrivate();
        $response->headers->addCacheControlDirective(static::CACHE_CONTROL_DIRECTIVE_NO_STORE);
    }

    protected function warnAboutUnsupportedTwig(Request $request): void
    {
        if (!$this->isEnabled() || class_exists(Nodes::class)) {
            return;
        }

        $this->getLogger()->warning(sprintf(
            'The request to "%s" rendered every `fragment` key as an unused variable: memoized and deferred includes need '
            . 'twig/twig 3.15 or later, and the installed twig/twig has no %s class. Upgrade twig/twig to 3.15 or later.',
            $request->getPathInfo(),
            Nodes::class,
        ));
    }

    protected function findMainRequest(): ?Request
    {
        return $this->memoizedIncludeRequestReader->findMainRequest();
    }

    /**
     * @return array<string>
     */
    protected function getPageContext(): array
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return $this->readPageContext();
        }

        $record = $this->getRecord($request);

        if ($record[static::RECORD_PAGE_CONTEXT] !== null) {
            return $record[static::RECORD_PAGE_CONTEXT];
        }

        $record[static::RECORD_PAGE_CONTEXT] = $this->readPageContext();
        $request->attributes->set(static::REQUEST_ATTRIBUTE_RECORD, $record);

        return $record[static::RECORD_PAGE_CONTEXT];
    }

    /**
     * @return array<string>
     */
    protected function readPageContext(): array
    {
        return [(string)$this->storeClient->getCurrentStore()->getName(), $this->localeClient->getCurrentLocale()];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getRecord(Request $request): array
    {
        return $request->attributes->get(static::REQUEST_ATTRIBUTE_RECORD) ?? $this->createRecord($request);
    }

    /**
     * @return array<string, mixed>
     */
    protected function createRecord(Request $request): array
    {
        $heldHashListTransfer = $this->memoizedIncludeRequestReader->readHashList($request, static::HEADER_HELD_HASHES, static::HELD_LIST_OVER_LIMIT_CONSEQUENCE);

        return [
            static::RECORD_HELD_HASHES => array_fill_keys($heldHashListTransfer->getHashes(), true),
            static::RECORD_HELD_DESCRIPTION => $heldHashListTransfer->getDescriptionOrFail(),
            static::RECORD_PAGE_CONTEXT => null,
            static::RECORD_INCLUDES => [],
            static::RECORD_NOTES => [static::NOTE_UNHASHABLE => [], static::NOTE_INELIGIBLE => []],
        ];
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return array<string, mixed>
     */
    protected function addDecision(array $record, string $includeId, string $hash, bool $isKept): array
    {
        $record = $this->addIncludeRecord($record, $includeId);

        if ($isKept) {
            $record[static::RECORD_INCLUDES][$includeId][static::INCLUDE_KEPT_COUNT]++;

            return $record;
        }

        $record[static::RECORD_INCLUDES][$includeId][static::INCLUDE_RENDERED_COUNT]++;

        if ($this->shopUiConfig->isMemoizedIncludeDebugHeaderEnabled()) {
            $record[static::RECORD_INCLUDES][$includeId][static::INCLUDE_RENDERED_HASHES][] = $hash;
        }

        return $record;
    }

    /**
     * @param array<string, mixed> $record
     *
     * @return array<string, mixed>
     */
    protected function addIncludeRecord(array $record, string $includeId): array
    {
        $record[static::RECORD_INCLUDES][$includeId] ??= [
            static::INCLUDE_KEPT_COUNT => 0,
            static::INCLUDE_RENDERED_COUNT => 0,
            static::INCLUDE_RENDERED_HASHES => [],
            static::INCLUDE_LAZY_COUNT => 0,
        ];

        return $record;
    }

    protected function recordUnhashableInclude(string $includeId, string $templateName, int $line, string $valueType): void
    {
        if (!$this->addNote(static::NOTE_UNHASHABLE, sprintf(static::NOTE_FORMAT, $templateName, $line, $valueType))) {
            return;
        }

        $this->getLogger()->warning(sprintf(
            'The memoized include of "%s" in %s:%d is rendered on every request: its hash subject holds a value of type '
            . '"%s", which exposes no value to hash. Name what the markup depends on with scalars, arrays or transfers '
            . 'in its `fragment: { memo: [...] }` key.',
            $includeId,
            $templateName,
            $line,
            $valueType,
        ));
    }

    protected function addNote(string $noteType, string $note): bool
    {
        $request = $this->findMainRequest();

        if ($request === null) {
            return true;
        }

        $record = $this->getRecord($request);

        if (isset($record[static::RECORD_NOTES][$noteType][$note])) {
            return false;
        }

        $record[static::RECORD_NOTES][$noteType][$note] = true;
        $request->attributes->set(static::REQUEST_ATTRIBUTE_RECORD, $record);

        return true;
    }

    /**
     * @param array<string, mixed> $record
     */
    protected function describeRecord(array $record, Request $request): string
    {
        $descriptions = [sprintf('held=%s', $record[static::RECORD_HELD_DESCRIPTION])];

        foreach ($record[static::RECORD_INCLUDES] as $includeId => $decisions) {
            $descriptions[] = $this->describeDecisions($includeId, $decisions);
        }

        foreach ($record[static::RECORD_NOTES] as $noteType => $notes) {
            if ($notes === []) {
                continue;
            }

            $descriptions[] = sprintf('%s=%s', $noteType, $this->memoizedIncludeRequestReader->describeList(array_keys($notes)));
        }

        return implode('; ', array_merge($descriptions, $this->deferredIncludeResponseExpander->describeRecord($request)));
    }

    /**
     * @param array<string, mixed> $decisions
     */
    protected function describeDecisions(string $includeId, array $decisions): string
    {
        $renderedHashes = $decisions[static::INCLUDE_RENDERED_HASHES];
        $description = sprintf('%s kept=%d rendered=%d', $includeId, $decisions[static::INCLUDE_KEPT_COUNT], $decisions[static::INCLUDE_RENDERED_COUNT]);

        if ($decisions[static::INCLUDE_LAZY_COUNT] > 0) {
            $description = sprintf('%s lazy=%d', $description, $decisions[static::INCLUDE_LAZY_COUNT]);
        }

        if ($renderedHashes === []) {
            return $description;
        }

        return sprintf('%s [%s]', $description, $this->memoizedIncludeRequestReader->describeList($renderedHashes));
    }
}
