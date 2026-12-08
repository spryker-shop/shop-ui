<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\Node;

use SprykerShop\Yves\ShopUi\Twig\Extension\MemoizedIncludeTwigExtension;
use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Node;

#[YieldReady]
class DeferredWidgetNode extends Node
{
    protected const string NODE_WIDGET = 'widget';

    protected const string NODE_DEFER_OPTIONS = 'defer_options';

    protected const string ATTRIBUTE_DEFERRED_INCLUDE_ID = 'deferred_include_id';

    protected const string ATTRIBUTE_WIDGET_NAMES = 'widget_names';

    /**
     * @uses \SprykerShop\Yves\ShopApplication\Plugin\Twig\WidgetTwigPlugin::TWIG_FUNCTION_NAME_WIDGET_GLOBAL_EXISTS
     */
    protected const string FUNCTION_WIDGET_GLOBAL_EXISTS = 'widgetGlobalExists';

    /**
     * @param array<string>|null $widgetNames
     */
    public function __construct(
        Node $widgetNode,
        AbstractExpression $deferOptions,
        string $deferredIncludeId,
        ?array $widgetNames,
        int $line,
        ?string $nodeTag
    ) {
        parent::__construct(
            [static::NODE_WIDGET => $widgetNode, static::NODE_DEFER_OPTIONS => $deferOptions],
            [static::ATTRIBUTE_DEFERRED_INCLUDE_ID => $deferredIncludeId, static::ATTRIBUTE_WIDGET_NAMES => $widgetNames],
            $line,
        );

        $this->tag = $nodeTag;
    }

    public function compile(Compiler $compiler): void
    {
        $extensionVariable = $compiler->getVarName();
        $includeKeyVariable = $compiler->getVarName();
        $isResolvedVariable = $compiler->getVarName();

        $compiler
            ->addDebugInfo($this)
            ->write(sprintf("\$%s = \$this->env->getExtension(\\%s::class);\n", $extensionVariable, MemoizedIncludeTwigExtension::class));
        $this->compileDeferredIncludeKey($compiler, $extensionVariable, $includeKeyVariable);
        $compiler
            ->write(sprintf("if (\$%s !== null && \$%s->getDeferredIncludeResolver()->isDeferred(\$%s)) {\n", $includeKeyVariable, $extensionVariable, $includeKeyVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getDeferredMarker(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write("} else {\n")
            ->indent()
            ->write(sprintf("\$%s = \$%s !== null && \$%s->getDeferredIncludeResolver()->hasWantedList();\n", $isResolvedVariable, $includeKeyVariable, $extensionVariable))
            ->write(sprintf("if (\$%s) {\n", $isResolvedVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getResolvedStartMarker(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write("}\n")
            ->write(sprintf("if (\$%s !== null) {\n", $includeKeyVariable))
            ->indent()
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->enterFragment(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write("}\n")
            ->write("try {\n")
            ->indent()
            ->subcompile($this->getNode(static::NODE_WIDGET))
            ->raw("\n")
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write(sprintf("if (\$%s !== null) {\n", $includeKeyVariable))
            ->indent()
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->leaveFragment();\n", $extensionVariable))
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n")
            ->write(sprintf("if (\$%s) {\n", $isResolvedVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getResolvedEndMarker(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n");
    }

    protected function compileDeferredIncludeKey(Compiler $compiler, string $extensionVariable, string $includeKeyVariable): void
    {
        $widgetNames = $this->getAttribute(static::ATTRIBUTE_WIDGET_NAMES);

        if ($widgetNames === null) {
            $compiler
                ->write(sprintf('$%s = $%s->getDeferredIncludeResolver()->findDeferredIncludeKey(', $includeKeyVariable, $extensionVariable))
                ->repr($this->getAttribute(static::ATTRIBUTE_DEFERRED_INCLUDE_ID))
                ->raw(', ')
                ->subcompile($this->getNode(static::NODE_DEFER_OPTIONS))
                ->raw(");\n");

            return;
        }

        $compiler
            ->write(sprintf('$%s = $%s->findDeferredWidgetKey(', $includeKeyVariable, $extensionVariable))
            ->repr($this->getAttribute(static::ATTRIBUTE_DEFERRED_INCLUDE_ID))
            ->raw(', ')
            ->repr($widgetNames)
            ->raw(', $this->env->getFunction(')
            ->repr(static::FUNCTION_WIDGET_GLOBAL_EXISTS)
            ->raw('), ')
            ->subcompile($this->getNode(static::NODE_DEFER_OPTIONS))
            ->raw(");\n");
    }
}
