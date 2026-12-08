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
class MemoizedWidgetNode extends Node
{
    protected const string NODE_WIDGET = 'widget';

    protected const string NODE_MEMO_SUBJECT = 'memo_subject';

    protected const string ATTRIBUTE_MEMOIZED_WIDGET_ID = 'memoized_widget_id';

    public function __construct(
        Node $widgetNode,
        AbstractExpression $memoSubject,
        string $memoizedWidgetId,
        int $line,
        ?string $nodeTag
    ) {
        parent::__construct(
            [static::NODE_WIDGET => $widgetNode, static::NODE_MEMO_SUBJECT => $memoSubject],
            [static::ATTRIBUTE_MEMOIZED_WIDGET_ID => $memoizedWidgetId],
            $line,
        );

        $this->tag = $nodeTag;
    }

    public function compile(Compiler $compiler): void
    {
        $extensionVariable = $compiler->getVarName();
        $hashVariable = $compiler->getVarName();
        $memoizedWidgetId = $this->getAttribute(static::ATTRIBUTE_MEMOIZED_WIDGET_ID);

        $compiler
            ->addDebugInfo($this)
            ->write(sprintf("\$%s = \$this->env->getExtension(\\%s::class);\n", $extensionVariable, MemoizedIncludeTwigExtension::class))
            ->write(sprintf('$%s = $%s->isEnabled() ? $%s->hash(', $hashVariable, $extensionVariable, $extensionVariable))
            ->repr($memoizedWidgetId)
            ->raw(', ')
            ->subcompile($this->getNode(static::NODE_MEMO_SUBJECT))
            ->raw(', $this->getTemplateName(), ')
            ->repr($this->getTemplateLine())
            ->raw(") : null;\n")
            ->write(sprintf('if ($%s !== null && $%s->isKept(', $hashVariable, $extensionVariable))
            ->repr($memoizedWidgetId)
            ->raw(sprintf(", \$%s)) {\n", $hashVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getKeepMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent()
            ->write("} else {\n")
            ->indent()
            ->write(sprintf("if (\$%s !== null) {\n", $hashVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getStartMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->enterFragment(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent()
            ->write("}\n")
            ->write("try {\n")
            ->indent();
        $this->compileWidget($compiler);
        $compiler
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write(sprintf("if (\$%s !== null) {\n", $hashVariable))
            ->indent()
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->leaveFragment();\n", $extensionVariable))
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n")
            ->write(sprintf("if (\$%s !== null) {\n", $hashVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getEndMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent()
            ->write("}\n")
            ->outdent()
            ->write("}\n");
    }

    protected function compileWidget(Compiler $compiler): void
    {
        $compiler
            ->subcompile($this->getNode(static::NODE_WIDGET))
            ->raw("\n");
    }
}
