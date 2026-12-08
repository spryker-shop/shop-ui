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
use Twig\Node\IncludeNode;

#[YieldReady]
class MemoizedIncludeNode extends IncludeNode
{
    public const string MODE_MEMO = 'memo';

    public const string MODE_MEMO_SUBJECT = 'memo-subject';

    public const string MODE_DEFER = 'defer';

    protected const string ATTRIBUTE_INCLUDE_ID = 'memoized_include_id';

    protected const string ATTRIBUTE_MODE = 'memoized_include_mode';

    protected const string ATTRIBUTE_IGNORE_MISSING = 'ignore_missing';

    protected const string NODE_MEMO_SUBJECT = 'memo_subject';

    protected const string NODE_DEFER_OPTIONS = 'defer_options';

    protected const string NODE_LAZY_OPTIONS = 'lazy_options';

    public function __construct(
        AbstractExpression $templateExpression,
        AbstractExpression $variables,
        bool $ignoreMissing,
        int $line,
        string $includeId,
        string $mode,
        ?AbstractExpression $memoSubject,
        ?AbstractExpression $loadingOptions,
        ?string $nodeTag
    ) {
        parent::__construct($templateExpression, $variables, true, $ignoreMissing, $line);

        $this->tag = $nodeTag;

        $this->setAttribute(static::ATTRIBUTE_INCLUDE_ID, $includeId);
        $this->setAttribute(static::ATTRIBUTE_MODE, $mode);

        if ($memoSubject !== null) {
            $this->setNode(static::NODE_MEMO_SUBJECT, $memoSubject);
        }

        if ($loadingOptions !== null) {
            $this->setNode($mode === static::MODE_DEFER ? static::NODE_DEFER_OPTIONS : static::NODE_LAZY_OPTIONS, $loadingOptions);
        }
    }

    public function compile(Compiler $compiler): void
    {
        $compiler->addDebugInfo($this);
        $templateVariable = $compiler->getVarName();

        if (!$this->getAttribute(static::ATTRIBUTE_IGNORE_MISSING)) {
            $compiler->write(sprintf('$%s = ', $templateVariable));
            $this->addGetTemplate($compiler);
            $compiler->raw(";\n");
            $this->compileRendering($compiler, $templateVariable);

            return;
        }

        $compiler
            ->write("try {\n")
            ->indent()
            ->write(sprintf('$%s = ', $templateVariable));
        $this->addGetTemplate($compiler);
        $compiler
            ->raw(";\n")
            ->outdent()
            ->write("} catch (LoaderError \$e) {\n")
            ->indent()
            ->write(sprintf("\$%s = null;\n", $templateVariable))
            ->outdent()
            ->write("}\n")
            ->write(sprintf("if (\$%s) {\n", $templateVariable))
            ->indent();
        $this->compileRendering($compiler, $templateVariable);
        $compiler
            ->outdent()
            ->write("}\n");
    }

    protected function compileRendering(Compiler $compiler, string $templateVariable): void
    {
        $argumentsVariable = $compiler->getVarName();
        $extensionVariable = $compiler->getVarName();

        $this->compileArgumentsAssignment($compiler, $argumentsVariable);
        $compiler->write(sprintf("\$%s = \$this->env->getExtension(\\%s::class);\n", $extensionVariable, MemoizedIncludeTwigExtension::class));

        if ($this->getAttribute(static::ATTRIBUTE_MODE) === static::MODE_DEFER) {
            $this->compileDeferrableRendering($compiler, $templateVariable, $argumentsVariable, $extensionVariable);

            return;
        }

        $this->compileMemoizedRendering($compiler, $templateVariable, $argumentsVariable, $extensionVariable);
    }

