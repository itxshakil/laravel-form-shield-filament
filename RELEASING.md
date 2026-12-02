# Releasing

The plugin ships alongside the core's 2.0.0.
Until then, `composer.json` resolves the core from a local checkout, so none of the steps below have been applied yet.

## Before v1.0.0

Do these in order, after core 2.0.0 is tagged and visible on Packagist.

1. Confirm the core is installable from Packagist: `composer show -a itxshakil/laravel-form-shield` lists `v2.0.0`.
2. Remove the path repository from `composer.json`.
   Delete the whole `repositories` block (the `form-shield-core` entry pointing at `../laravel-form-shield-2x`).
3. Set `"minimum-stability"` back to `"stable"` in `composer.json`, and keep `"prefer-stable": true`.
4. Keep the constraint as `"itxshakil/laravel-form-shield": "^2.0"` in `require`.
5. Delete the `composer config --unset repositories.form-shield-core` step from every job in `.github/workflows/ci.yml`, and the comment above the jobs that explains it.
6. Run `rm -rf vendor composer.lock && composer update`, then `composer validate --strict` and `composer qa`.
   The core must now come from Packagist, not a symlink: `composer show itxshakil/laravel-form-shield` should report `v2.0.0` and a dist URL.
7. Commit (`chore: resolve the core from Packagist for the 1.0 release`), push, and wait for every CI job to go green, including the prefer-lowest matrix.
8. Tag v1.0.0:

    ```bash
    git tag -a v1.0.0 -m "v1.0.0"
    git push origin v1.0.0
    ```

9. Submit the package on Packagist, or click Update if it does not pick the tag up within about ten minutes.

## Each release

1. Make sure CI on `main` is green.
2. Tag and push `vX.Y.Z` as above.
