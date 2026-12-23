# Upgrading to xml-common 4.0

## Requirements

- PHP ^8.5
- Dom\ API usage from 3.x is unchanged; 4.0 focuses on structural safety and limit configuration.

## Breaking change: structural limits on parse

`DOMDocumentFactory::fromString()` and `fromFile()` run structural limit checks after a successful parse. Documents that exceed the active profile throw:

`SimpleSAML\XML\Exception\StructuralLimitException`

Limits cover:

- total node count (elements, text nodes, etc.)
- attributes per element
- namespace declarations per element
- nesting depth
- namespaces in scope
- length of each text/CDATA node and each attribute value (not concatenated element `textContent`)

Whitespace-only text nodes (pretty-printed XML) count toward the node limit.

### Default profile

If you never call `XMLLimit::setDefault()`, the process uses `XMLLimitConfig::getDefaultXMLDefaults()`:

| Limit | Default |
|-------|---------|
| max nodes | 25_000 |
| max attributes per element | 100 |
| max xmlns declarations per element | 40 |
| max depth | 64 |
| max namespaces in scope | 64 |
| max text / attribute value length | 131_072 bytes |

Other built-in profiles:

- `XMLLimitConfig::getStrictDefaults()` — small / SAML-sized documents
- `XMLLimitConfig::getHardDefaults()` — upper-bound profile for trusted or already-bounded input
- `new XMLLimitConfig(...)` — fully custom

## What you should do

Set the profile once at application bootstrap, before any parse:

```php
use SimpleSAML\XML\Limit\XMLLimit;
use SimpleSAML\XML\Limit\XMLLimitConfig;

// SAML / untrusted input (recommended for SimpleSAMLphp and similar)
XMLLimit::setDefault(XMLLimitConfig::getStrictDefaults());

// General XML tooling (same as the library fallback)
// XMLLimit::setDefault(XMLLimitConfig::getDefaultXMLDefaults());

// Trusted or pre-bounded large documents
// XMLLimit::setDefault(XMLLimitConfig::getHardDefaults());

// Custom
// XMLLimit::setDefault(new XMLLimitConfig(
//     maxNode: 50_000,
//     maxAttribute: 150,
//     maxNsDecl: 50,
//     maxDepth: 80,
//     maxNsInScope: 80,
//     maxTextLen: 1_000_000,
// ));
```

### Optional stricter re-check after parse

```php
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\Limit\XMLLimit;
use SimpleSAML\XML\Limit\XMLLimitConfig;

$doc = DOMDocumentFactory::fromString($xml); // uses process default

XMLLimit::assertSafeXML(
    $doc->documentElement,
    XMLLimitConfig::getStrictDefaults(),
);
```

Validation is cached per document and per limit profile.
The same profile twice is a no-op; a different profile runs again.
Call XMLLimit::flushCaches() in tests if you reuse documents across limit changes.

### Libxml optionsCustom $options are still accepted

```php
DOMDocumentFactory::fromString($xml, $customOptions);
```

Defaults remain conservative (LIBXML_NONET, LIBXML_NSCLEAN, LIBXML_COMPACT, and LIBXML_NO_XXE when available).
DOCTYPE in the document body is still rejected.
Do not weaken network / XXE protections for untrusted input.

## Removed API's

| Removed | Migration |
| --- | --- |
| SimpleSAML\XML\Constants::UNBOUNDED_LIMIT | Use a finite XMLLimitConfig |
| Trait constant NAMESPACE | Rename to NS (PHP 8.6 reserved-keyword safe) |

Search your codebase:

```bash
rg 'UNBOUNDED_LIMIT|\bNAMESPACE\b' -n
```

## Exception handling

```php
use SimpleSAML\XML\DOMDocumentFactory;
use SimpleSAML\XML\Exception\StructuralLimitException;
use SimpleSAML\XML\Exception\RuntimeException;
use SimpleSAML\XML\Exception\IOException;

try {
    $doc = DOMDocumentFactory::fromString($xml);
} catch (StructuralLimitException $e) {
    // Too large / deep / wide — reject or raise limits for trusted input
} catch (RuntimeException $e) {
    // e.g. DOCTYPE rejected
} catch (IOException $e) {
    // fromFile() only
} catch (\DOMException $e) {
    // libxml parse failure
}
```

## Downstream packages

If you ship XML element providers (type: simplesamlphp-xmlprovider):

1. Require simplesamlphp/xml-common: ^4.0.

2. Run representative payloads under your chosen profile (STRICT recommended for SAML).

3. Confirm composer-xmlprovider-installer still installs your element.registry.*.php files.

Applications should call XMLLimit::setDefault(...) in their own bootstrap.
Do not rely on this library’s test bootstrap.

## Design notes

- The library remains usable for non-SAML XML.

- Limits are configurable; HARD is a profile, not a forced global ceiling.

- Explicit configs passed to assertSafeXML() do not overwrite the process default.
