# Pass Generator

Laravel package build signed Apple Wallet `.pkpass` files. Jauntin fork of unmaintained `thenextweb/passgenerator` (git remote `upstream`). Namespace `Thenextweb\` stay for consumer compatibility. Consumer: `basicare-plus/backend` (`app/Helpers/WalletPass/Apple/ApplePassGenerator.php`), install from GitHub VCS by git tag.

GitHub issues disabled on this repo. Track work in `jauntin/basicare-plus` issues.

## Pass flow

`PassGenerator::create()`: definition → `pass.json` → `manifest.json` (SHA-1 per file) → PKCS#7 detached signature (`.p12` store + WWDR PEM) → strip S/MIME wrapper to DER `signature` → zip. Work dir and output live on `passgenerator` disk. Consumer must define that disk: `config/pass-filesystem.php` merge is shallow (`mergeConfigFrom`), app `disks` array replace it.

Definitions (`src/Definitions/*`) extend `Fluent`. `getPassDefinition()` run Laravel `Validator` on `toArray()` output.

`Safe\` functions throw on failure, no `false` return. PHPStan `phpstan-safe-rule` enforce `Safe\` variant.

## Commands

Run inside app container at `/workspace/passgenerator`:

- `composer test` (PHPUnit + Testbench)
- `composer analyze` (PHPStan)

`composer.lock` and `vendor/` gitignored. "Composer detected issues in your platform" error = `vendor/` built on different PHP. Run `composer update` in container.

## Tests and CI

Snapshot tests pin `pass.json` and manifest bytes to text snapshots in `tests/__snapshots__/` (`spatie/phpunit-snapshot-assertions`). Text snapshot keep exact bytes: `pass.json` bytes feed manifest SHA-1. Red after intended change: run `UPDATE_SNAPSHOTS=true composer test`, review snapshot diff in PR. CI set `CREATE_SNAPSHOTS=false`: missing snapshot fail, not pass. Signature bytes change every run: tests check signature structure, not bytes. Test certificates are self-signed and generated for tests only. Real Apple certificates (`*.p12`, `*.pem` in workspace root) stay out of repo.

CI run PHPUnit on PHP 8.3 and 8.5 × Laravel 12 and 13 × `--prefer-lowest` and `--prefer-stable`. Code must work on lowest versions `composer.json` allow.

## Release

Consumers pin git tag. Release = merge to `master`, then tag (`0.7.0` style, no `v` prefix).
