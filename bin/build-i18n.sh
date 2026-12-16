#!/usr/bin/env bash
#
# Rebuild languages/{domain}.pot, update the five shipped .po files,
# compile .mo files and regenerate JavaScript .json files.
#
# Requires wp-cli, xgettext, msgmerge and msgfmt.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DOMAIN="cokama-site-assistant"
LANGDIR="${ROOT}/languages"
POT="${LANGDIR}/${DOMAIN}.pot"
LOCALES=(de_DE fr_FR es_ES it_IT nl_NL)
TMP="$(mktemp -d)"
trap 'rm -rf "${TMP}"' EXIT

mkdir -p "${LANGDIR}"

cd "${ROOT}"

MERGE_ARGS=()

wp i18n make-pot . "${POT}" \
	--domain="${DOMAIN}" \
	--skip-audit \
	--exclude="tests,docs,bin,node_modules,languages,.github,test-results,vendor-prefixed/cokama/site-assistant-core/src/Abilities,vendor-prefixed/cokama/site-assistant-core/src/Chat,vendor-prefixed/cokama/site-assistant-core/src/Proposals,vendor-prefixed/cokama/site-assistant-core/src/Seo,vendor-prefixed/cokama/site-assistant-core/src/Prompts/BatchRunner.php,vendor-prefixed/cokama/site-assistant-core/src/Prompts/Library.php,vendor-prefixed/cokama/site-assistant-core/src/Prompts/PromptExecutor.php,vendor-prefixed/cokama/site-assistant-core/src/Checks/Accessibility,vendor-prefixed/cokama/site-assistant-core/src/Checks/Health,vendor-prefixed/cokama/site-assistant-core/src/Checks/Links" \
	--no-color 

for LOC in "${LOCALES[@]}"; do
	PO="${LANGDIR}/${DOMAIN}-${LOC}.po"
	MO="${LANGDIR}/${DOMAIN}-${LOC}.mo"
	if [[ ! -f "${PO}" ]]; then
		msginit --no-translator --locale="${LOC}" --input="${POT}" --output-file="${PO}" >/dev/null
	fi
	msgmerge --quiet --update --backup=none "${PO}" "${POT}"
	msgfmt --check --statistics -o "${MO}" "${PO}"
	wp i18n make-json "${PO}" "${LANGDIR}" --domain="${DOMAIN}" --no-purge --pretty-print >/dev/null
done
