# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.1] - 2026-12-02

### Fixed

- `plgVmConfirmedOrder` reads the shipment method ID from the null-safe order `BT` data. An order without a `BT` object, or an order that is not an array, is handled like an unknown shipment method (the session locker is cleared and `null` is returned) instead of raising PHP warnings. No other behaviour changes.

### Changed

- English README (`README.en.md`), "Known Limitations": documents that the locker selection is not protected by a CSRF token (VirtueMart 4.8.10 does not check one when the cart changes the shipment or payment method either), and that in map mode the posted code is only sanitized, not checked against the InPost network.
- The 1.1.0 entry below now shows the actual release date.
- Polish documentation: `README.md` is now the Polish version and the English README moved to `README.en.md` with its content unchanged; the two files link to each other. `SECURITY.md` and the GitHub issue templates are bilingual (Polish first, then English). The README references in this changelog now point to `README.en.md`. The installable package is unchanged.
- `SECURITY.md`: 1.1.x is the supported and current version. 1.0.x is no longer supported; upgrade to 1.1.x, which is backward compatible.

## [1.1.0] - 2026-12-02

### Added

- Integration trigger `plgVmOnStoreParcelLockerForOrder`, so other plugins can store the parcel locker for orders created outside the customer checkout, without using the session. See the section "Integration API for other plugins" in the English README ([`README.en.md`](README.en.md#integration-api-for-other-plugins)); the Polish README ([`README.md`](README.md#api-integracji-dla-innych-wtyczek)) has the same section.

### Changed

- Internal refactor: the shipment row of a confirmed order is now built and stored by a shared private method used by `plgVmConfirmedOrder` and the new trigger.
- Normal checkout behaviour is unchanged: the stored values, return values and session handling are the same. No database, settings or language changes.

## [1.0.0] - 2026-11-23

### Added

- Initial release.

[1.1.1]: https://github.com/PlayerPL/vm-parcellocker/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/PlayerPL/vm-parcellocker/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/PlayerPL/vm-parcellocker/releases/tag/v1.0.0