    protected function compileMemoizedRendering(
        Compiler $compiler,
        string $templateVariable,
        string $argumentsVariable,
        string $extensionVariable
    ): void {
        $includeId = $this->getAttribute(static::ATTRIBUTE_INCLUDE_ID);
        $hashVariable = $compiler->getVarName();

        $compiler
            ->write(sprintf('$%s = $%s->isEnabled() ? $%s->hash(', $hashVariable, $extensionVariable, $extensionVariable))
            ->repr($includeId)
            ->raw(', ');
        $this->compileHashSubject($compiler, $argumentsVariable);
        $compiler
            ->raw(', $this->getTemplateName(), ')
            ->repr($this->getTemplateLine())
            ->raw(") : null;\n")
            ->write(sprintf("if (\$%s === null) {\n", $hashVariable))
            ->indent()
            ->write('');
        $this->compileTemplateYield($compiler, $templateVariable, $argumentsVariable);
        $compiler->outdent();
        $this->compileLazyMarker($compiler, $extensionVariable, $hashVariable);
        $compiler
            ->write(sprintf('} elseif ($%s->isKept(', $extensionVariable))
            ->repr($includeId)
            ->raw(sprintf(", \$%s)) {\n", $hashVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getKeepMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent()
            ->write("} else {\n")
            ->indent()
            ->write(sprintf("yield \$%s->getStartMarker(\$%s);\n", $extensionVariable, $hashVariable));
        $this->compileFragmentRendering($compiler, $templateVariable, $argumentsVariable, $extensionVariable, $hashVariable);
        $compiler
            ->write(sprintf("yield \$%s->getEndMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent()
            ->write("}\n");
    }

    protected function compileLazyMarker(Compiler $compiler, string $extensionVariable, string $hashVariable): void
    {
        if (!$this->hasNode(static::NODE_LAZY_OPTIONS)) {
            return;
        }

        $compiler
            ->write(sprintf('} elseif ($%s->isLazy(', $extensionVariable))
            ->repr($this->getAttribute(static::ATTRIBUTE_INCLUDE_ID))
            ->raw(sprintf(', $%s, ', $hashVariable))
            ->subcompile($this->getNode(static::NODE_LAZY_OPTIONS))
            ->raw(")) {\n")
            ->indent()
            ->write(sprintf("yield \$%s->getLazyMarker(\$%s);\n", $extensionVariable, $hashVariable))
            ->outdent();
    }

    protected function isArgumentsEvaluationDeferred(): bool
    {
        return $this->hasNode(static::NODE_MEMO_SUBJECT) || $this->getAttribute(static::ATTRIBUTE_MODE) === static::MODE_DEFER;
    }

    protected function compileArgumentsAssignment(Compiler $compiler, string $argumentsVariable): void
    {
        if ($this->isArgumentsEvaluationDeferred()) {
            $compiler->write(sprintf("\$%s = null;\n", $argumentsVariable));

            return;
        }

        $compiler->write(sprintf('$%s = ', $argumentsVariable));
        $this->addTemplateArguments($compiler);
        $compiler->raw(";\n");
    }

    protected function compileTemplateYield(Compiler $compiler, string $templateVariable, string $argumentsVariable): void
    {
        $compiler->raw(sprintf('yield from $%s->unwrap()->yield(', $templateVariable));

        if ($this->isArgumentsEvaluationDeferred()) {
            $compiler->raw(sprintf('$%s ??= ', $argumentsVariable));
            $this->addTemplateArguments($compiler);
            $compiler->raw(");\n");

            return;
        }

        $compiler->raw(sprintf("\$%s);\n", $argumentsVariable));
    }

    protected function compileHashSubject(Compiler $compiler, string $argumentsVariable): void
    {
        if (!$this->hasNode(static::NODE_MEMO_SUBJECT)) {
            $compiler->raw(sprintf('$%s', $argumentsVariable));

            return;
        }

        $compiler->subcompile($this->getNode(static::NODE_MEMO_SUBJECT));
    }

    protected function compileDeferrableRendering(
        Compiler $compiler,
        string $templateVariable,
        string $argumentsVariable,
        string $extensionVariable
    ): void {
        $includeKeyVariable = $compiler->getVarName();

        $compiler
            ->write(sprintf('$%s = $%s->getDeferredIncludeResolver()->findDeferredIncludeKey(', $includeKeyVariable, $extensionVariable))
            ->repr($this->getAttribute(static::ATTRIBUTE_INCLUDE_ID))
            ->raw(', ')
            ->subcompile($this->getNode(static::NODE_DEFER_OPTIONS))
            ->raw(");\n")
            ->write(sprintf("if (\$%s === null) {\n", $includeKeyVariable))
            ->indent()
            ->write('');
        $this->compileTemplateYield($compiler, $templateVariable, $argumentsVariable);
        $compiler
            ->outdent()
            ->write(sprintf("} elseif (\$%s->getDeferredIncludeResolver()->isDeferred(\$%s)) {\n", $extensionVariable, $includeKeyVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getDeferredMarker(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write(sprintf("} elseif (\$%s->getDeferredIncludeResolver()->hasWantedList()) {\n", $extensionVariable))
            ->indent()
            ->write(sprintf("yield \$%s->getResolvedStartMarker(\$%s);\n", $extensionVariable, $includeKeyVariable));
        $this->compileFragmentRendering($compiler, $templateVariable, $argumentsVariable, $extensionVariable, $includeKeyVariable);
        $compiler
            ->write(sprintf("yield \$%s->getResolvedEndMarker(\$%s);\n", $extensionVariable, $includeKeyVariable))
            ->outdent()
            ->write("} else {\n")
            ->indent();
        $this->compileFragmentRendering($compiler, $templateVariable, $argumentsVariable, $extensionVariable, $includeKeyVariable);
        $compiler
            ->outdent()
            ->write("}\n");
    }

    protected function compileFragmentRendering(
        Compiler $compiler,
        string $templateVariable,
        string $argumentsVariable,
        string $extensionVariable,
        string $fragmentKeyVariable
    ): void {
        $compiler
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->enterFragment(\$%s);\n", $extensionVariable, $fragmentKeyVariable))
            ->write("try {\n")
            ->indent()
            ->write('');
        $this->compileTemplateYield($compiler, $templateVariable, $argumentsVariable);
        $compiler
            ->outdent()
            ->write("} finally {\n")
            ->indent()
            ->write(sprintf("\$%s->getDeferredIncludeResolver()->leaveFragment();\n", $extensionVariable))
            ->outdent()
            ->write("}\n");
    }
}
