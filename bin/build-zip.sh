#!/usr/bin/env bash
#
# Build the wordpress.org zip for Cokama Spreadsheet Tables.
#
# Usage: bin/build-zip.sh
# Output: ~/Downloads/cokama-site-assistant.zip
#
# The zip contains only runtime files: the main plugin file, src, assets,
# block and the prefixed vendor folder. Development files, tests, node_modules
# and the unprefixed Composer vendor folder are left out.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="cokama-site-assistant"
OUT="${HOME}/Downloads/${SLUG}.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

cd "${ROOT}"

if [[ ! -f vendor-prefixed/autoload.php ]]; then
	echo "vendor-prefixed/autoload.php is missing. Run composer install first." >&2
	exit 1
fi

STAGE="${TMP}/${SLUG}"
mkdir -p "${STAGE}"

FILES=(
	"${SLUG}.php"
	uninstall.php
	readme.txt
	LICENSE
	assets
	src
	languages
	vendor-prefixed
)

for item in "${FILES[@]}"; do
	if [[ ! -e "${item}" ]]; then
		echo "Missing required file: ${item}" >&2
		exit 1
	fi
	cp -R "${item}" "${STAGE}/"
done

# No development leftovers, no editor metadata.
find "${STAGE}" -name '.DS_Store' -delete
find "${STAGE}" -name '*.map' -delete
find "${STAGE}" -name '.git*' -delete

# Strip development files that some Composer packages ship alongside their code.
find "${STAGE}/vendor-prefixed" -name '*.md' ! -iname '*license*' -delete
find "${STAGE}/vendor-prefixed" -type d -name '.*' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -name '.*' -type f -delete
find "${STAGE}/vendor-prefixed" -name 'phpunit.xml*' -delete
find "${STAGE}/vendor-prefixed" -type d -name '.github' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'tests' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'test' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'PHPUnit' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'docs' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -type d -name 'examples' -exec rm -rf {} +
find "${STAGE}/vendor-prefixed" -name '*.dist' -delete
find "${STAGE}/vendor-prefixed" -name '.php-cs-fixer*' -delete
find "${STAGE}/vendor-prefixed" -name 'phpstan*' -delete
find "${STAGE}/vendor-prefixed" -name 'psalm*' -delete

# The free plugin ships only the security part of the shared engine.
CORE_SRC="${STAGE}/vendor-prefixed/cokama/site-assistant-core/src"
if [[ ! -f "${CORE_SRC}/Runner.php" ]]; then
	echo "The shared Site Assistant engine is missing from vendor-prefixed/. Run composer install first." >&2
	exit 1
fi
while IFS= read -r line; do
	[[ -z "${line}" || "${line}" == \#* ]] && continue
	rm -rf "${CORE_SRC:?}/${line}"
done < "${ROOT}/bin/free-core-excludes.txt"
if grep -RIlE '\\(Chat|Proposals|Abilities|Seo)\\|PromptExecutor|BatchRunner' "${STAGE}/vendor-prefixed/cokama/site-assistant-core" >&2; then
	echo "Pro-only engine code is still referenced in the free zip." >&2
	exit 1
fi

bash "${ROOT}/bin/strip-dev-files.sh" "${STAGE}"

php "${ROOT}/bin/check-prefixed-namespace.php" "${STAGE}/vendor-prefixed" 'Cokama\SiteAssistant\Vendor' 'Cokama_SiteAssistant_Vendor_' >&2

rm -f "${OUT}"
# Stamp every entry so two builds of the same tree produce the same SHA.
find "${TMP}" -exec touch -t 202001010000 {} +

( cd "${TMP}" && zip -qrX "${OUT}" "${SLUG}" )

SIZE="$(du -h "${OUT}" | cut -f1)"
BYTES="$(stat -f%z "${OUT}")"
SHA="$(shasum -a 256 "${OUT}" | awk '{print $1}')"

echo "Built ${OUT}"
echo "Size: ${SIZE} (${BYTES} bytes)"
echo "SHA-256: ${SHA}"
