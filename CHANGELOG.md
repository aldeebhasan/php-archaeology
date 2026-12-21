# Changelog

All notable changes to this project are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- `excavate` is about 3x faster: it blames 8 files at once and reads file contents in batches.

### Fixed
- The test suite passes with git 2.50+, which prints UTC dates as `Z`.
- CI on PHP 8.5 with the lowest dependencies: phpstan 2.1.40 is now the minimum dev version.

## [1.0.0]

First release: `init`, `excavate`, `report`, `fossils` and `serve`, with Laravel and Symfony presets, JSON output, `--fail-above` and baselines.

[Unreleased]: https://github.com/aldeebhasan/php-archaeology/compare/1.0.0...HEAD
[1.0.0]: https://github.com/aldeebhasan/php-archaeology/releases/tag/1.0.0
