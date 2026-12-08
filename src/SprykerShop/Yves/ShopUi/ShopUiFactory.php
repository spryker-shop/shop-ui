<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi;

use Spryker\Client\Store\StoreClientInterface;
use Spryker\Service\Container\ContainerInterface;
use Spryker\Shared\Twig\TwigExtension;
use Spryker\Shared\Twig\TwigFunctionProvider;
use Spryker\Yves\Kernel\AbstractFactory;
use Spryker\Yves\Kernel\Widget\WidgetContainerRegistry;
use Spryker\Yves\Kernel\Widget\WidgetContainerRegistryInterface;
use SprykerShop\Yves\ShopUi\Dependency\Client\ShopUiToLocaleClientInterface;
use SprykerShop\Yves\ShopUi\Dependency\Client\ShopUiToTwigClientInterface;
use SprykerShop\Yves\ShopUi\Dependency\Service\ShopUiToUtilNumberServiceInterface;
use SprykerShop\Yves\ShopUi\Dependency\Service\ShopUiToUtilSanitizeXssServiceInterface;
use SprykerShop\Yves\ShopUi\Extender\GlobalStateTwigExtender;
use SprykerShop\Yves\ShopUi\Extender\GlobalStateTwigExtenderInterface;
use SprykerShop\Yves\ShopUi\Extender\NumberFormatterTwigExtender;
use SprykerShop\Yves\ShopUi\Extender\NumberFormatterTwigExtenderInterface;
use SprykerShop\Yves\ShopUi\Filter\NumberFormatterTwigFilterFactory;
use SprykerShop\Yves\ShopUi\Filter\NumberFormatterTwigFilterFactoryInterface;
use SprykerShop\Yves\ShopUi\Form\Type\Extension\SanitizeXssTypeExtension;
use SprykerShop\Yves\ShopUi\GlobalState\GlobalStateMerger;
use SprykerShop\Yves\ShopUi\GlobalState\GlobalStateMergerInterface;
use SprykerShop\Yves\ShopUi\GlobalState\GlobalStateStorage;
use SprykerShop\Yves\ShopUi\GlobalState\GlobalStateStorageInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeRequestContext;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeRequestContextInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResolver;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResolverInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResponseExpander;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResponseExpanderInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\LazyFragmentResolver;
use SprykerShop\Yves\ShopUi\MemoizedInclude\LazyFragmentResolverInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeHasher;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeHasherInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeRequestReader;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeRequestReaderInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeResolver;
use SprykerShop\Yves\ShopUi\MemoizedInclude\MemoizedIncludeResolverInterface;
use SprykerShop\Yves\ShopUi\MemoizedInclude\WantedMarkupReducer;
use SprykerShop\Yves\ShopUi\MemoizedInclude\WantedMarkupReducerInterface;
use SprykerShop\Yves\ShopUi\Twig\Assets\AssetsUrlProvider;
use SprykerShop\Yves\ShopUi\Twig\Assets\AssetsUrlProviderInterface;
use SprykerShop\Yves\ShopUi\Twig\ConfigurationValuesTwigFunctionProvider;
use SprykerShop\Yves\ShopUi\Twig\ConfigurationValueTwigFunctionProvider;
use SprykerShop\Yves\ShopUi\Twig\Extension\MemoizedIncludeTwigExtension;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\FragmentDeclarationReader;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\FragmentDeclarationReaderInterface;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\IncludeNodeReader;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\IncludeNodeReaderInterface;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\MemoizedIncludeNodeVisitor;
use SprykerShop\Yves\ShopUi\Twig\ShopUiTwigExtension;
use SprykerShop\Yves\ShopUi\TwigFunction\NumberFormatterTwigFunctionFactory;
use SprykerShop\Yves\ShopUi\TwigFunction\NumberFormatterTwigFunctionFactoryInterface;
use Symfony\Component\Form\FormTypeExtensionInterface;
use Twig\Extension\ExtensionInterface;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\TwigFunction;

/**
 * @method \SprykerShop\Yves\ShopUi\ShopUiConfig getConfig()
 */
class ShopUiFactory extends AbstractFactory
{
    public function createShopUiTwigExtension(): TwigExtension
    {
        return new ShopUiTwigExtension(
            $this->getLocaleClient(),
            $this->getConfig(),
            $this->createAssetsUrlProvider(),
        );
    }

    public function createAssetsUrlProvider(): AssetsUrlProviderInterface
    {
        return new AssetsUrlProvider(
            $this->getConfig(),
            $this->getTwigClient(),
            $this->getStoreClient(),
        );
    }

    public function createNumberFormatterTwigExtender(): NumberFormatterTwigExtenderInterface
    {
        return new NumberFormatterTwigExtender(
            $this->createNumberFormatterTwigFilterFactory(),
            $this->createNumberFormatterTwigFunctionFactory(),
        );
    }

    public function createGlobalStateTwigExtender(ContainerInterface $container): GlobalStateTwigExtenderInterface
    {
        return new GlobalStateTwigExtender($this->createGlobalStateStorage($container));
    }

    public function createGlobalStateStorage(ContainerInterface $container): GlobalStateStorageInterface
    {
        return new GlobalStateStorage(
            $container,
            $this->createGlobalStateMerger(),
            $this->getConfig(),
        );
    }

    public function createGlobalStateMerger(): GlobalStateMergerInterface
    {
        return new GlobalStateMerger();
    }

    public function createMemoizedIncludeTwigExtension(ContainerInterface $container): ExtensionInterface
    {
        return new MemoizedIncludeTwigExtension(
            $this->createMemoizedIncludeResolver($container),
            $this->createDeferredIncludeResolver($container),
            $this->createMemoizedIncludeNodeVisitor(),
            $this->createWidgetContainerRegistry(),
        );
    }

