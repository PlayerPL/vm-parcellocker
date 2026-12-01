# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.1.0] - 2026-12-01

### Added

- Integration trigger `plgVmOnStoreParcelLockerForOrder`, so other plugins can store the parcel locker for orders created outside the customer checkout, without using the session. See the README section "Integration API for other plugins".

### Changed

- Internal refactor: the shipment row of a confirmed order is now built and stored by a shared private method used by `plgVmConfirmedOrder` and the new trigger.
- Normal checkout behaviour is unchanged: the stored values, return values and session handling are the same. No database, settings or language changes.

## [1.0.0] - 2026-11-23

### Added

- Initial release.

[1.1.0]: https://github.com/PlayerPL/vm-parcellocker/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/PlayerPL/vm-parcellocker/releases/tag/v1.0.0
