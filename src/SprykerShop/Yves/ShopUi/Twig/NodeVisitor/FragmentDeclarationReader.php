<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\ShopUi\Twig\NodeVisitor;

use SprykerShop\Yves\ShopUi\MemoizedInclude\DeferredIncludeResolver;
use SprykerShop\Yves\ShopUi\Twig\Node\MemoizedIncludeNode;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\Unary\SpreadUnary;
use Twig\Node\Node;

class FragmentDeclarationReader implements FragmentDeclarationReaderInterface
{
    public const string DECLARATION_MODE = 'mode';

    public const string DECLARATION_SUBJECT = 'subject';

    public const string DECLARATION_DEFER_OPTIONS = 'deferOptions';

    public const string DECLARATION_LAZY_OPTIONS = 'lazyOptions';

    public const string DECLARATION_INELIGIBLE_REASON = 'ineligibleReason';

    public const string DECLARATION_VARIABLES = 'variables';

    public const string REASON_MEMO_AND_DEFER = 'memo-defer';

    public const string REASON_DEFER_OPTIONS = 'defer-options';

    public const string REASON_LAZY_WITHOUT_MEMO = 'lazy-without-memo';

    public const string REASON_LAZY_OPTIONS = 'lazy-options';

    public const string REASON_NON_CONSTANT_VARIABLES = 'non-constant-variables';

    public const string REASON_NON_CONSTANT_FRAGMENT = 'non-constant-fragment';

    public const string REASON_UNKNOWN_MODE = 'unknown-mode';

    public const string REASON_UNKNOWN_FRAGMENT_KEY = 'unknown-fragment-key';

    protected const string FRAGMENT_KEY = 'fragment';

    protected const string FRAGMENT_KEY_LAZY = 'lazy';

    /**
     * @var array<string>
     */
    protected const array FRAGMENT_MODES = [MemoizedIncludeNode::MODE_MEMO, MemoizedIncludeNode::MODE_DEFER];

    /**
     * @var array<string>
     */
    protected const array INVALID_FRAGMENT_REASONS = [
        self::REASON_NON_CONSTANT_VARIABLES,
        self::REASON_NON_CONSTANT_FRAGMENT,
        self::REASON_UNKNOWN_MODE,
        self::REASON_UNKNOWN_FRAGMENT_KEY,
    ];

    /**
     * @var array<string>
     */
    protected const array FRAGMENT_HASH_KEYS = [MemoizedIncludeNode::MODE_MEMO, MemoizedIncludeNode::MODE_DEFER, self::FRAGMENT_KEY_LAZY];

    protected const string PAIR_KEY = 'key';

    protected const string PAIR_VALUE = 'value';

    public function __construct(protected IncludeNodeReaderInterface $includeNodeReader)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDeclaration(Node $variables): ?array
    {
        if (!$variables instanceof ArrayExpression) {
            return null;
        }

        $fragmentValue = null;
        $hasOnlyConstantPairs = true;
        $strippedVariables = new ArrayExpression([], $variables->getTemplateLine());

        foreach ($variables->getKeyValuePairs() as $pair) {
            if (!$this->isConstantPair($pair)) {
                $hasOnlyConstantPairs = false;

                continue;
            }

            if ($pair[static::PAIR_KEY]->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE) !== static::FRAGMENT_KEY) {
                $strippedVariables->addElement($pair[static::PAIR_VALUE], $pair[static::PAIR_KEY]);

                continue;
            }

            $fragmentValue = $pair[static::PAIR_VALUE];
        }

        if ($fragmentValue === null) {
            return null;
        }

        $declaration = $hasOnlyConstantPairs
            ? $this->readFragmentValue($fragmentValue)
            : $this->createIneligibleDeclaration(static::REASON_NON_CONSTANT_VARIABLES);

        $declaration[static::DECLARATION_VARIABLES] = in_array($declaration[static::DECLARATION_INELIGIBLE_REASON], static::INVALID_FRAGMENT_REASONS, true)
            ? $variables
            : $this->includeNodeReader->copySourceContext($variables, $strippedVariables);

