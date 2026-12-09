## 0.8.0

- **Breaking:** requires `thecodingmachine/safe` `^3.1` (was `^2.1`). This removes the PHP 8.4+ deprecation notices that Safe 2 emits on autoload.
- Dev: PHPStan `^2.2.2` and `thecodingmachine/phpstan-safe-rule` `^1.4`.

## 0.7.0

- **Breaking:** requires PHP `^8.3` and Laravel `^12.0|^13.0`.
- Adds Laravel 13 and PHP 8.5 support.
- Explicit nullable parameter types (PHP 8.4 deprecation).
- Snapshot tests for `pass.json`, `manifest.json` and the signature, plus a CI workflow.

## 0.6.1

- Package renamed to `jauntin/passgenerator`.

## 0.6.0

- Adds Laravel 12 support.
- `composer.lock` removed from the repository.

## 0.5.0

- Adds Laravel 11 and PHP 8.2 support.
- `addAsset()` takes an optional `$name` for the file name in the pass.

## 0.4.0

- Adds Laravel 10 support.

## 0.3.x

This new version includes a stricter type control of all the definitions in order to make it safer. Although this should be a safe update, **it may break** current installations if any of the typehints used on the functions are different from what your software is using, but you should take that as a chance to fix your app.

We tried to add all the docs from Apple into the library so they are accessible from modern IDEs. Lastly, we've integrated the [SafePHP functions](https://github.com/thecodingmachine/safe) and larastan on level 6 to avoid loose ends on the migration.

We hope everybody enjoy this new version.