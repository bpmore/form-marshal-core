#!/usr/bin/env bash
# Regenerate src/Vendor from the locked upstream sources and the policy scalar patch.
set -euo pipefail
recipe=$(cd "$(dirname "$0")" && pwd)
root=$(cd "$recipe/../.." && pwd)
scoper=${1:?Supply the PHP-Scoper 0.18.20 release PHAR.}
expected=5e35e4a89ea53b2c70a19bfa8a856e4f9080aa12eb13a5bce650bb69d08eb122
php -r 'exit(hash_file("sha256", $argv[1]) === $argv[2] ? 0 : 1);' "$scoper" "$expected" || { echo "PHP-Scoper checksum mismatch." >&2; exit 1; }
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
mkdir -p "$work/deps" "$work/input/Symfony/Component"
cp "$recipe/composer.json" "$recipe/composer.lock" "$work/deps/"
composer --working-dir="$work/deps" install --no-dev --no-plugins --no-scripts --prefer-dist --no-interaction
upstream="$work/deps/vendor/symfony"
cp -R "$upstream/yaml" "$work/input/Symfony/Component/Yaml"
cp "$upstream/deprecation-contracts/function.php" "$work/input/deprecation.php"
cp "$upstream/deprecation-contracts/LICENSE" "$work/input/LICENSE-deprecation-contracts"
# The core already requires ext-ctype. The optional lint command requires Symfony Console.
find "$work/input/Symfony" -type f ! -name '*.php' ! -name LICENSE -delete
rm -rf "$work/input/Symfony/Component/Yaml/Command" "$work/input/Symfony/Component/Yaml/Resources"
patch -s -p1 -d "$work/input" -i "$recipe/leading-zero.patch"
php "$scoper" add-prefix --working-dir="$work/input" --config="$recipe/scoper.inc.php" \
    --output-dir="$work/output" --stop-on-failure --no-interaction --quiet .
mkdir -p "$root/src/Vendor"
rsync -a --delete "$work/output/" "$root/src/Vendor/"
