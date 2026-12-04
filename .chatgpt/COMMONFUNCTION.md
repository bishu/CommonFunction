# CommonFunction — ChatGPT development instructions

Reviewed 2026-12-04 against main (ad9da144c809ba902c5cc6d6bb155f34ace6a742). This is a public repository: keep all guidance generic and never include private consumer details, data, credentials or source.

## Source and documentation branches

- main: authoritative PHP code, composer.json, tests and package README.
- chatgpt-docs: ChatGPT-specific development guidance and non-sensitive notes. Do not merge stale snapshots into main automatically or release from this branch.
- Read current main README.md, composer.json and relevant src/ files before implementing. Check current tags and the consuming application's actual dependency lock; historical README version statements alone are not authoritative.

## Architecture and contribution

Composer package bishu/common-function provides global reusable functions for PHP/PHPMaker 2026. PHP requirement in composer.json is >=8.2; verify actual dependency platform constraints too (Monolog ^3.0 and endroid/qr-code ^6.0 at review). Composer file autoload covers Internal, String, Validation, Api, Image, Network, Logging, Session, Captcha, Payment and Html under src/. Keep application-specific queries, routes, authentication, business logic, configuration and data in the respective consumer. Never use the package in Android.

1. Inspect PHPMaker built-ins and existing functions before implementing; avoid duplicate global names and preserve existing signatures, return values and failure behavior.
2. Add reusable functions to the suitable existing src file; update composer.json autoload.files if a new file is needed. Never copy generated phpfn.php into this library.
3. Test PHP syntax, Composer compatibility and relevant regression cases. Existing test: php tests/ValidationIfscTest.php. Add targeted tests for new/changed functions.
4. Commit routine reusable implementation to main; keep AI working guidance on chatgpt-docs. Report changes, tests and affected callers.
5. Follow semantic versioning; publish stable tags only after approval and validation. Update each consumer's pinned Composer dependency separately. Never silently use dev-main or rewrite tags.

## Notification boundary

Current main README records removal of FcmSendNotification from the development revision and assigns notification delivery to CommonExtension. This is a compatibility-sensitive removal; check actual tags, existing consumers and migration readiness before release. Do not claim existing pinned releases have changed. The extension owns authenticated, audited notification integration; do not recreate that module here. No source, dependency, test or version changes were made in this documentation update.
