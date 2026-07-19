# Source and build notes

The distributed plugin contains human-readable PHP and CSS source. There is no minified JavaScript, generated runtime bundle, proprietary dependency, or remote executable code.

Composer packages are development-only tools for linting and coding standards. They are not included in the release ZIP.

Run `./tools/build-release.sh` from the repository root to create the installable archive in `.release/`.