        return $declaration;
    }

    /**
     * @phpstan-assert-if-true array{key: \Twig\Node\Expression\ConstantExpression, value: \Twig\Node\Expression\AbstractExpression} $pair
     *
     * @param array<string, mixed> $pair
     */
    protected function isConstantPair(array $pair): bool
    {
        return $pair[static::PAIR_KEY] instanceof ConstantExpression
            && $pair[static::PAIR_VALUE] instanceof AbstractExpression
            && !$pair[static::PAIR_VALUE] instanceof SpreadUnary;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readFragmentValue(AbstractExpression $value): array
    {
        if ($value instanceof ConstantExpression) {
            return $this->readFragmentMode($value);
        }

        if (!$value instanceof ArrayExpression) {
            return $this->createIneligibleDeclaration(static::REASON_NON_CONSTANT_FRAGMENT);
        }

        return $this->readFragmentHash($value);
    }

    /**
     * @return array<string, mixed>
     */
    protected function readFragmentHash(ArrayExpression $value): array
    {
        $invalidHashReason = $this->findInvalidHashReason($value);

        if ($invalidHashReason !== null) {
            return $this->createIneligibleDeclaration($invalidHashReason);
        }

        $declaredModes = $this->getDeclaredModes($value);

        if (isset($declaredModes[MemoizedIncludeNode::MODE_MEMO], $declaredModes[MemoizedIncludeNode::MODE_DEFER])) {
            return $this->createIneligibleDeclaration(static::REASON_MEMO_AND_DEFER);
        }

        if (!isset($declaredModes[MemoizedIncludeNode::MODE_MEMO])) {
            return isset($declaredModes[static::FRAGMENT_KEY_LAZY])
                ? $this->createIneligibleDeclaration(static::REASON_LAZY_WITHOUT_MEMO)
                : $this->readDeferDeclaration($declaredModes[MemoizedIncludeNode::MODE_DEFER]);
        }

        return $this->readMemoDeclaration($declaredModes);
    }

    /**
     * @param array<string, \Twig\Node\Expression\AbstractExpression> $declaredModes
     *
     * @return array<string, mixed>
     */
    protected function readMemoDeclaration(array $declaredModes): array
    {
        $isHashedByArguments = $this->isConstantTrue($declaredModes[MemoizedIncludeNode::MODE_MEMO]);
        $memoMode = $isHashedByArguments ? MemoizedIncludeNode::MODE_MEMO : MemoizedIncludeNode::MODE_MEMO_SUBJECT;
        $memoSubject = $declaredModes[MemoizedIncludeNode::MODE_MEMO];

        if (!isset($declaredModes[static::FRAGMENT_KEY_LAZY])) {
            return $this->createDeclaration($memoMode, $memoSubject, null);
        }

        $lazyOptions = $this->findDeferOptions($declaredModes[static::FRAGMENT_KEY_LAZY]);

        if ($lazyOptions === null) {
            return $this->createIneligibleDeclaration(static::REASON_LAZY_OPTIONS);
        }

        return $this->createDeclaration($memoMode, $memoSubject, null, $lazyOptions);
    }

    protected function isConstantTrue(AbstractExpression $value): bool
    {
        return $value instanceof ConstantExpression && $value->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE) === true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function readDeferDeclaration(AbstractExpression $value): array
    {
        $deferOptions = $this->findDeferOptions($value);

        if ($deferOptions === null) {
            return $this->createIneligibleDeclaration(static::REASON_DEFER_OPTIONS);
        }

        return $this->createDeclaration(MemoizedIncludeNode::MODE_DEFER, null, $deferOptions);
    }

    /**
     * @return array<string, mixed>
     */
    protected function readFragmentMode(ConstantExpression $value): array
    {
        $mode = $value->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE);

        if (!in_array($mode, static::FRAGMENT_MODES, true)) {
            return $this->createIneligibleDeclaration(static::REASON_UNKNOWN_MODE);
        }

        if ($mode === MemoizedIncludeNode::MODE_DEFER) {
            return $this->createDeclaration($mode, null, $this->createDefaultDeferOptions($value));
        }

        return $this->createDeclaration($mode, null, null);
    }

    protected function findInvalidHashReason(ArrayExpression $value): ?string
    {
        $pairs = $value->getKeyValuePairs();

        if ($pairs === []) {
            return static::REASON_UNKNOWN_MODE;
        }

        foreach ($pairs as $pair) {
            if (!$this->isConstantPair($pair)) {
                return static::REASON_NON_CONSTANT_FRAGMENT;
            }

            if (!in_array($pair[static::PAIR_KEY]->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE), static::FRAGMENT_HASH_KEYS, true)) {
                return static::REASON_UNKNOWN_FRAGMENT_KEY;
            }
        }

        return null;
    }

    /**
     * @return array<string, \Twig\Node\Expression\AbstractExpression>
     */
    protected function getDeclaredModes(ArrayExpression $value): array
    {
        $declaredModes = [];

        foreach ($value->getKeyValuePairs() as $pair) {
            $declaredModes[$pair[static::PAIR_KEY]->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE)] = $pair[static::PAIR_VALUE];
        }

        return $declaredModes;
    }

    protected function findDeferOptions(AbstractExpression $value): ?ArrayExpression
    {
        if ($this->isConstantTrue($value)) {
            return $this->createDefaultDeferOptions($value);
        }

        if (!$value instanceof ArrayExpression) {
            return null;
        }

        foreach ($value->getKeyValuePairs() as $pair) {
            if (!$this->isConstantPair($pair) || !in_array($pair[static::PAIR_KEY]->getAttribute(IncludeNodeReader::ATTRIBUTE_VALUE), DeferredIncludeResolver::SUPPORTED_DEFER_OPTIONS, true)) {
                return null;
            }
        }

        return $value;
    }

    protected function createDefaultDeferOptions(AbstractExpression $value): ArrayExpression
    {
        return $this->includeNodeReader->copySourceContext($value, new ArrayExpression([], $value->getTemplateLine()));
    }

    /**
     * @return array<string, mixed>
     */
    protected function createDeclaration(
        string $mode,
        ?AbstractExpression $subject,
        ?ArrayExpression $deferOptions,
        ?ArrayExpression $lazyOptions = null
    ): array {
        return [
            static::DECLARATION_MODE => $mode,
            static::DECLARATION_SUBJECT => $subject,
            static::DECLARATION_DEFER_OPTIONS => $deferOptions,
            static::DECLARATION_LAZY_OPTIONS => $lazyOptions,
            static::DECLARATION_INELIGIBLE_REASON => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function createIneligibleDeclaration(string $reason): array
    {
        return [
            static::DECLARATION_MODE => null,
            static::DECLARATION_SUBJECT => null,
            static::DECLARATION_DEFER_OPTIONS => null,
            static::DECLARATION_LAZY_OPTIONS => null,
            static::DECLARATION_INELIGIBLE_REASON => $reason,
        ];
    }
}