    public function createMemoizedIncludeResolver(ContainerInterface $container): MemoizedIncludeResolverInterface
    {
        return new MemoizedIncludeResolver(
            $this->createMemoizedIncludeHasher(),
            $this->createMemoizedIncludeRequestReader($container),
            $this->getConfig(),
            $this->createDeferredIncludeResolver($container),
            $this->createLazyFragmentResolver($container),
            $this->createDeferredIncludeResponseExpander($container),
            $this->getStoreClient(),
            $this->getLocaleClient(),
        );
    }

    public function createDeferredIncludeResolver(ContainerInterface $container): DeferredIncludeResolverInterface
    {
        return new DeferredIncludeResolver(
            $this->createDeferredIncludeRequestContext($container),
            $this->createMemoizedIncludeRequestReader($container),
        );
    }

    public function createLazyFragmentResolver(ContainerInterface $container): LazyFragmentResolverInterface
    {
        return new LazyFragmentResolver(
            $this->createDeferredIncludeRequestContext($container),
            $this->createMemoizedIncludeRequestReader($container),
        );
    }

    public function createDeferredIncludeResponseExpander(ContainerInterface $container): DeferredIncludeResponseExpanderInterface
    {
        return new DeferredIncludeResponseExpander(
            $this->createDeferredIncludeRequestContext($container),
            $this->createWantedMarkupReducer(),
            $this->createMemoizedIncludeRequestReader($container),
        );
    }

    public function createDeferredIncludeRequestContext(ContainerInterface $container): DeferredIncludeRequestContextInterface
    {
        return new DeferredIncludeRequestContext(
            $this->createMemoizedIncludeRequestReader($container),
            $this->getConfig(),
        );
    }

    public function createMemoizedIncludeRequestReader(ContainerInterface $container): MemoizedIncludeRequestReaderInterface
    {
        return new MemoizedIncludeRequestReader($container);
    }

    public function createWantedMarkupReducer(): WantedMarkupReducerInterface
    {
        return new WantedMarkupReducer();
    }

    public function createMemoizedIncludeHasher(): MemoizedIncludeHasherInterface
    {
        return new MemoizedIncludeHasher();
    }

    public function createMemoizedIncludeNodeVisitor(): NodeVisitorInterface
    {
        return new MemoizedIncludeNodeVisitor(
            $this->createFragmentDeclarationReader(),
            $this->createIncludeNodeReader(),
        );
    }

    public function createFragmentDeclarationReader(): FragmentDeclarationReaderInterface
    {
        return new FragmentDeclarationReader($this->createIncludeNodeReader());
    }

    public function createIncludeNodeReader(): IncludeNodeReaderInterface
    {
        return new IncludeNodeReader();
    }

    public function createWidgetContainerRegistry(): WidgetContainerRegistryInterface
    {
        return new WidgetContainerRegistry();
    }

    public function createNumberFormatterTwigFilterFactory(): NumberFormatterTwigFilterFactoryInterface
    {
        return new NumberFormatterTwigFilterFactory(
            $this->getUtilNumberService(),
        );
    }

    public function createNumberFormatterTwigFunctionFactory(): NumberFormatterTwigFunctionFactoryInterface
    {
        return new NumberFormatterTwigFunctionFactory(
            $this->getUtilNumberService(),
        );
    }

    public function createSanitizeXssTypeExtension(): FormTypeExtensionInterface
    {
        return new SanitizeXssTypeExtension($this->getUtilSanitizeXssService());
    }

    public function getTwigClient(): ShopUiToTwigClientInterface
    {
        return $this->getProvidedDependency(ShopUiDependencyProvider::CLIENT_TWIG);
    }

    public function getLocaleClient(): ShopUiToLocaleClientInterface
    {
        return $this->getProvidedDependency(ShopUiDependencyProvider::CLIENT_LOCALE);
    }

    public function getStoreClient(): StoreClientInterface
    {
        return $this->getProvidedDependency(ShopUiDependencyProvider::CLIENT_STORE);
    }

    public function getUtilNumberService(): ShopUiToUtilNumberServiceInterface
    {
        return $this->getProvidedDependency(ShopUiDependencyProvider::SERVICE_UTIL_NUMBER);
    }

    public function getUtilSanitizeXssService(): ShopUiToUtilSanitizeXssServiceInterface
    {
        return $this->getProvidedDependency(ShopUiDependencyProvider::SERVICE_UTIL_SANITIZE_XSS);
    }

    public function createConfigurationValueTwigFunctionProvider(): TwigFunctionProvider
    {
        return new ConfigurationValueTwigFunctionProvider(
            $this->getConfig(),
        );
    }

    public function createConfigurationValueTwigFunction(): TwigFunction
    {
        $functionProvider = $this->createConfigurationValueTwigFunctionProvider();

        return new TwigFunction(
            $functionProvider->getFunctionName(),
            $functionProvider->getFunction(),
            $functionProvider->getOptions(),
        );
    }

    public function createConfigurationValuesTwigFunctionProvider(): TwigFunctionProvider
    {
        return new ConfigurationValuesTwigFunctionProvider(
            $this->getConfig(),
        );
    }

    public function createConfigurationValuesTwigFunction(): TwigFunction
    {
        $functionProvider = $this->createConfigurationValuesTwigFunctionProvider();

        return new TwigFunction(
            $functionProvider->getFunctionName(),
            $functionProvider->getFunction(),
            $functionProvider->getOptions(),
        );
    }
}
