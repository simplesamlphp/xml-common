<?php

declare(strict_types=1);

namespace SimpleSAML\XMLSchema\Type;

use SimpleSAML\XML\Assert\Assert;
use SimpleSAML\XML\Limit\XMLLimit;
use SimpleSAML\XMLSchema\Exception\SchemaViolationException;
use SimpleSAML\XMLSchema\Type\Interface\ListTypeInterface;

/**
 * @package simplesaml/xml-common
 */
class EntitiesValue extends TokenValue implements ListTypeInterface
{
    public const string SCHEMA_TYPE = 'ENTITIES';


    /**
     * Validate the value.
     *
     * @param string $value
     * @throws \SimpleSAML\XMLSchema\Exception\SchemaViolationException on failure
     */
    protected function validateValue(string $value): void
    {
        // Note: value must already be sanitized before validating
        Assert::validEntities($this->sanitizeValue($value), SchemaViolationException::class);
    }


    /**
     * Convert this xs:ENTITIES to an array of xs:ENTITY items
     *
     * @return array<\SimpleSAML\XMLSchema\Type\EntityValue>
     */
    public function toArray(): array
    {
        $limits = XMLLimit::getDefault();
        $value = $this->getValue();

        // Technically the size of a string is not limited in XML, but we enforce a sane number
        Assert::maxLength($value, $limits->maxTextLen);
        $tokens = explode(' ', $value, $limits->maxNode);
        return array_map([EntityValue::class, 'fromString'], $tokens);
    }
}
