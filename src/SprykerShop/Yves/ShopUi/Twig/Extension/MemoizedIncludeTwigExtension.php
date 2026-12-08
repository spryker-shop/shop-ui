<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\Extension;

use Spryker\Yves\Kernel\Widget\WidgetContainerRegistryInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResolverInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeMarker;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeResolverInterface;
use Twig\Extension\AbstractExtension;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\TwigFunction;

class MemoizedIncludeTwigExtension extends AbstractExtension
{
    public function __construct(
        protected MemoizedIncludeResolverInterface $memoizedIncludeResolver,
        protected DeferredIncludeResolverInterface $deferredIncludeResolver,
        protected NodeVisitorInterface $memoizedIncludeNodeVisitor,
        protected WidgetContainerRegistryInterface $widgetContainerRegistry
    ) {
    }

    /**
     * @return array<\Twig\NodeVisitor\NodeVisitorInterface>
     */
    public function getNodeVisitors(): array
    {
        return [$this->memoizedIncludeNodeVisitor];
    }

    public function getDeferredIncludeResolver(): DeferredIncludeResolverInterface
    {
        return $this->deferredIncludeResolver;
    }

    public function isEnabled(): bool
    {
        return $this->memoizedIncludeResolver->isEnabled();
    }

    public function hash(string $includeId, mixed $subject, string $templateName, int $line): ?string
    {
        return $this->memoizedIncludeResolver->hash($includeId, $subject, $templateName, $line);
    }

    public function isKept(string $includeId, string $hash): bool
    {
        return $this->memoizedIncludeResolver->isKept($includeId, $hash);
    }

    /**
     * @param array<string, mixed> $lazyOptions
     */
    public function isLazy(string $includeId, string $hash, array $lazyOptions = []): bool
    {
        return $this->memoizedIncludeResolver->isLazy($includeId, $hash, $lazyOptions);
    }

    public function getLazyMarker(string $hash): string
    {
        return sprintf(
            MemoizedIncludeMarker::LAZY,
            $hash,
            $this->deferredIncludeResolver->getBatchSize($hash),
            $this->deferredIncludeResolver->getSourceUrl(),
        );
    }

    public function noteIneligibleInclude(string $reason, string $templateName, int $line): void
    {
        $this->memoizedIncludeResolver->noteIneligibleInclude($reason, $templateName, $line);
    }

    public function getStartMarker(string $hash): string
    {
        return sprintf(MemoizedIncludeMarker::START, $hash);
    }

    public function getEndMarker(string $hash): string
    {
        return sprintf(MemoizedIncludeMarker::END, $hash);
    }

    public function getKeepMarker(string $hash): string
    {
        return sprintf(MemoizedIncludeMarker::KEEP, $hash);
    }

    /**
     * @param array<string> $widgetNames
     * @param array<string, mixed> $deferOptions
     */
    public function findDeferredWidgetKey(
        string $deferredIncludeId,
        array $widgetNames,
        ?TwigFunction $globalWidgetExistsFunction,
        array $deferOptions = []
    ): ?string {
        if (!$this->isEnabled()) {
            return null;
        }

        return $this->deferredIncludeResolver->findDeferredIncludeKey(
            $deferredIncludeId,
            $deferOptions,
            $this->hasRegisteredWidget($widgetNames, $globalWidgetExistsFunction),
        );
    }

    public function getDeferredMarker(string $includeKey): string
    {
        return sprintf(
            MemoizedIncludeMarker::DEFERRED,
            $includeKey,
            $this->deferredIncludeResolver->getBatchSize($includeKey),
            $this->deferredIncludeResolver->getSourceUrl(),
        );
    }

    public function getResolvedStartMarker(string $includeKey): string
    {
        return sprintf(MemoizedIncludeMarker::RESOLVED_START, $includeKey);
    }

    public function getResolvedEndMarker(string $includeKey): string
    {
        return sprintf(MemoizedIncludeMarker::RESOLVED_END, $includeKey);
    }

    /**
     * @param array<string> $widgetNames
     */
    protected function hasRegisteredWidget(array $widgetNames, ?TwigFunction $globalWidgetExistsFunction): bool
    {
        $globalWidgetExistsCallable = $globalWidgetExistsFunction?->getCallable();

        if (!is_callable($globalWidgetExistsCallable)) {
            return true;
        }

        $widgetContainer = $this->widgetContainerRegistry->getLastAdded();

        foreach ($widgetNames as $widgetName) {
            if (($widgetContainer !== null && $widgetContainer->hasWidget($widgetName)) || $globalWidgetExistsCallable($widgetName)) {
                return true;
            }
        }

        return false;
    }
}
