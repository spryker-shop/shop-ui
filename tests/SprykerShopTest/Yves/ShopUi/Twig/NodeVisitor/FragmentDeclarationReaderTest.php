<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShopTest\Yves\ShopUi\Twig\NodeVisitor;

use Codeception\Test\Unit;
use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResolver;
use SprykerShop\Yves\ShopUi\Twig\Node\MemoizedIncludeNode;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\FragmentDeclarationReader;
use SprykerShop\Yves\ShopUi\Twig\NodeVisitor\IncludeNodeReader;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Variable\ContextVariable;

/**
 * Auto-generated group annotations
 *
 * @group SprykerShopTest
 * @group Yves
 * @group ShopUi
 * @group Twig
 * @group NodeVisitor
 * @group FragmentDeclarationReaderTest
 * Add your own group annotations below this line
 */
class FragmentDeclarationReaderTest extends Unit
{
    protected const string VARIABLES_KEY_FRAGMENT = 'fragment';

    protected const string FRAGMENT_KEY_LAZY = 'lazy';

    protected const string UNKNOWN_KEY = 'unknown';

    protected const string SUBJECT_VARIABLE_NAME = 'product';

    protected const int TEMPLATE_LINE = 1;

    protected const int EAGER_LIMIT = 2;

    /**
     * @dataProvider provideFragmentValues
     */
    public function testFindDeclarationReadsFragmentValue(
        AbstractExpression $fragmentValue,
        ?string $expectedMode,
        ?string $expectedIneligibleReason,
        bool $expectsDeferOptions,
        bool $expectsLazyOptions
    ): void {
        // Arrange
        $variables = $this->createArray([static::VARIABLES_KEY_FRAGMENT => $fragmentValue]);

        // Act
        $declaration = (new FragmentDeclarationReader(new IncludeNodeReader()))->findDeclaration($variables);

        // Assert
        $this->assertSame($expectedMode, $declaration[FragmentDeclarationReader::DECLARATION_MODE]);
        $this->assertSame($expectedIneligibleReason, $declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON]);
        $this->assertSame($expectsDeferOptions, $declaration[FragmentDeclarationReader::DECLARATION_DEFER_OPTIONS] instanceof ArrayExpression);
        $this->assertSame($expectsLazyOptions, $declaration[FragmentDeclarationReader::DECLARATION_LAZY_OPTIONS] instanceof ArrayExpression);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public static function provideFragmentValues(): array
    {
        $true = static::createConstant(true);

        return [
            'constant memo mode' => [static::createConstant(MemoizedIncludeNode::MODE_MEMO), MemoizedIncludeNode::MODE_MEMO, null, false, false],
            'constant defer mode' => [static::createConstant(MemoizedIncludeNode::MODE_DEFER), MemoizedIncludeNode::MODE_DEFER, null, true, false],
            'constant unknown mode' => [static::createConstant(static::UNKNOWN_KEY), null, FragmentDeclarationReader::REASON_UNKNOWN_MODE, false, false],
            'non-constant fragment' => [static::createVariable(), null, FragmentDeclarationReader::REASON_NON_CONSTANT_FRAGMENT, false, false],
            'empty hash' => [static::createArray([]), null, FragmentDeclarationReader::REASON_UNKNOWN_MODE, false, false],
            'hash with unknown key' => [static::createArray([static::UNKNOWN_KEY => $true]), null, FragmentDeclarationReader::REASON_UNKNOWN_FRAGMENT_KEY, false, false],
            'hash with memo and defer' => [static::createArray([MemoizedIncludeNode::MODE_MEMO => $true, MemoizedIncludeNode::MODE_DEFER => $true]), null, FragmentDeclarationReader::REASON_MEMO_AND_DEFER, false, false],
            'hash with lazy without memo' => [static::createArray([static::FRAGMENT_KEY_LAZY => $true]), null, FragmentDeclarationReader::REASON_LAZY_WITHOUT_MEMO, false, false],
            'hash with defer options' => [static::createArray([MemoizedIncludeNode::MODE_DEFER => static::createArray([DeferredIncludeResolver::DEFER_OPTION_EAGER => static::createConstant(static::EAGER_LIMIT)])]), MemoizedIncludeNode::MODE_DEFER, null, true, false],
            'hash with unknown defer option' => [static::createArray([MemoizedIncludeNode::MODE_DEFER => static::createArray([static::UNKNOWN_KEY => $true])]), null, FragmentDeclarationReader::REASON_DEFER_OPTIONS, false, false],
            'hash with memo by arguments' => [static::createArray([MemoizedIncludeNode::MODE_MEMO => $true]), MemoizedIncludeNode::MODE_MEMO, null, false, false],
            'hash with memo by subject' => [static::createArray([MemoizedIncludeNode::MODE_MEMO => static::createVariable()]), MemoizedIncludeNode::MODE_MEMO_SUBJECT, null, false, false],
            'hash with memo and lazy' => [static::createArray([MemoizedIncludeNode::MODE_MEMO => $true, static::FRAGMENT_KEY_LAZY => $true]), MemoizedIncludeNode::MODE_MEMO, null, false, true],
            'hash with memo and invalid lazy options' => [static::createArray([MemoizedIncludeNode::MODE_MEMO => $true, static::FRAGMENT_KEY_LAZY => static::createConstant(static::UNKNOWN_KEY)]), null, FragmentDeclarationReader::REASON_LAZY_OPTIONS, false, false],
        ];
    }

    public function testFindDeclarationReturnsNonConstantVariablesReasonWhenAnotherVariableIsNotConstant(): void
    {
        // Arrange
        $variables = $this->createArray([static::VARIABLES_KEY_FRAGMENT => static::createConstant(MemoizedIncludeNode::MODE_MEMO)]);
        $variables->addElement(static::createVariable(), static::createVariable());

        // Act
        $declaration = (new FragmentDeclarationReader(new IncludeNodeReader()))->findDeclaration($variables);

        // Assert
        $this->assertSame(FragmentDeclarationReader::REASON_NON_CONSTANT_VARIABLES, $declaration[FragmentDeclarationReader::DECLARATION_INELIGIBLE_REASON]);
    }

    /**
     * @param array<string, \Twig\Node\Expression\AbstractExpression> $elements
     */
    protected static function createArray(array $elements): ArrayExpression
    {
        $arrayExpression = new ArrayExpression([], static::TEMPLATE_LINE);

        foreach ($elements as $key => $value) {
            $arrayExpression->addElement($value, static::createConstant($key));
        }

        return $arrayExpression;
    }

    protected static function createConstant(string|int|bool $value): ConstantExpression
    {
        return new ConstantExpression($value, static::TEMPLATE_LINE);
    }

    protected static function createVariable(): ContextVariable
    {
        return new ContextVariable(static::SUBJECT_VARIABLE_NAME, static::TEMPLATE_LINE);
    }
}
