<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\Node;

use SprykerShop\Yves\ShopUi\Twig\Extension\MemoizedIncludeTwigExtension;
use Twig\Attribute\YieldReady;
use Twig\Compiler;
use Twig\Node\Node;

#[YieldReady]
class MemoizedIncludeIneligibleNoteNode extends Node
{
    protected const string ATTRIBUTE_REASON = 'reason';

    public function __construct(string $reason, int $line)
    {
        parent::__construct([], [static::ATTRIBUTE_REASON => $reason], $line);
    }

    public function compile(Compiler $compiler): void
    {
        $compiler
            ->addDebugInfo($this)
            ->write(sprintf('$this->env->getExtension(\\%s::class)->noteIneligibleInclude(', MemoizedIncludeTwigExtension::class))
            ->repr($this->getAttribute(static::ATTRIBUTE_REASON))
            ->raw(', $this->getTemplateName(), ')
            ->repr($this->getTemplateLine())
            ->raw(");\n");
    }
}
