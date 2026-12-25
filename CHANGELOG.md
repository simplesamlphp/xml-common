# Changelog

## [4.0.0] - 2026-12-23

### Security / robustness

- **Structural XML limits** are applied on every document loaded through
  `DOMDocumentFactory::fromString()` / `fromFile()`.
  Limits cover node count, per-element attributes, namespace declarations,
  nesting depth, namespaces in scope, and per text-node / attribute-value length.
- Text length is enforced on **individual** text/CDATA nodes and attribute values,
  not on concatenated element `textContent` (avoids O(n²) walks and matches the
  intended threat model).
- Successful limit validation is cached **per document**. Documents and their
  limit profile are assumed not to change after validation; call
  `XMLLimit::flushCaches()` before revalidating a modified document or under new
  limits.
- DOCTYPE rejection and default libxml flags (`LIBXML_NONET`, `LIBXML_NSCLEAN`,
  `LIBXML_COMPACT`, and `LIBXML_NO_XXE` when available) remain in place.
  Callers may still pass custom `$options`; the factory does not force a fixed
  options mask beyond its documented defaults.

### Added

- `SimpleSAML\XML\Limit\XMLLimit` – walk and enforce structural limits.
- `SimpleSAML\XML\Limit\XMLLimitConfig` – configurable profiles:
  - `getStrictDefaults()` – small / SAML-sized documents
  - `getDefaultXMLDefaults()` – general-purpose default
  - `getHardDefaults()` – upper-bound profile for trusted or already-bounded input
- `SimpleSAML\XML\Exception\StructuralLimitException`
- `XMLLimit::setDefault()` / `getDefault()` / `flushCaches()` / `assertSafeXML()`

### Changed

- **PHP `^8.5`** required (unchanged from the 3.x line’s Dom\ migration baseline;
  confirm against your install).
- `DOMDocumentFactory::fromString()` / `fromFile()` call
  `XMLLimit::assertSafeXML()` after a successful parse, using the process default
  limit profile (`XMLLimit::getDefault()`).
- `XMLLimit::getDefault()` falls back to **`getDefaultXMLDefaults()`** when no
  profile has been set (not the hard profile).
- Passing an explicit config to `assertSafeXML()` no longer overwrites the global
  default.
- Test helper trait constant renamed: `NAMESPACE` → `NS` (reserved-keyword safe
  for PHP 8.6+).

### Removed

- `SimpleSAML\XML\Constants::UNBOUNDED_LIMIT` (and any reliance on “unlimited”
  structural parsing).
- Deprecated helpers removed in the 4.0 prep work (e.g. `normalizeDocument` if
  still present on your 3.x branch—verify in the final diff before release).

### Fixed

- Limit visitor no longer uses element `textContent` for max length (performance
  and correctness).
- `XMLLimitConfig` constructor validates all dimensions with
  `Assert::positiveInteger()`.
- Schema interop tests restore the previous limit profile after forcing hard
  defaults for the suite.
