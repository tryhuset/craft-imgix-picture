# Craft Imgix Picture Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/) and this project adheres to [Semantic Versioning](http://semver.org/).

## 3.0.7 - 2026-12-08
### Fixed
- Live preview and templates no longer crash when `getTag()`, `getArray()` or `getPreload()` get an image asset without a volume (temporary upload in a draft) or in a volume without an Imgix domain. They now return `null`.

## 3.0.6 - 2026-12-08
### Fixed
- The control panel no longer crashes (`UrlBuilder must be passed a string domain`) when an image asset has no volume (temporary upload, e.g. in a draft) or sits in a volume without an Imgix domain. Craft's own thumbnail is used instead.

## 3.0.5 - 2026-06-04
### Security
- Updated transitive dependencies to resolve Dependabot alerts (`twig/twig`, `symfony/mime`, `symfony/mailer`, `symfony/yaml`, `symfony/dom-crawler`, `symfony/polyfill-intl-idn`). Bumped `craftcms/cms` to 5.10.5 to allow patched `twig/twig` 3.27.1.

## 1.0.0 - 2021-06-04
### Added
- Initial release
